#!/usr/bin/env bash
set -Eeuo pipefail

echo "[1/4] Checking containers..."

for container in bunyan-app-1 bunyan-web-1 bunyan-worker-1; do
    status=$(docker inspect -f '{{.State.Running}}' "$container")
    [[ "$status" == "true" ]] || exit 1
    echo "$container: OK"
done

echo "[2/4] Checking MySQL..."

status=$(docker inspect -f '{{.State.Health.Status}}' bunyan-mysql-1)
[[ "$status" == "healthy" ]] || exit 1

echo "MySQL: OK"

echo "[3/4] Checking Laravel HTTP..."

healthy=false

for attempt in {1..12}; do
    if curl -fsS \
        --max-time 5 \
        -H "Host: bunyanteam.tech" \
        http://127.0.0.1:8081/up \
        -o /dev/null; then
        healthy=true
        break
    fi

    echo "Waiting for Laravel ($attempt/12)..."
    sleep 5
done

[[ "$healthy" == "true" ]] || {
    echo "ERROR: Laravel health check failed"
    exit 1
}

echo "Laravel: OK"

echo "[4/4] Checking PHP-FPM..."

docker exec bunyan-app-1 php -v > /dev/null

echo "PHP-FPM container: OK"
echo "All production health checks passed!"
