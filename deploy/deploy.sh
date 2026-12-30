#!/usr/bin/env bash
set -euo pipefail

# DMEAS one-command deploy / update script for Linux VPS (Oracle Cloud, Ubuntu, etc.)
# Usage:  cd deploy && ./deploy.sh

cd "$(dirname "$0")"

if [ ! -f .env ]; then
  echo "ERROR: deploy/.env not found. Copy env.production.example to .env and edit it first."
  exit 1
fi

if [ ! -f osrm-data/sri-lanka-latest.osrm.mldgr ]; then
  echo "WARNING: OSRM data not found in deploy/osrm-data/."
  echo "Run ./prepare-osrm.sh first if you want the osrm road-routing container to start."
fi

echo "==> Building application image..."
docker compose build --pull app

echo "==> Starting database first..."
docker compose up -d mysql

echo "==> Waiting for MySQL to become healthy..."
until [ "$(docker inspect -f '{{.State.Health.Status}}' "$(docker compose ps -q mysql)")" = "healthy" ]; do
  sleep 2
done

echo "==> Starting all services..."
docker compose up -d

echo "==> Fixing storage permissions..."
docker compose exec -u root app chown -R www-data:www-data storage bootstrap/cache

# Generate APP_KEY if empty
if grep -q '^APP_KEY=$' .env; then
  echo "==> Generating APP_KEY..."
  KEY="$(docker compose exec -u www-data -T app php artisan key:generate --show | tr -d '\r\n')"
  sed -i "s|^APP_KEY=$|APP_KEY=${KEY}|" .env
  docker compose up -d app reverb queue scheduler
fi

echo "==> Running database migrations and lookup seeders..."
docker compose exec -u www-data -T app php artisan migrate --force
docker compose exec -u www-data -T app php artisan db:seed --class=RoleSeeder --force
docker compose exec -u www-data -T app php artisan db:seed --class=ReportingLookupSeeder --force

echo "==> Ensuring Web Push VAPID keys exist (owned by www-data)..."
docker compose exec -u www-data -T app php artisan dmeas:push-setup || true

echo "==> Caching config, routes and views..."
docker compose exec -u www-data -T app php artisan config:cache
docker compose exec -u www-data -T app php artisan route:cache
docker compose exec -u www-data -T app php artisan view:cache

echo "==> Restarting services sequentially..."
docker compose up -d app
docker compose restart app
sleep 2
docker compose up -d --force-recreate osrm
docker compose up -d nginx caddy queue reverb scheduler
docker compose restart queue reverb scheduler

echo ""
echo "DMEAS deployed! Open: https://$(grep '^APP_DOMAIN=' .env | cut -d= -f2-)"
echo "First-time admin setup:"
echo "  docker compose exec -u www-data app php artisan dmeas:first-admin"
