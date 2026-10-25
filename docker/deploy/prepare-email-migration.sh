#!/usr/bin/env bash
set -Eeuo pipefail
umask 077

[[ "$EUID" -eq 0 && "$#" -eq 2 && "$2" == "--approve-email-migration" &&
   ( "$1" == "--deploy" || "$1" == "--prepare-only" ) ]] || {
    echo 'Usage: sudo prepare-email-migration.sh --deploy|--prepare-only --approve-email-migration' >&2
    exit 1
}

# Never acquire a second/nested lock: the protected controller owns the lock.
OPERATION=deploy
[[ "$1" != "--prepare-only" ]] || OPERATION=prepare
exec /usr/bin/python3 -B /opt/bunyan-deploy/scripts/protected_migration.py \
    "$OPERATION" --approval email-outbox-040ba280e6dd
