#!/usr/bin/env bash
# Learnova MySQL (Docker) logical backup.
# Usage: sudo /opt/learnova/backup-db.sh [label]
set -euo pipefail

APP_DIR=/opt/learnova
COMPOSE=(docker compose --project-name learnova --project-directory "$APP_DIR"
         --file "$APP_DIR/docker-compose.prod.yml" --env-file "$APP_DIR/release.env")

# shellcheck source=/dev/null
source "$APP_DIR/release.env"
export COMPOSE_PROFILES="${COMPOSE_PROFILES:-}"

if [[ "$COMPOSE_PROFILES" != *local-db* ]]; then
    echo "Database is not the Docker MySQL service; rely on RDS automated backups/snapshots." >&2
    exit 0
fi

label="${1:-manual}"
backup_dir="$APP_DIR/backups"
file="$backup_dir/learnova-$(date -u +%Y%m%dT%H%M%SZ)-$label.sql.gz"
install -d -m 700 "$backup_dir"
trap 'rm -f "$file"' ERR

# shellcheck disable=SC2016
"${COMPOSE[@]}" exec -T db sh -c \
    'MYSQL_PWD="$MYSQL_PASSWORD" exec mysqldump --single-transaction --quick --triggers --no-tablespaces -u"$MYSQL_USER" "$MYSQL_DATABASE"' \
    | gzip -9 > "$file"
gzip -t "$file"
trap - ERR
echo "Backup written: $file ($(du -h "$file" | cut -f1))"

if [[ -n "${BACKUP_BUCKET:-}" ]]; then
    aws s3 cp "$file" "s3://$BACKUP_BUCKET/mysql/$(basename "$file")" --only-show-errors
fi

find "$backup_dir" -name 'learnova-*.sql.gz' -mtime +7 -delete
