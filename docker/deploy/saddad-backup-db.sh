#!/usr/bin/env bash
set -Eeuo pipefail
umask 077
[[ "$EUID" -eq 0 && "$#" -eq 0 ]] || exit 1
exec /usr/bin/python3 -B /opt/bunyan-deploy/scripts/backup_database.py --saddad
