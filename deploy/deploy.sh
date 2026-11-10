#!/usr/bin/env bash
# Usage (from the app root, as the deploy user): bash deploy/deploy.sh
# Stops on the first error. Database credentials are read from .env.
set -Eeuo pipefail

APP_DIR="${APP_DIR:-/var/www/student-support-portal}"
BACKUP_DIR="${BACKUP_DIR:-$APP_DIR/storage/backups}"
BRANCH="${BRANCH:-main}"

cd "$APP_DIR"

env_value() {
    grep -E "^$1=" .env | head -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'
}

MAINTENANCE_ON=0
cleanup() {
    status=$?
    if [ "$status" -ne 0 ] && [ "$MAINTENANCE_ON" -eq 1 ]; then
        echo "Deploy FAILED. The site is still in maintenance mode. Fix the problem, then run: php artisan up" >&2
    fi
}
trap cleanup EXIT

echo "==> Maintenance mode"
php artisan down --retry=60
MAINTENANCE_ON=1

echo "==> Database backup"
mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"
BACKUP_FILE="$BACKUP_DIR/db-$(date +%Y%m%d-%H%M%S).sql.gz"
MYSQL_PWD="$(env_value DB_PASSWORD)" mysqldump \
    --single-transaction --no-tablespaces \
    -h "$(env_value DB_HOST)" -P "$(env_value DB_PORT)" -u "$(env_value DB_USERNAME)" \
    "$(env_value DB_DATABASE)" | gzip > "$BACKUP_FILE"
test -s "$BACKUP_FILE"

echo "==> Git pull"
git pull --ff-only origin "$BRANCH"

echo "==> Composer install"
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

echo "==> Frontend build"
npm ci
npm run build

echo "==> Migrate"
php artisan migrate --force

echo "==> Optimize"
php artisan optimize

echo "==> Restart queue workers"
php artisan queue:restart

echo "==> Back online"
php artisan up
MAINTENANCE_ON=0
echo "Deploy finished."
