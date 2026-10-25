#!/usr/bin/env bash
set -Eeuo pipefail

APP_DIR="/opt/bunyan"

if [[ "$EUID" -ne 0 ]]; then
    echo "ERROR: Run using sudo"
    exit 1
fi

cd "$APP_DIR"

# Ensure source tree is clean
test -z "$(git status --porcelain)" || {
    echo "ERROR: Uncommitted changes detected."
    exit 1
}

RELEASE=$(git rev-parse --short=12 HEAD)

echo "[1/3] Building Laravel release $RELEASE..."

docker build \
    --target app \
    -t "bunyan-app:release-$RELEASE" \
    .

echo "[2/3] Building Nginx release..."

docker build \
    --target web \
    -t "bunyan-web:release-$RELEASE" \
    .

echo "[3/3] Verifying images..."

docker run --rm "bunyan-app:release-$RELEASE" php -v

docker run --rm "bunyan-web:release-$RELEASE" nginx -t

echo "Release build completed: $RELEASE"
echo "Production containers were not changed."
