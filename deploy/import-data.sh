#!/usr/bin/env bash
set -euo pipefail

# Imports deploy/local-data-bundle.tar.gz (or deploy/dmeas_db.sql) into the running
# DMEAS Docker stack (works with both docker-compose.codespace.yml and docker-compose.yml).

cd "$(dirname "$0")"

if docker compose -f docker-compose.codespace.yml ps -q mysql >/dev/null 2>&1 && [ -n "$(docker compose -f docker-compose.codespace.yml ps -q mysql)" ]; then
  COMPOSE="docker compose -f docker-compose.codespace.yml"
else
  COMPOSE="docker compose"
fi

DB_NAME="$(grep '^DB_DATABASE=' .env | cut -d= -f2- | tr -d '\r')"
ROOT_PASS="$(grep '^DB_ROOT_PASSWORD=' .env | cut -d= -f2- | tr -d '\r')"

TMP_DIR="$(mktemp -d)"
trap 'rm -rf "$TMP_DIR"' EXIT

if [ -f local-data-bundle.tar.gz ]; then
  echo "==> Extracting local-data-bundle.tar.gz..."
  tar -xzf local-data-bundle.tar.gz -C "$TMP_DIR"
  SQL_FILE="$TMP_DIR/dmeas_db.sql"
elif [ -f dmeas_db.sql ]; then
  SQL_FILE="dmeas_db.sql"
else
  echo "ERROR: Place local-data-bundle.tar.gz (or dmeas_db.sql) inside deploy/ first."
  exit 1
fi

if [ -f "$SQL_FILE" ]; then
  echo "==> Importing SQL data into MySQL ($DB_NAME)..."
  $COMPOSE exec -T -e MYSQL_PWD="$ROOT_PASS" mysql mysql -u root "$DB_NAME" < "$SQL_FILE"
fi

if [ -d "$TMP_DIR/private" ]; then
  echo "==> Restoring uploaded avatars and incident evidence into app storage..."
  APP_CID="$($COMPOSE ps -q app)"
  for dir in dmeas-avatars incident-evidence; do
    if [ -d "$TMP_DIR/private/$dir" ]; then
      docker cp "$TMP_DIR/private/$dir" "${APP_CID}:/var/www/html/storage/app/private/"
    fi
  done
  $COMPOSE exec -u root -T app chown -R www-data:www-data /var/www/html/storage/app/private
fi

echo "==> Syncing migration ledger & clearing caches..."
$COMPOSE exec -u www-data -T app php -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (Illuminate\Support\Facades\Schema::hasTable("migrations")) {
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
$COMPOSE exec -u www-data -T app php artisan cache:clear
$COMPOSE exec -u www-data -T app php artisan config:cache

echo "==> Database and media import complete!"
