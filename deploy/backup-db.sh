#!/usr/bin/env bash
# Usage: backup-db.sh <path-to-.env> <backup-dir>
# Dumps the database named in .env to a gzip file. Stops on the first error.
set -Eeuo pipefail

ENV_FILE="$1"
BACKUP_DIR="$2"

env_value() {
    grep -E "^$1=" "$ENV_FILE" | head -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'
}

mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"

BACKUP_FILE="$BACKUP_DIR/db-$(date +%Y%m%d-%H%M%S).sql.gz"

MYSQL_PWD="$(env_value DB_PASSWORD)" mysqldump \
    --single-transaction --no-tablespaces \
    -h "$(env_value DB_HOST)" -P "$(env_value DB_PORT)" -u "$(env_value DB_USERNAME)" \
    "$(env_value DB_DATABASE)" | gzip > "$BACKUP_FILE"

test -s "$BACKUP_FILE"
echo "Backup written to $BACKUP_FILE"

# Keep the 14 newest backups.
ls -1t "$BACKUP_DIR"/db-*.sql.gz | tail -n +15 | xargs -r rm --
