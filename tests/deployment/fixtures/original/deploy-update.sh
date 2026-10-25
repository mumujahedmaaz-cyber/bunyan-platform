#!/usr/bin/env bash
set -Eeuo pipefail

APP_DIR="/opt/bunyan"
DEPLOY_DIR="/opt/bunyan-deploy"
MODE="${1:---check}"

if [[ "$EUID" -ne 0 ]]; then
    echo "ERROR: Run using sudo."
    exit 1
fi

if [[ "$MODE" != "--check" && "$MODE" != "--apply" ]]; then
    echo "Usage: $0 --check|--apply"
    exit 1
fi

cd "$APP_DIR"

echo "[1/4] Checking production..."
"$DEPLOY_DIR/scripts/preflight.sh"

ACTIVE_RELEASE=$(
    sed -n 's/^RELEASE=//p' \
    "$DEPLOY_DIR/releases/current.env"
)
TARGET_RELEASE=$(git rev-parse --short=12 HEAD)

echo "Active: $ACTIVE_RELEASE"
echo "Target: $TARGET_RELEASE"

if [[ "$ACTIVE_RELEASE" == "$TARGET_RELEASE" ]]; then
    echo "No new release to deploy."
    exit 0
fi

echo "Checking application changes..."

# Ensure the target belongs to the active release history
git merge-base --is-ancestor "$ACTIVE_RELEASE" HEAD || {
    echo "ERROR: Invalid release history."
    exit 1
}

# Ignore workflow-only and README changes
if git diff --quiet "$ACTIVE_RELEASE" HEAD -- \
    . \
    ':(exclude).github/workflows/**' \
    ':(exclude)README.md'; then

    echo "No application changes detected."
    echo "Skipping Docker build and deployment."
    exit 0
fi

echo "Application changes detected."

if [[ "$MODE" == "--check" ]]; then
    echo "[2/4] Building release images..."
    "$DEPLOY_DIR/scripts/build-release.sh"

    echo "[3/4] Validating deployment..."
    "$DEPLOY_DIR/scripts/activate-release.sh" --check

    echo "[4/4] Preparation complete."
    echo "Run with --apply to deploy."
else
    echo "[2/4] Verifying release images..."

    docker image inspect \
        "bunyan-app:release-$TARGET_RELEASE" \
        "bunyan-web:release-$TARGET_RELEASE" \
        > /dev/null

    echo "[3/4] Activating release..."
    "$DEPLOY_DIR/scripts/activate-release.sh" --apply

    echo "[4/4] Deployment complete."
fi
