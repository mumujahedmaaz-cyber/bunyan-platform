#!/usr/bin/env bash
set -Eeuo pipefail
umask 077

SCRIPTS_DIR="/opt/bunyan-deploy/scripts"
LOCK_FILE="/run/lock/bunyan-deploy.lock"

if [[ "$EUID" -ne 0 ]]; then
    echo "ERROR: Run this script using sudo."
    exit 1
fi

# Prevent conflicts with deployments and rollbacks
exec 9>"$LOCK_FILE"

if ! flock -w 900 9; then
    echo "ERROR: Could not acquire deployment lock."
    exit 1
fi

trap 'echo "ERROR: Daily backup failed." >&2' ERR

echo "=================================="
echo "Bunyan Daily Backup"
echo "Started: $(date -u +%FT%TZ)"
echo "=================================="

echo "[1/2] Backing up MySQL..."
"$SCRIPTS_DIR/backup-db.sh"

echo "[2/2] Backing up Laravel Storage..."
"$SCRIPTS_DIR/backup-storage.sh"

echo "=================================="
echo "Daily backup completed successfully."
echo "Finished: $(date -u +%FT%TZ)"
echo "=================================="
