#!/usr/bin/env bash
set -Eeuo pipefail
umask 077

APP_DIR="/opt/bunyan"
DEPLOY_DIR="/opt/bunyan-deploy"
STATE_FILE="$DEPLOY_DIR/releases/current.env"

if [[ "$EUID" -ne 0 ]]; then
    echo "ERROR: Run using sudo."
    exit 1
fi

MODE="${1:---check}"

if [[ "$MODE" != "--check" && "$MODE" != "--apply" ]]; then
    echo "Usage: $0 --check|--apply"
    exit 1
fi


EMAIL_APPROVAL_MODE="${2:-}"
[[ "$#" -le 2 ]] || exit 1
if [[ -n "$EMAIL_APPROVAL_MODE" ]]; then
    [[ "$EMAIL_APPROVAL_MODE" == "--approve-email-migration" ||
       "$EMAIL_APPROVAL_MODE" == "--rollback-email-migration" ]] || exit 1
    for directory in /opt /opt/bunyan-deploy /opt/bunyan-deploy/scripts; do
        [[ -d "$directory" && ! -L "$directory" && "$(stat -c %u "$directory")" == 0 ]] || exit 1
        [[ $((8#$(stat -c %a "$directory") & 8#022)) == 0 ]] || exit 1
    done
    LIBRARY="$DEPLOY_DIR/scripts/email-migration-approval.sh"
    [[ -f "$LIBRARY" && ! -L "$LIBRARY" && "$(stat -c %u "$LIBRARY")" == 0 ]] || exit 1
    [[ $((8#$(stat -c %a "$LIBRARY") & 8#022)) == 0 ]] || exit 1
    source "$LIBRARY"
    if [[ "$EMAIL_APPROVAL_MODE" == "--rollback-email-migration" ]]; then
        if [[ "$MODE" == "--check" ]]; then email_migration_command check-rollback; else email_migration_command rollback; fi
    else
        if [[ "$MODE" == "--check" ]]; then email_migration_command check; else email_migration_command activate; fi
    fi
    exit 1
fi

cd "$APP_DIR"

# Prevent overlapping deployments
exec 9>/run/lock/bunyan-deploy.lock
flock -n 9 || {
    echo "ERROR: Another deployment is running."
    exit 1
}

# Load last verified production release
source "$STATE_FILE"

OLD_RELEASE="$RELEASE"
OLD_APP_IMAGE="$APP_IMAGE"
OLD_WEB_IMAGE="$WEB_IMAGE"

NEW_RELEASE=$(git rev-parse --short=12 HEAD)
NEW_APP_IMAGE="bunyan-app:release-$NEW_RELEASE"
NEW_WEB_IMAGE="bunyan-web:release-$NEW_RELEASE"

echo "[1/5] Validating images..."

docker image inspect "$NEW_APP_IMAGE" > /dev/null
docker image inspect "$NEW_WEB_IMAGE" > /dev/null
docker image inspect "$OLD_APP_IMAGE" > /dev/null
docker image inspect "$OLD_WEB_IMAGE" > /dev/null

# Verify recorded release matches running containers
for service in app worker; do
    actual=$(docker inspect -f '{{.Image}}' "bunyan-${service}-1")
    expected=$(docker image inspect -f '{{.Id}}' "$OLD_APP_IMAGE")
    [[ "$actual" == "$expected" ]] || {
        echo "ERROR: $service differs from recorded release."
        exit 1
    }
done

actual=$(docker inspect -f '{{.Image}}' bunyan-web-1)
expected=$(docker image inspect -f '{{.Id}}' "$OLD_WEB_IMAGE")
[[ "$actual" == "$expected" ]] || exit 1

echo "[2/5] Checking migration compatibility..."

git merge-base --is-ancestor "$OLD_RELEASE" HEAD || {
    echo "ERROR: Target is not a descendant of active release."
    exit 1
}

if ! git diff --quiet "$OLD_RELEASE" HEAD -- database/migrations; then
    echo "ERROR: Database migrations changed."
    echo "Manual migration review required before deployment."
    exit 1
fi

export BUNYAN_APP_IMAGE="$NEW_APP_IMAGE"
export BUNYAN_WEB_IMAGE="$NEW_WEB_IMAGE"

COMPOSE=(
    docker compose
    -f compose.yaml
    -f "$DEPLOY_DIR/compose.release.yaml"
    --env-file .env.production
    --env-file .env.mysql
)

"${COMPOSE[@]}" config --quiet

echo "[3/5] Running deployment preflight..."

"$DEPLOY_DIR/scripts/preflight.sh"

if [[ "$MODE" == "--check" ]]; then
    echo "Deployment validation passed."
    echo "No production changes performed."
    exit 0
fi

if [[ "$MODE" == "--apply" && "$NEW_RELEASE" == "$OLD_RELEASE" ]]; then
    echo "Release $NEW_RELEASE is already deployed."
    echo "No changes required."
    exit 0
fi

echo "[4/5] Creating backups..."

"$DEPLOY_DIR/scripts/backup-db.sh"
"$DEPLOY_DIR/scripts/backup-storage.sh"

rollback() {
    echo "Deployment failed. Restoring previous containers..."

    export BUNYAN_APP_IMAGE="$OLD_APP_IMAGE"
    export BUNYAN_WEB_IMAGE="$OLD_WEB_IMAGE"

    if ! "${COMPOSE[@]}" up -d \
        --no-build --no-deps --force-recreate \
        app worker web; then
        echo "CRITICAL: Automatic rollback failed."
        return 1
    fi

    "$DEPLOY_DIR/scripts/health-check.sh"
}

echo "[5/5] Activating new release..."

if ! "${COMPOSE[@]}" up -d \
    --no-build --no-deps --force-recreate \
    app worker web; then
    rollback || true
    exit 1
fi

if ! "$DEPLOY_DIR/scripts/health-check.sh"; then
    rollback || true
    exit 1
fi

# Update release records only after successful health checks
cp "$STATE_FILE" "$DEPLOY_DIR/releases/previous.env"

TEMP_STATE=$(mktemp "$DEPLOY_DIR/releases/.current.XXXXXX")

{
    echo "RELEASE=$NEW_RELEASE"
    echo "APP_IMAGE=$NEW_APP_IMAGE"
    echo "WEB_IMAGE=$NEW_WEB_IMAGE"
    echo "DEPLOYED_AT=$(date -u +%Y-%m-%dT%H:%M:%SZ)"
} > "$TEMP_STATE"

chmod 600 "$TEMP_STATE"
mv "$TEMP_STATE" "$STATE_FILE"

echo "Deployment successful: $NEW_RELEASE"
