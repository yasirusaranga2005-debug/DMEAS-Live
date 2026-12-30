#!/usr/bin/env bash
set -euo pipefail

# One-command launcher for GitHub Codespaces (MySQL + OSRM road routing + Laravel + Queue + Scheduler + HTTPS).
# Usage: ./deploy/codespace-start.sh

cd "$(dirname "$0")"
COMPOSE="docker compose -f docker-compose.codespace.yml"

if [ -n "${CODESPACE_NAME:-}" ] && [ -n "${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN:-}" ]; then
  PUBLIC_HOST="${CODESPACE_NAME}-8080.${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN}"
  PUBLIC_URL="https://${PUBLIC_HOST}"
else
  PUBLIC_HOST="localhost:8080"
  PUBLIC_URL="http://localhost:8080"
fi

if [ ! -f .env ]; then
  echo "==> Creating deploy/.env for ${PUBLIC_URL}..."
  cp env.production.example .env
  DB_PASS="$(openssl rand -hex 16)"
  ROOT_PASS="$(openssl rand -hex 16)"
  REV_KEY="$(openssl rand -hex 16)"
  REV_SEC="$(openssl rand -hex 24)"
  sed -i "s|^APP_DOMAIN=.*|APP_DOMAIN=${PUBLIC_HOST}|" .env
  sed -i "s|^APP_URL=.*|APP_URL=${PUBLIC_URL}|" .env
  sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=${DB_PASS}|" .env
  sed -i "s|^DB_ROOT_PASSWORD=.*|DB_ROOT_PASSWORD=${ROOT_PASS}|" .env
  sed -i "s|^REVERB_APP_KEY=.*|REVERB_APP_KEY=${REV_KEY}|" .env
  sed -i "s|^REVERB_APP_SECRET=.*|REVERB_APP_SECRET=${REV_SEC}|" .env
  sed -i "s|^REVERB_HOST=.*|REVERB_HOST=${PUBLIC_HOST}|" .env
  sed -i "s|^DMEAS_PUSH_CONTACT=.*|DMEAS_PUSH_CONTACT=mailto:dmeas.group02@gmail.com|" .env
else
  # Keep domain synced if Codespace URL exists
  if [ -n "${CODESPACE_NAME:-}" ]; then
    sed -i "s|^APP_DOMAIN=.*|APP_DOMAIN=${PUBLIC_HOST}|" .env
    sed -i "s|^APP_URL=.*|APP_URL=${PUBLIC_URL}|" .env
    sed -i "s|^REVERB_HOST=.*|REVERB_HOST=${PUBLIC_HOST}|" .env
  fi
fi

# 1. Build Sri Lanka OSRM road-routing graph if missing
if [ ! -f osrm-data/sri-lanka-latest.osrm.mldgr ]; then
  echo "==> Preparing Sri Lanka OSRM Docker routing map (first run only)..."
  chmod +x prepare-osrm.sh
  ./prepare-osrm.sh
fi

# 2. Build & start MySQL first
echo "==> Building DMEAS container image..."
$COMPOSE build app

echo "==> Starting MySQL 8.4..."
$COMPOSE up -d mysql
until [ "$(docker inspect -f '{{.State.Health.Status}}' "$($COMPOSE ps -q mysql)")" = "healthy" ]; do
  sleep 2
done

# 3. Refresh app_public volume cleanly (include osrm because it shares app's network namespace)
$COMPOSE rm -sf nginx osrm app >/dev/null 2>&1 || true
docker volume rm -f deploy_app_public >/dev/null 2>&1 || true

echo "==> Starting all services (app, osrm, nginx, reverb, queue, scheduler)..."
$COMPOSE up -d
$COMPOSE exec -u root -T app chown -R www-data:www-data storage bootstrap/cache

if grep -q '^APP_KEY=$' .env; then
  echo "==> Generating APP_KEY..."
  KEY="$($COMPOSE exec -u www-data -T app php artisan key:generate --show | tr -d '\r\n')"
  sed -i "s|^APP_KEY=$|APP_KEY=${KEY}|" .env
  $COMPOSE up -d app reverb queue scheduler
fi

echo "==> Running migrations..."
$COMPOSE exec -u www-data -T app php -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (Illuminate\Support\Facades\Schema::hasTable("migrations") && Illuminate\Support\Facades\Schema::hasTable("cache") && Illuminate\Support\Facades\Schema::hasTable("assignment_tracking")) {
    $have = Illuminate\Support\Facades\DB::table("migrations")->pluck("migration")->all();
    foreach (glob("database/migrations/*.php") as $f) {
        $m = basename($f, ".php");
        if (!in_array($m, $have, true)) {
            Illuminate\Support\Facades\DB::table("migrations")->insert(["migration" => $m, "batch" => 1]);
        }
    }
}
'
$COMPOSE exec -u www-data -T app php artisan migrate --force

# 4. If user uploaded local-data-bundle.tar.gz or dmeas_db.sql, import it once automatically!
if [ -f local-data-bundle.tar.gz ] || [ -f dmeas_db.sql ]; then
  echo "==> Found local database/media bundle! Importing..."
  chmod +x import-data.sh
  ./import-data.sh
  [ -f local-data-bundle.tar.gz ] && mv -f local-data-bundle.tar.gz local-data-bundle.imported.tar.gz
  [ -f dmeas_db.sql ] && mv -f dmeas_db.sql dmeas_db.imported.sql
else
  echo "==> Seeding roles, districts and disaster categories..."
  $COMPOSE exec -u www-data -T app php artisan db:seed --class=RoleSeeder --force
  $COMPOSE exec -u www-data -T app php artisan db:seed --class=ReportingLookupSeeder --force
fi

echo "==> Ensuring Web Push VAPID keys..."
$COMPOSE exec -u www-data -T app php artisan dmeas:push-setup || true

echo "==> Caching config, routes and views..."
$COMPOSE exec -u www-data -T app php artisan config:cache
$COMPOSE exec -u www-data -T app php artisan route:cache
$COMPOSE exec -u www-data -T app php artisan view:cache

echo "==> Restarting services sequentially (recreate osrm so it joins app's new network namespace)..."
$COMPOSE up -d app
$COMPOSE restart app
sleep 2
$COMPOSE up -d --force-recreate osrm
$COMPOSE up -d nginx queue reverb scheduler
$COMPOSE restart nginx queue reverb scheduler
sleep 3

echo "==> Checking container status, HTTP health (/up) and OSRM router (127.0.0.1:15000)..."
$COMPOSE ps
if ! curl -fsSI http://127.0.0.1:8080/up | head -n 1; then
  echo "WARNING: /up check failed. Recent nginx & app logs:"
  $COMPOSE logs --tail=30 nginx app
fi
if ! $COMPOSE exec -T app curl -fsS "http://127.0.0.1:15000/route/v1/driving/80.547040,5.947780;80.549660,5.947910?overview=false" >/dev/null; then
  echo "WARNING: OSRM check on 127.0.0.1:15000 failed. Recent osrm logs:"
  $COMPOSE logs --tail=30 osrm
else
  echo "OSRM road service (127.0.0.1:15000): OK"
fi

# Make port 8080 Public automatically if gh CLI allows it
if command -v gh >/dev/null 2>&1 && [ -n "${CODESPACE_NAME:-}" ]; then
  gh codespace ports visibility 8080:public -c "$CODESPACE_NAME" >/dev/null 2>&1 || true
fi

echo ""
echo "================================================================"
echo " DMEAS IS LIVE!"
echo " URL: ${PUBLIC_URL}"
echo ""
echo " IMPORTANT: In the bottom VS Code 'PORTS' tab, right-click"
echo " port 8080 -> Port Visibility -> Public (so anyone can open it)."
echo "================================================================"
