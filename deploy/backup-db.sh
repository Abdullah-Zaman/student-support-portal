#!/usr/bin/env bash
# Usage: backup-db.sh <path-to-.env> <backup-dir>
# Writes two encrypted backups (AES-256, password from BACKUP_ARCHIVE_PASSWORD in .env):
#   db-<time>.sql.gz.enc      database dump
#   files-<time>.tar.gz.enc   storage/app, which holds every upload disk (private "local" and "public")
# Stops on the first error.
set -Eeuo pipefail

ENV_FILE="$1"
BACKUP_DIR="$2"
STORAGE_APP_DIR="$(dirname "$ENV_FILE")/storage/app"

env_value() {
    grep -E "^$1=" "$ENV_FILE" | head -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'
}

ARCHIVE_PASSWORD="$(env_value BACKUP_ARCHIVE_PASSWORD)"
if [ "${#ARCHIVE_PASSWORD}" -lt 16 ]; then
    echo "BACKUP_ARCHIVE_PASSWORD must be set in $ENV_FILE (at least 16 characters)." >&2
    exit 1
fi
export ARCHIVE_PASSWORD

test -d "$STORAGE_APP_DIR"

mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"
umask 077

STAMP="$(date +%Y%m%d-%H%M%S)"
DB_BACKUP="$BACKUP_DIR/db-$STAMP.sql.gz.enc"
FILES_BACKUP="$BACKUP_DIR/files-$STAMP.tar.gz.enc"

MYSQL_PWD="$(env_value DB_PASSWORD)" mysqldump \
    --single-transaction --no-tablespaces \
    -h "$(env_value DB_HOST)" -P "$(env_value DB_PORT)" -u "$(env_value DB_USERNAME)" \
    "$(env_value DB_DATABASE)" | gzip | openssl enc -aes-256-cbc -pbkdf2 -salt -pass env:ARCHIVE_PASSWORD > "$DB_BACKUP"
test -s "$DB_BACKUP"

tar -czf - -C "$STORAGE_APP_DIR" . | openssl enc -aes-256-cbc -pbkdf2 -salt -pass env:ARCHIVE_PASSWORD > "$FILES_BACKUP"
test -s "$FILES_BACKUP"

echo "Backups written to $DB_BACKUP and $FILES_BACKUP"

# Keep the 14 newest of each kind.
ls -1t "$BACKUP_DIR"/db-*.sql.gz.enc | tail -n +15 | xargs -r rm --
ls -1t "$BACKUP_DIR"/files-*.tar.gz.enc | tail -n +15 | xargs -r rm --
