#!/usr/bin/env bash
# Sourced only by the explicit activation/rollback branches before their lock.
# The Python controller acquires the EXISTING deployment lock exactly once.

email_migration_command() {
    local operation="$1"
    local controller="/opt/bunyan-deploy/scripts/protected_migration.py"
    [[ "$EUID" -eq 0 && -f "$controller" && ! -L "$controller" ]] || return 1
    [[ "$(stat -c %u "$controller")" == 0 ]] || return 1
    [[ $((8#$(stat -c %a "$controller") & 8#022)) == 0 ]] || return 1
    exec /usr/bin/python3 -B "$controller" "$operation" --approval email-outbox-040ba280e6dd
}

email_read_release_record() {
    /usr/bin/python3 -B - "$1" <<'PY'
import sys
sys.path.insert(0, "/opt/bunyan-deploy/scripts")
from approval_validation import parse_release, secure_read
try:
    record = parse_release(secure_read(sys.argv[1]))
    for key in ("RELEASE", "APP_IMAGE", "WEB_IMAGE", "DEPLOYED_AT"):
        print(record[key])
except Exception:
    print("Release record rejected.", file=sys.stderr)
    sys.exit(1)
PY
}

email_runtime_disabled() {
    docker exec --user www-data --workdir /var/www/html bunyan-app-1 php -r '
        require "vendor/autoload.php";
        $app = require "bootstrap/app.php";
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $flag = config("services.resend.verification_consumer_enabled");
        $absent = !is_file("app/Services/Automation/VerificationEmailConsumer.php");
        exit(getenv("EMAIL_OUTBOX_ENABLED") === "false" && ($flag === false || ($flag === null && $absent)) ? 0 : 1);
    ' >/dev/null 2>&1
}

email_publish_release_records() {
    /usr/bin/python3 -B - <<'PY'
import sys, time
sys.path.insert(0, "/opt/bunyan-deploy/scripts")
from approval_validation import atomic_write, parse_release, secure_read
from pathlib import Path
root = Path("/opt/bunyan-deploy/releases")
try:
    old = parse_release(secure_read(root / "current.env"))
    target = parse_release(secure_read(root / "previous.env"))
    target["DEPLOYED_AT"] = time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime())
    encode = lambda r: "".join(k + "=" + r[k] + "\n" for k in ("RELEASE", "APP_IMAGE", "WEB_IMAGE", "DEPLOYED_AT")).encode()
    atomic_write(root / "previous.env", encode(old))
    atomic_write(root / "current.env", encode(target))
except Exception:
    print("Release publication interrupted; inspect actual images and protected records before continuing.", file=sys.stderr)
    sys.exit(1)
PY
}
