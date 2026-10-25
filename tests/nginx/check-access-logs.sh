#!/bin/sh
# Run inside the built web image. Uses only synthetic secrets and loopback HTTP.
set -eu

nginx -t
test_root=$(mktemp -d /tmp/bunyan-log-audit.XXXXXX)
mkdir "$test_root/www"
chmod 755 "$test_root" "$test_root/www"
cat > "$test_root/nginx.conf" <<EOF
pid $test_root/nginx.pid;
error_log $test_root/error.log;
events {}
http {
    include /etc/nginx/conf.d/00-bunyan-safe-logging.conf;
    access_log $test_root/access.log bunyan_safe;
    server {
        listen 127.0.0.1:18081;
        root $test_root/www;
        location / { try_files \$uri /index.php?\$query_string; }
        location = /index.php { internal; return 204; }
        location = /up { return 204; }
        location = /unavailable { return 503; }
    }
}
EOF
nginx -t -c "$test_root/nginx.conf"
nginx -c "$test_root/nginx.conf" -g 'daemon off;' &
nginx_pid=$!
trap 'kill -QUIT "$nginx_pid" 2>/dev/null || true; wait "$nginx_pid" 2>/dev/null || true' EXIT

ready=0
for attempt in 1 2 3 4 5 6 7 8 9 10; do
    if wget -q -T 2 -O /dev/null http://127.0.0.1:18081/up; then
        ready=1
        break
    fi
    sleep 0.1
done
test "$ready" = 1

while IFS= read -r target; do
    wget -q -T 5 -O /dev/null \
        -U SAFELOG_SECRET \
        --header 'Referer: https://example.test/applications/verify/SAFELOG_SECRET?token=SAFELOG_SECRET' \
        --header 'Authorization: Bearer SAFELOG_SECRET' \
        --header 'Cookie: session=SAFELOG_SECRET' \
        "http://127.0.0.1:18081$target"
done <<'TARGETS'
/applications/verify/SAFELOG_SECRET?token=SAFELOG_SECRET
/attend/SAFELOG_SECRET?signature=SAFELOG_SECRET
/verify/SAFELOG_SECRET
/reviews?review_token=SAFELOG_SECRET
/admin/login?password=SAFELOG_SECRET
/programs/SAFELOG_SECRET/runs/SAFELOG_SECRET
/api/internal/automation/outbox/claim?api_key=SAFELOG_SECRET
/future-invitation/SAFELOG_SECRET
/applications%2Fverify%2FSAFELOG_SECRET
/?token=SAFELOG_SECRET
TARGETS

wget -q -T 5 -O /dev/null --post-data 'token=SAFELOG_SECRET' http://127.0.0.1:18081/reviews
if wget -S -T 5 -O /dev/null 'http://127.0.0.1:18081/unavailable?token=SAFELOG_SECRET' 2> "$test_root/failure-response"; then
    echo 'Expected the error fixture to return 503.' >&2
    exit 1
fi
grep -q '503' "$test_root/failure-response"

kill -QUIT "$nginx_pid"
wait "$nginx_pid"
trap - EXIT

if grep -q 'SAFELOG_SECRET' "$test_root/access.log"; then
    echo 'Synthetic secret leaked into the access log.' >&2
    exit 1
fi
for category in health application_verification workshop_attendance certificate_verification reviews admin_login programs internal_automation other home; do
    grep -q "\"route\":\"$category\"" "$test_root/access.log"
done
grep -q '"method":"POST"' "$test_root/access.log"
grep -q '"status":503' "$test_root/access.log"
grep -q '"client_address":"127.0.0.1"' "$test_root/access.log"
grep -q '"request_time":' "$test_root/access.log"
echo 'Nginx syntax and access-log privacy checks passed (including internal redirects).'
