#!/usr/bin/env bash
set -Eeuo pipefail
umask 077

BACKUP_DIR="/opt/bunyan-deploy/backups"
VOLUME="bunyan_laravel_storage"
TIMESTAMP=$(date -u +%Y%m%dT%H%M%SZ)

BACKUP_FILE="$BACKUP_DIR/bunyan-storage-$TIMESTAMP.tar.gz"
TEMP_FILE="${BACKUP_FILE}.partial"

if [[ "$EUID" -ne 0 ]]; then
    echo "ERROR: Run using sudo"
    exit 1
fi

trap 'rm -f "$TEMP_FILE"' EXIT

# Create backup file with restricted permissions
install -m 600 /dev/null "$TEMP_FILE"

echo "[1/4] Checking Docker volume..."

docker volume inspect "$VOLUME" > /dev/null

echo "[2/4] Backing up Laravel storage..."

docker run --rm \
    --network none \
    --read-only \
    --user 0:0 \
    --mount "type=volume,src=$VOLUME,dst=/source,readonly" \
    --mount "type=bind,src=$BACKUP_DIR,dst=/backup" \
    --entrypoint /usr/bin/tar \
    bunyan-app:local \
    -C /source \
    -czf "/backup/$(basename "$TEMP_FILE")" .

echo "[3/4] Verifying archive..."

test -s "$TEMP_FILE"
gzip -t "$TEMP_FILE"
tar -tzf "$TEMP_FILE" > /dev/null

echo "[4/4] Saving backup..."

mv "$TEMP_FILE" "$BACKUP_FILE"
chmod 600 "$BACKUP_FILE"
trap - EXIT

echo "Storage backup completed successfully!"
ls -lh "$BACKUP_FILE"
