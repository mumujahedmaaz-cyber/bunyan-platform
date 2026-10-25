#!/usr/bin/env bash
set -Eeuo pipefail
umask 077

APP_DIR="/opt/bunyan"
DEPLOY_DIR="/opt/bunyan-deploy"
RELEASE="${1:-}"
MODE="${2:---check}"
APPROVAL_MODE="${3:-}"

[[ "$EUID" -eq 0 && "$#" -le 3 && "$RELEASE" =~ ^[a-f0-9]{12}$ ]] || {
    echo 'Usage: sudo rollback.sh EXPLICIT_RELEASE --check|--apply [--approve-email-migration]' >&2
    exit 1
}
[[ "$MODE" == "--check" || "$MODE" == "--apply" ]] || exit 1

for directory in /opt /opt/bunyan-deploy /opt/bunyan-deploy/scripts; do
    [[ -d "$directory" && ! -L "$directory" && "$(stat -c %u "$directory")" == 0 ]] || exit 1
    [[ $((8#$(stat -c %a "$directory") & 8#022)) == 0 ]] || exit 1
done
LIBRARY="$DEPLOY_DIR/scripts/email-migration-approval.sh"
[[ -f "$LIBRARY" && ! -L "$LIBRARY" && "$(stat -c %u "$LIBRARY")" == 0 ]] || exit 1
[[ $((8#$(stat -c %a "$LIBRARY") & 8#022)) == 0 ]] || exit 1
source "$LIBRARY"

if [[ -n "$APPROVAL_MODE" ]]; then
    [[ "$APPROVAL_MODE" == "--approve-email-migration" && "$RELEASE" == "a640f0e35e6d" ]] || exit 1
    if [[ "$MODE" == "--check" ]]; then
        email_migration_command check-rollback
    else
        email_migration_command rollback
    fi
    exit 1
fi

cd "$APP_DIR"
exec 9>/run/lock/bunyan-deploy.lock
flock -n 9 || { echo 'Another deployment is running.' >&2; exit 1; }

mapfile -t CURRENT < <(email_read_release_record "$DEPLOY_DIR/releases/current.env")
mapfile -t TARGET < <(email_read_release_record "$DEPLOY_DIR/releases/previous.env")
[[ "${#CURRENT[@]}" -eq 4 && "${#TARGET[@]}" -eq 4 && "${TARGET[0]}" == "$RELEASE" ]] || exit 1
CURRENT_FULL=$(git rev-parse --verify "${CURRENT[0]}^{commit}")
TARGET_FULL=$(git rev-parse --verify "$RELEASE^{commit}")
git diff --quiet "$CURRENT_FULL" "$TARGET_FULL" -- database/migrations || {
    echo 'Migration trees differ; an explicit protected migration rollback approval is required.' >&2
    exit 1
}

# Never guess stable-* tags. Ordinary rollback accepts only the recorded prior
# immutable image pair; the special migration path validates its own exact pair.
for image in "${CURRENT[1]}" "${CURRENT[2]}" "${TARGET[1]}" "${TARGET[2]}"; do
    [[ "$image" =~ ^sha256:[a-f0-9]{64}$ ]] || { echo 'Immutable recorded images required.' >&2; exit 1; }
    [[ "$(docker image inspect -f '{{.Id}}' "$image")" == "$image" ]] || exit 1
done
for service in app worker web; do
    expected="${CURRENT[1]}"
    [[ "$service" != web ]] || expected="${CURRENT[2]}"
    [[ "$(docker inspect -f '{{.Image}}' "bunyan-${service}-1")" == "$expected" ]] || exit 1
done
email_runtime_disabled

export BUNYAN_APP_IMAGE="${TARGET[1]}" BUNYAN_WEB_IMAGE="${TARGET[2]}"
COMPOSE=(docker compose -f compose.yaml -f "$DEPLOY_DIR/compose.release.yaml" --env-file .env.production --env-file .env.mysql)
"${COMPOSE[@]}" config --quiet
"${COMPOSE[@]}" config --format json | /usr/bin/python3 -c '
import json,sys
c=json.load(sys.stdin)
assert all(str(c["services"][s]["environment"].get("EMAIL_OUTBOX_ENABLED", "")).lower()=="false" for s in ("app","worker"))
'
[[ "$MODE" == "--apply" ]] || { echo 'Rollback checks passed; no containers changed.'; exit 0; }

if ! "${COMPOSE[@]}" up -d --no-build --no-deps --pull never --force-recreate app worker web ||
    ! "$DEPLOY_DIR/scripts/health-check.sh" || ! email_runtime_disabled; then
    export BUNYAN_APP_IMAGE="${CURRENT[1]}" BUNYAN_WEB_IMAGE="${CURRENT[2]}"
    if ! "${COMPOSE[@]}" up -d --no-build --no-deps --pull never --force-recreate app worker web ||
        ! "$DEPLOY_DIR/scripts/health-check.sh" || ! email_runtime_disabled; then
        echo 'CRITICAL: Code recovery failed; retain database and investigate actual containers.' >&2
        exit 2
    fi
    echo 'Rollback failed; original code restored. No database rollback performed.' >&2
    exit 1
fi

email_publish_release_records
echo "Code rollback completed: $RELEASE; database retained."
