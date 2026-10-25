#!/usr/bin/env bash
set -Eeuo pipefail

cd /opt/bunyan

echo "[1/5] Checking Git..."
test "$(git branch --show-current)" = "main"
test -z "$(git status --porcelain)"
echo "Git OK"

echo "[2/5] Validating Docker Compose..."
docker compose \
  --env-file .env.production \
  --env-file .env.mysql \
  config --quiet
echo "Compose OK"

echo "[3/5] Checking MySQL..."
test "$(docker inspect -f '{{.State.Health.Status}}' bunyan-mysql-1)" = "healthy"
echo "MySQL OK"

echo "[4/5] Checking Laravel..."
curl --fail --silent --show-error \
  --max-time 10 \
  -H "Host: bunyanteam.tech" \
  http://127.0.0.1:8081/up \
  -o /dev/null
echo "Laravel OK"

echo "[5/5] Checking Queue Worker..."
test "$(docker inspect -f '{{.State.Running}}' bunyan-worker-1)" = "true"
echo "Worker OK"

echo "All pre-deployment checks passed!"
