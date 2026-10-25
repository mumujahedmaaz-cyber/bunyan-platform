#!/usr/bin/env bash
set -Eeuo pipefail
umask 077

[[ "$EUID" -eq 0 && "$#" -eq 0 ]] || {
    echo 'Run using sudo; database source overrides are not accepted.' >&2
    exit 1
}

exec /usr/bin/python3 -B /opt/bunyan-deploy/scripts/backup_database.py
