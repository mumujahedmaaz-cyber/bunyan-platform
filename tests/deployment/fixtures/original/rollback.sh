#!/usr/bin/env bash
set -Eeuo pipefail

APP_DIR="/opt/bunyan"
DEPLOY_DIR="/opt/bunyan-deploy"

RELEASE="${1:-ceb2c693faa8}"
MODE="${2:---check}"

if [[ "$EUID" -ne 0 ]]; then
    echo "ERROR: Run using sudo."
    exit 1
fi

if [[ ! "$RELEASE" =~ ^[a-f0-9]{12}$ ]]; then
    echo "ERROR: Invalid release ID."
    exit 1
fi

APP_IMAGE="bunyan-app:stable-$RELEASE"
WEB_IMAGE="bunyan-web:stable-$RELEASE"

cd "$APP_DIR"

echo "[1/3] Checking rollback images..."

docker image inspect "$APP_IMAGE" > /dev/null
docker image inspect "$WEB_IMAGE" > /dev/null

echo "Laravel: $APP_IMAGE"
echo "Nginx:   $WEB_IMAGE"

export BUNYAN_APP_IMAGE="$APP_IMAGE"
export BUNYAN_WEB_IMAGE="$WEB_IMAGE"

COMPOSE=(
    docker compose
    -f compose.yaml
    -f "$DEPLOY_DIR/compose.release.yaml"
    --env-file .env.production
    --env-file .env.mysql
)

echo "[2/3] Validating rollback configuration..."

"${COMPOSE[@]}" config --quiet

if [[ "$MODE" == "--check" ]]; then
    echo "Rollback configuration is valid."
    echo "No production containers were changed."
    exit 0
fi

if [[ "$MODE" != "--apply" ]]; then
    echo "ERROR: Use --check or --apply."
    exit 1
fi

exec 9>/run/lock/bunyan-deploy.lock
flock -n 9 || {
    echo "ERROR: Another deployment is running."
    exit 1
}

echo "[3/3] Restoring application containers..."

"${COMPOSE[@]}" up \
    -d \
    --no-build \
    --no-deps \
    --force-recreate \
    app worker web

echo "Checking Laravel health..."

curl --fail --silent --show-error \
    --max-time 15 \
    http://127.0.0.1:8081/up \
    -o /dev/null

echo "Rollback completed: $RELEASE"
