#!/usr/bin/env bash
set -Eeuo pipefail
umask 077

BACKUP_DIR="/opt/bunyan-deploy/backups"
TIMESTAMP=$(date -u +%Y%m%dT%H%M%SZ)

BACKUP_FILE="$BACKUP_DIR/bunyan-mysql-$TIMESTAMP.sql.gz"
TEMP_FILE="${BACKUP_FILE}.partial"

if [[ "$EUID" -ne 0 ]]; then
    echo "ERROR: Run this script using sudo"
    exit 1
fi

trap 'rm -f "$TEMP_FILE"' EXIT

echo "[1/4] Exporting MySQL database..."

timeout --kill-after=5s 120s docker exec bunyan-mysql-1 sh -c '
    export MYSQL_PWD="$MYSQL_PASSWORD"
    exec mysqldump \
      -u "$MYSQL_USER" \
      --single-transaction \
      --quick \
      --no-tablespaces \
      --set-gtid-purged=OFF \
      --databases "$MYSQL_DATABASE"
' | gzip -c > "$TEMP_FILE"

echo "[2/4] Verifying backup integrity..."

test -s "$TEMP_FILE"
gzip -t "$TEMP_FILE"

gzip -cd "$TEMP_FILE" | awk '
    /^CREATE TABLE / { found=1 }
    END { exit !found }
'

echo "[3/4] Saving backup..."

mv "$TEMP_FILE" "$BACKUP_FILE"
trap - EXIT

echo "[4/4] Backup completed successfully!"

ls -lh "$BACKUP_FILE"
