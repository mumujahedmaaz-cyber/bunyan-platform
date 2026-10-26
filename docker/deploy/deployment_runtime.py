"""Ubuntu/Docker adapter. All subprocess failures have sanitized public errors."""

import gzip
import io
import os
from pathlib import Path
import re
import shlex
import stat
import subprocess
import tarfile
import time
import tempfile

from approval_validation import (APPROVAL_ID, BASELINE, COMMIT, HASH, UUID, Denied, IMAGE, MIGRATION,
                                 MIGRATION_NAME, atomic_write, canonical, decode,
                                 digest, parse_release, require, secure_directory,
                                 secure_read, validate_image_manifest, validate_manifests)

APP = Path("/opt/bunyan")
DEPLOY = Path("/opt/bunyan-deploy")
SCRIPTS = DEPLOY / "scripts"
STATE = DEPLOY / "state"
LOCK = Path("/run/lock/bunyan-deploy.lock")
APPROVAL_FILE = DEPLOY / ("approvals/" + APPROVAL_ID + ".json")
TRUSTED_DATABASE_FILE = DEPLOY / "approvals/email-outbox-database-source.json"
SOURCE_BINDING = str(TRUSTED_DATABASE_FILE)
MYSQL_CONTAINER = "bunyan-mysql-1"
JOURNAL_FILE = STATE / "email-outbox-preparation.json"
TIMER = "bunyan-scheduler.timer"
SERVICE = "bunyan-scheduler.service"
PACKAGE = ("approval_validation.py", "deployment_runtime.py", "protected_migration.py", "probe.php", "backup_database.py")
SCRIPT_NAMES = ("activate-release.sh", "rollback.sh", "backup-db.sh", "backup-storage.sh",
                "preflight.sh", "health-check.sh", "deploy-update.sh", "daily-backup.sh", "build-release.sh",
                "email-migration-approval.sh", "prepare-email-migration.sh")
BINDINGS = tuple(str(path) for path in (
    APP / "compose.yaml", APP / ".env.production", APP / ".env.mysql",
    DEPLOY / "compose.release.yaml", TRUSTED_DATABASE_FILE, *(SCRIPTS / name for name in (*SCRIPT_NAMES, *PACKAGE))))
CONFIG_NAMES = ("compose.yaml", ".env.production", ".env.mysql", "compose.release.yaml")
SOURCE_PATHS = ("app", "config", "routes", "database", "resources/views", "bootstrap/app.php",
                "bootstrap/providers.php", "composer.json", "composer.lock")


def run(arguments, *, data=None, env=None, timeout=180, cwd=None):
    try:
        result = subprocess.run([str(argument) for argument in arguments], input=data,
                                stdout=subprocess.PIPE, stderr=subprocess.PIPE,
                                env=env, timeout=timeout, cwd=cwd, close_fds=True, check=False)
    except (OSError, subprocess.TimeoutExpired):
        raise Denied("external_command_failed_or_timed_out") from None
    require(result.returncode == 0, "external_command_failed")
    return result.stdout


def hash_file(path):
    sha = __import__("hashlib").sha256()
    with open(path, "rb") as source:
        for chunk in iter(lambda: source.read(1024 * 1024), b""):
            sha.update(chunk)
    return sha.hexdigest()


def validate_database_source(source):
    """name identifies a schema; server_uuid identifies its MySQL instance."""
    require(type(source) is dict and set(source) == {"name", "server_uuid", "container_id", "image"},
            "database_source_fields_required")
    require(type(source["name"]) is str and re.fullmatch(r"[A-Za-z0-9_]+", source["name"])
            and type(source["server_uuid"]) is str and UUID.fullmatch(source["server_uuid"])
            and type(source["container_id"]) is str and HASH.fullmatch(source["container_id"])
            and type(source["image"]) is str and IMAGE.fullmatch(source["image"]), "database_source_invalid")
    return source


def trusted_database_identity():
    raw = secure_read(TRUSTED_DATABASE_FILE)
    require(TRUSTED_DATABASE_FILE.lstat().st_mode & 0o077 == 0, "database_identity_must_be_private")
    value = decode(raw)
    require(type(value) is dict and set(value) == {"version", "source", "approved_by", "approved_at"}
            and type(value["version"]) is int and value["version"] == 1,
            "trusted_database_identity_invalid")
    validate_database_source(value["source"])
    require(type(value["approved_by"]) is str and re.fullmatch(r"[A-Za-z0-9_.@-]{1,100}", value["approved_by"])
            and value["approved_by"] != "REVIEW_REQUIRED"
            and type(value["approved_at"]) is int and 0 < value["approved_at"] <= int(time.time()),
            "database_identity_approval_required")
    return value, digest(raw)


def approve_database_identity(observation, actual_source, confirmation, approver, now=None):
    now = int(time.time()) if now is None else now
    require(type(observation) is dict and set(observation) == {"version", "source", "observed_at"}
            and type(observation["version"]) is int and observation["version"] == 1
            and type(observation["observed_at"]) is int
            and 0 <= now - observation["observed_at"] <= 3600, "fresh_source_observation_required")
    validate_database_source(observation["source"])
    validate_database_source(actual_source)
    require(actual_source == observation["source"] and confirmation == ":".join(
        actual_source[key] for key in ("name", "server_uuid", "container_id", "image")),
        "independent_source_identity_mismatch")
    require(type(approver) is str and re.fullmatch(r"[A-Za-z0-9_.@-]{1,100}", approver)
            and approver != "REVIEW_REQUIRED", "named_independent_approver_required")
    return {"version": 1, "source": actual_source, "approved_by": approver, "approved_at": now}


def observe_database_source(schema):
    require(type(schema) is str and re.fullmatch(r"[A-Za-z0-9_]+", schema), "schema_name_required")
    item = decode(run(["docker", "inspect", MYSQL_CONTAINER]))[0]
    require(item["State"]["Running"] is True and item["State"].get("Health", {}).get("Status") == "healthy",
            "database_container_not_healthy")
    labels = item["Config"].get("Labels") or {}
    require(labels.get("com.docker.compose.project") == "bunyan"
            and labels.get("com.docker.compose.service") == "mysql", "database_container_identity_invalid")
    require(HASH.fullmatch(item["Id"]) and IMAGE.fullmatch(item["Image"]), "database_container_id_invalid")
    # The schema is passed as an argument, never obtained from host environment.
    # Reject stale container MYSQL_DATABASE instead of silently dumping it.
    script = '''set -eu
test "$MYSQL_DATABASE" = "$1"
export MYSQL_PWD="$MYSQL_PASSWORD"
exec mysql --protocol=SOCKET -u "$MYSQL_USER" --batch --skip-column-names --database "$1" -e 'SELECT DATABASE(),@@server_uuid,VERSION()'
'''
    columns = run(["docker", "exec", item["Id"], "sh", "-c", script, "sh", schema]).decode().strip().split("\t")
    require(len(columns) == 3 and columns[0] == schema and columns[2].startswith("8.4."),
            "database_schema_or_version_changed")
    return validate_database_source({"name": columns[0], "server_uuid": columns[1],
                                     "container_id": item["Id"], "image": item["Image"]})


def running_database_identity(profile="email"):
    raw = run(["docker", "exec", "-i", "--user", "www-data", "--workdir", "/var/www/html",
               "bunyan-app-1", "php"], data=secure_read(SCRIPTS / ("saddad_probe.php" if profile == "saddad" else "probe.php")))
    probe = decode(raw)
    runtime = probe["runtime"]
    require(runtime["environment"] == "production" and runtime["debug"] is False,
            "database_observation_requires_production_runtime")
    if profile == "email":
        require(runtime["environment_flag"] == "false"
                and (runtime["flag"] is False or (runtime["flag"] is None and not runtime["consumer_present"])),
                "database_observation_requires_disabled_production_runtime")
    elif profile == "saddad":
        require((runtime["ai_enabled"] is False and runtime["ai_environment_flag"] == "false")
                or (runtime["saddad_present"] is False and runtime["ai_enabled"] is None
                    and runtime["ai_environment_flag"] in (False, None, "false")),
                "saddad_ai_must_be_disabled")
    else:
        raise Denied("unknown_database_backup_profile")
    identity = probe["identity"]
    require(identity["version"].startswith("8.4."), "mysql_84_required")
    return identity


def verify_database_source(source, application_identity=None):
    validate_database_source(source)
    require(observe_database_source(source["name"]) == source, "database_source_not_approved")
    if application_identity is not None:
        require(all(application_identity[key] == source[key] for key in ("name", "server_uuid")),
                "application_and_backup_database_differ")


def create_database_backup(directory, profile="email"):
    """Used by the real backup entry point; no environment bypass or receipt argument."""
    trusted, trusted_hash = trusted_database_identity()
    source = trusted["source"]
    verify_database_source(source, running_database_identity(profile))
    secure_directory(directory)
    descriptor, temporary = tempfile.mkstemp(prefix="bunyan-mysql-" + time.strftime("%Y%m%dT%H%M%SZ", time.gmtime()) + ".",
                                            suffix=".sql.gz.partial", dir=directory)
    path = Path(temporary.removesuffix(".partial"))
    dump = compressor = None
    try:
        # Verify again inside the same immutable container immediately before
        # mysqldump. Neither MYSQL_DATABASE nor a caller's UUID can select source.
        script = '''set -eu
test "$MYSQL_DATABASE" = "$1"
export MYSQL_PWD="$MYSQL_PASSWORD"
observed=$(mysql --protocol=SOCKET -u "$MYSQL_USER" --batch --skip-column-names --database "$1" -e 'SELECT DATABASE(),@@server_uuid')
expected=$(printf '%s\\t%s' "$1" "$2")
test "$observed" = "$expected"
exec mysqldump --protocol=SOCKET -u "$MYSQL_USER" --single-transaction --quick --no-tablespaces --set-gtid-purged=OFF --databases "$1"
'''
        with os.fdopen(descriptor, "wb") as output:
            dump = subprocess.Popen(["docker", "exec", source["container_id"], "sh", "-c", script,
                                     "sh", source["name"], source["server_uuid"]],
                                    stdout=subprocess.PIPE, stderr=subprocess.DEVNULL, close_fds=True)
            compressor = subprocess.Popen(["gzip", "-c"], stdin=dump.stdout, stdout=output,
                                          stderr=subprocess.DEVNULL, close_fds=True)
            dump.stdout.close()
            require(compressor.wait(timeout=120) == 0 and dump.wait(timeout=10) == 0, "database_dump_failed")
            output.flush()
            os.fsync(output.fileno())
        verify_database_source(source, running_database_identity(profile))
        checksum = verify_backup(temporary, "database")
        os.rename(temporary, path)
        record = {"path": str(path), "sha256": checksum, "finished_at": int(time.time()),
                  "source": source, "source_identity_sha256": trusted_hash}
        atomic_write(Path(str(path) + ".receipt.json"), canonical(record), exclusive=True)
        return record
    except (OSError, subprocess.TimeoutExpired):
        raise Denied("database_dump_failed") from None
    finally:
        for process in (compressor, dump):
            if process is not None and process.poll() is None:
                process.kill()
                process.wait(timeout=10)
        if os.path.lexists(temporary):
            os.unlink(temporary)


def archive_manifest(data):
    """Read a docker-cp archive, without extracting paths or following links."""
    result = {}
    try:
        with tarfile.open(fileobj=io.BytesIO(data), mode="r:") as archive:
            for entry in archive:
                name = entry.name.removeprefix("./")
                if name in {"migrations", "migrations/"}:
                    require(entry.isdir(), "migration_root_not_a_directory")
                    continue
                pieces = name.split("/")
                require(len(pieces) == 2 and pieces[0] == "migrations"
                        and re.fullmatch(r"[A-Za-z0-9_.-]+", pieces[1])
                        and pieces[1] not in {".", ".."} and entry.isfile()
                        and entry.size <= 2 * 1024 * 1024, "unexpected_image_migration_entry")
                path = "database/" + name
                require(path not in result, "duplicate_image_migration_entry")
                result[path] = {"sha256": digest(archive.extractfile(entry).read()),
                                "mode": entry.mode & 0o7777}
    except (tarfile.TarError, OSError):
        raise Denied("image_migration_archive_invalid") from None
    require(bool(result), "empty_migration_manifest")
    return result


def verify_backup(path, kind, expected_tables=None):
    info = Path(path).lstat()
    require(stat.S_ISREG(info.st_mode) and info.st_uid == 0 and info.st_nlink == 1
            and info.st_mode & 0o077 == 0 and info.st_size > 0, "backup_file_untrusted")
    secure_directory(Path(path).parent)
    found_table = False
    tables, completed = set(), False
    # Read to EOF so gzip footer/CRC corruption after tar's end marker is caught.
    try:
        with gzip.open(path, "rb") as source:
            if kind == "database":
                for line in source:
                    found_table |= line.startswith(b"CREATE TABLE ")
                    match = re.match(rb"CREATE TABLE `([A-Za-z0-9_]+)`", line)
                    if match:
                        tables.add(match[1].decode())
                    completed |= line.startswith(b"-- Dump completed on ")
            else:
                while source.read(1024 * 1024):
                    pass
        if kind == "database":
            require(found_table and completed, "database_backup_incomplete")
            if expected_tables is not None:
                require(tables == set(expected_tables), "database_backup_table_set_mismatch")
        else:
            with tarfile.open(path, "r:gz") as archive:
                require(any(True for _ in archive), "storage_backup_empty")
    except (gzip.BadGzipFile, EOFError, tarfile.TarError, OSError):
        raise Denied("backup_archive_invalid") from None
    return hash_file(path)


class UbuntuRuntime:
    baseline = BASELINE
    bindings = BINDINGS
    validate_manifests = staticmethod(validate_manifests)
    validate_image_manifest = staticmethod(validate_image_manifest)
    probe_name = "probe.php"
    backup_database_script = "backup-db.sh"
    migration_container_name = "bunyan-email-outbox-migration"
    restore_container_name = "bunyan-email-backup-restore"
    migration_paths = (MIGRATION,)
    migration_environment = ("-e", "EMAIL_OUTBOX_ENABLED=false")
    def __init__(self, approval, config_directory):
        self.approval = approval
        self.config_directory = Path(config_directory)
        self.direction = "candidate"

    def bind_files(self):
        for name in self.bindings:
            path = Path(name)
            if name.startswith(str(APP) + "/"):
                # Checkout owners may be deploy users. Bytes are approval-bound,
                # then copied to a root-owned snapshot before Compose uses them.
                require(path.is_file() and not path.is_symlink(), "configuration_file_invalid")
                data = path.read_bytes()
            else:
                data = secure_read(path)
            require(digest(data) == self.approval["bindings"][name], "deployment_binding_changed")

    def resolve_target(self, expected=None):
        require(run(["git", "-C", APP, "branch", "--show-current"]).strip() == b"main"
                and not run(["git", "-C", APP, "status", "--porcelain"]).strip(), "clean_main_checkout_required")
        target = run(["git", "-C", APP, "rev-parse", "--verify", "HEAD^{commit}"]).decode().strip()
        require(COMMIT.fullmatch(target) and target not in {self.baseline, "0" * 40}, "final_candidate_required")
        if expected is not None:
            require(target == expected, "candidate_checkout_changed")
        return target

    def snapshot_configuration(self):
        secure_directory(self.config_directory)
        sources = {"compose.yaml": APP / "compose.yaml", ".env.production": APP / ".env.production",
                   ".env.mysql": APP / ".env.mysql", "compose.release.yaml": DEPLOY / "compose.release.yaml"}
        for name, source in sources.items():
            target = self.config_directory / name
            if target.exists():
                data = secure_read(target)
            else:
                data = source.read_bytes()
                require(digest(data) == self.approval["bindings"][str(source)], "configuration_changed_during_snapshot")
                atomic_write(target, data, exclusive=True)
            require(digest(data) == self.approval["bindings"][str(source)], "configuration_snapshot_changed")

    def compose(self, *arguments, direction=None, data=None, timeout=180):
        direction = direction or self.direction
        environment = os.environ.copy()
        environment.update(BUNYAN_APP_IMAGE=self.approval["images"][direction + "_app"],
                           BUNYAN_WEB_IMAGE=self.approval["images"][direction + "_web"])
        command = ["docker", "compose", "--project-name", "bunyan",
                   "-f", self.config_directory / "compose.yaml", "-f", self.config_directory / "compose.release.yaml",
                   "--env-file", self.config_directory / ".env.production", "--env-file", self.config_directory / ".env.mysql"]
        return run([*command, *arguments], env=environment, data=data, timeout=timeout)

    def configuration(self):
        configuration = decode(self.compose("config", "--format", "json"))
        require(configuration["name"] == "bunyan", "compose_project_changed")
        for service in ("app", "worker", "web"):
            configured = configuration["services"][service]
            expected = self.approval["images"]["candidate_web" if service == "web" else "candidate_app"]
            require(configured["image"] == expected, "compose_image_not_approved")
            require(not configured.get("entrypoint"), "unreviewed_container_entrypoint")
            if service != "web":
                require(str(configured["environment"].get("EMAIL_OUTBOX_ENABLED", "")).lower() == "false",
                        "effective_environment_must_disable_email")
                require(configured["environment"].get("APP_MAINTENANCE_DRIVER", "file") == "file",
                        "file_maintenance_required")

    def git_manifest(self, release):
        result = {}
        raw = run(["git", "-C", APP, "ls-tree", "-rz", release, "--", "database/migrations"])
        for entry in raw.split(b"\0"):
            if not entry:
                continue
            header, name = entry.split(b"\t", 1)
            mode, kind, blob = header.decode().split()
            path = name.decode("ascii")
            require(mode in {"100644", "100755"} and kind == "blob"
                    and re.fullmatch(r"database/migrations/[A-Za-z0-9_.-]+", path), "unexpected_git_migration_entry")
            result[path] = {"sha256": digest(run(["git", "-C", APP, "cat-file", "blob", blob])),
                            "mode": int(mode[-3:], 8)}
        return result

    def approval_manifest_hashes(self, candidate):
        # Git defines the approved tree; a build context's filesystem modes do not.
        old, new = self.git_manifest(self.baseline), self.git_manifest(candidate)
        hashes = {"baseline": digest(canonical(old)), "candidate": digest(canonical(new))}
        self.validate_manifests(old, new, hashes)
        return hashes

    def image_manifest(self, image):
        require(IMAGE.fullmatch(image), "immutable_image_required")
        require(decode(run(["docker", "image", "inspect", image]))[0]["Id"] == image, "image_identity_changed")
        container = run(["docker", "create", "--network", "none", "--read-only", "--entrypoint", "/bin/true", image]).decode().strip()
        require(re.fullmatch(r"[a-f0-9]{64}", container), "audit_container_invalid")
        try:
            return archive_manifest(run(["docker", "cp", container + ":/var/www/html/database/migrations", "-"]))
        finally:
            run(["docker", "rm", container])

    def verify_image_source(self, image, release):
        expected = {}
        raw = run(["git", "-C", APP, "ls-tree", "-rz", release, "--", *SOURCE_PATHS])
        for entry in raw.split(b"\0"):
            if entry:
                header, path = entry.split(b"\t", 1)
                mode, kind, blob = header.decode().split()
                require(mode in {"100644", "100755"} and kind == "blob", "unexpected_source_entry")
                expected[path.decode()] = digest(run(["git", "-C", APP, "cat-file", "blob", blob]))
        container = run(["docker", "create", "--network", "none", "--read-only", "--entrypoint", "/bin/true", image]).decode().strip()
        require(re.fullmatch(r"[a-f0-9]{64}", container), "audit_container_invalid")
        observed = {}
        try:
            for path in SOURCE_PATHS:
                data = run(["docker", "cp", container + ":/var/www/html/" + path, "-"])
                with tarfile.open(fileobj=io.BytesIO(data), mode="r:") as archive:
                    for entry in archive:
                        name = entry.name.removeprefix("./")
                        if entry.isdir():
                            require(not entry.issym() and ".." not in name.split("/"), "unexpected_source_directory")
                            continue
                        full = str(Path(path).parent / name).replace("\\", "/")
                        require(entry.isfile() and full in expected and full not in observed
                                and entry.size <= 4 * 1024 * 1024, "image_source_file_not_approved")
                        observed[full] = digest(archive.extractfile(entry).read())
        finally:
            run(["docker", "rm", container])
        require(observed == expected, "image_application_source_mismatch")

    def manifests(self):
        candidate = self.resolve_target(self.approval["candidate"])
        run(["git", "-C", APP, "merge-base", "--is-ancestor", self.baseline, candidate])
        old, new = self.git_manifest(self.baseline), self.git_manifest(candidate)
        self.validate_manifests(old, new, self.approval["manifest_sha256"])
        for direction, expected in (("baseline", old), ("candidate", new)):
            validate_image_manifest(self.image_manifest(self.approval["images"][direction + "_app"]),
                                    expected, self.baseline if direction == "baseline" else candidate)
            self.verify_image_source(self.approval["images"][direction + "_app"],
                                     self.baseline if direction == "baseline" else candidate)
            web = self.approval["images"][direction + "_web"]
            require(decode(run(["docker", "image", "inspect", web]))[0]["Id"] == web, "web_image_missing")
        return old

    def current(self):
        record = parse_release(secure_read(DEPLOY / "releases/current.env"))
        full = run(["git", "-C", APP, "rev-parse", "--verify", record["RELEASE"] + "^{commit}"]).decode().strip()
        require(full in {self.baseline, self.approval["candidate"]}, "active_release_not_approved")
        direction = "baseline" if full == self.baseline else "candidate"
        for kind in ("app", "web"):
            actual = decode(run(["docker", "image", "inspect", record[kind.upper() + "_IMAGE"]]))[0]["Id"]
            require(actual == self.approval["images"][direction + "_" + kind], "recorded_image_not_approved")
        return {"release": full, "record": record}

    def containers(self, direction=None, allow_stopped=False, allow_pair=False):
        for service in ("app", "worker", "web"):
            inspected = decode(run(["docker", "inspect", "bunyan-" + service + "-1"]))[0]
            kind = "web" if service == "web" else "app"
            expected = ({self.approval["images"][key + "_" + kind] for key in ("baseline", "candidate")}
                        if allow_pair else {self.approval["images"][(direction or self.direction) + "_" + kind]})
            require(inspected["Image"] in expected, "running_image_not_approved")
            require(inspected["Config"]["Labels"].get("com.docker.compose.project") == "bunyan"
                    and inspected["Config"]["Labels"].get("com.docker.compose.service") == service,
                    "container_project_identity_changed")
            if not allow_stopped:
                require(inspected["State"]["Running"] is True, "required_container_not_running")
            if service != "web":
                environment = inspected["Config"]["Env"]
                flags = [entry for entry in environment if entry.startswith("EMAIL_OUTBOX_ENABLED=")]
                require(flags == ["EMAIL_OUTBOX_ENABLED=false"], "running_environment_must_disable_email")

    def probe(self, direction=None, running=False):
        payload = secure_read(SCRIPTS / self.probe_name)
        if running:
            raw = run(["docker", "exec", "-i", "--user", "www-data", "--workdir", "/var/www/html",
                       "bunyan-app-1", "php"], data=payload)
        else:
            raw = self.compose("run", "--rm", "--no-deps", "-T", "--pull", "never",
                               "--user", "www-data", "--workdir", "/var/www/html", "app", "php",
                               direction=direction, data=payload)
        value = decode(raw)
        identity = value["identity"]
        require({key: identity[key] for key in ("name", "server_uuid")} ==
                {key: self.approval["database"][key] for key in ("name", "server_uuid")}
                and identity["version"].startswith("8.4."), "database_identity_or_version_changed")
        runtime = value["runtime"]
        require(runtime["environment"] == "production" and runtime["debug"] is False
                and runtime["environment_flag"] == "false" and runtime["has_key"] is True,
                "runtime_security_configuration_invalid")
        require(runtime["flag"] is False or (runtime["flag"] is None and not runtime["consumer_present"]),
                "cached_email_flag_must_be_false")
        return value

    def scheduler(self):
        for key, unit in (("timer", TIMER), ("service", SERVICE)):
            require(digest(run(["systemctl", "cat", unit])) == self.approval["scheduler_sha256"][key],
                    "scheduler_unit_changed")
        command = run(["systemctl", "show", SERVICE, "--property=ExecStart", "--value"]).decode()
        matches = re.findall(r"argv\[\]=([^;]+);", command)
        require(len(matches) == 1 and shlex.split(matches[0].strip()) == [
            "/usr/bin/docker", "exec", "--user", "www-data", "--workdir", "/var/www/html",
            "bunyan-app-1", "php", "artisan", "schedule:run", "--no-interaction"], "scheduler_command_changed")
        require(run(["systemctl", "show", SERVICE, "--property=TimeoutStartUSec", "--value"]).strip()
                in {b"1min 30s", b"90s"}, "scheduler_timeout_changed")
        require(run(["systemctl", "show", SERVICE, "--property=Type", "--value"]).strip() == b"oneshot",
                "scheduler_service_type_changed")
        require(run(["systemctl", "show", TIMER, "--property=AccuracyUSec", "--value"]).strip() == b"1s",
                "scheduler_accuracy_changed")
        require(run(["systemctl", "show", TIMER, "--property=Persistent", "--value"]).strip() == b"no",
                "scheduler_persistence_changed")
        calendar = run(["systemctl", "show", TIMER, "--property=TimersCalendar", "--value"]).decode()
        require("OnCalendar=*-*-* *:*:00 UTC" in calendar, "scheduler_calendar_changed")
        require(run(["systemctl", "show", TIMER, "--property=Unit", "--value"]).strip() == SERVICE.encode(),
                "scheduler_target_changed")
        return run(["systemctl", "show", TIMER, "--property=ActiveState", "--value"]).strip() == b"active"

    def initial_preflight(self):
        run([SCRIPTS / "preflight.sh"])
        require(self.probe(running=True)["runtime"]["maintenance"] is False, "preexisting_maintenance_mode")

    def assert_no_migration_container(self):
        existing = run(["docker", "ps", "-a", "--filter", "name=^/" + self.migration_container_name + "$", "--format", "{{.Names}}"])
        require(not existing.strip(), "migration_container_requires_manual_reconciliation")

    def quiesce(self, recovery=False):
        run(["systemctl", "stop", TIMER])
        for _ in range(106):
            state = run(["systemctl", "show", SERVICE, "--property=ActiveState", "--value"]).strip()
            if state == b"inactive":
                break
            require(state in {b"active", b"activating", b"deactivating"}, "scheduler_drain_failed")
            time.sleep(1)
        else:
            raise Denied("scheduler_drain_timed_out")
        # Timeout of docker's client need not terminate the exec process inside
        # a container. Verify no scheduler/consumer process remains inside it.
        app = decode(run(["docker", "inspect", "bunyan-app-1"]))[0]
        if app["State"]["Running"]:
            processes = run(["docker", "top", "bunyan-app-1", "-eo", "pid,args"]).decode()
            require(not re.search(r"artisan\s+(?:schedule:|bunyan:)", processes), "scheduler_exec_still_running")
        self.compose("run", "--rm", "--no-deps", "-T", "--pull", "never", "--user", "www-data",
                     "--workdir", "/var/www/html", "app", "php", "artisan", "down", "--retry=60", "--no-interaction")
        self.compose("stop", "--timeout", "120", "worker", "web", timeout=180)
        self.assert_quiesced(allow_unclean=recovery)

    def assert_quiesced(self, allow_unclean=False):
        require(run(["systemctl", "show", TIMER, "--property=ActiveState", "--value"]).strip() == b"inactive",
                "scheduler_timer_not_paused")
        for service in ("worker", "web"):
            item = decode(run(["docker", "inspect", "bunyan-" + service + "-1"]))[0]
            require(item["State"]["Running"] is False and (allow_unclean or item["State"]["ExitCode"] == 0),
                    "container_not_cleanly_drained")
        require(self.probe(direction="candidate")["runtime"]["maintenance"] is True, "maintenance_not_active")

    def flush_backup(self, path):
        descriptor = os.open(path, os.O_RDONLY | os.O_NOFOLLOW)
        try:
            os.fsync(descriptor)
        finally:
            os.close(descriptor)
        directory = os.open(Path(path).parent, os.O_RDONLY | os.O_DIRECTORY)
        try:
            os.fsync(directory)
        finally:
            os.close(directory)

    def restore_database_backup(self, path, checksum, baseline):
        """Restore into a NEW isolated MySQL container, never the running DB.

        No production credentials, existing volumes, ports, or network are passed.
        --rm removes the new anonymous MySQL volume on normal container removal.
        """
        image = self.approval["database"]["restore_image"]
        require(decode(run(["docker", "image", "inspect", image]))[0]["Id"] == image, "restore_image_missing")
        existing = run(["docker", "ps", "-a", "--filter", "name=^/" + self.restore_container_name + "$", "--format", "{{.Names}}"])
        require(not existing.strip(), "restore_container_requires_manual_review")
        container = run(["docker", "run", "--rm", "--detach", "--pull", "never", "--network", "none",
                         "--name", self.restore_container_name, "--label", "bunyan.backup-restore=" + checksum,
                         "--env", "MYSQL_ALLOW_EMPTY_PASSWORD=yes", image, "--skip-networking"]).decode().strip()
        require(re.fullmatch(r"[a-f0-9]{64}", container), "restore_container_invalid")
        producer = consumer = None
        try:
            callback = getattr(self, "on_restore_container", None)
            require(callable(callback), "durable_restore_intent_recorder_required")
            callback(container)
            for _ in range(120):
                try:
                    run(["docker", "exec", container, "sh", "-c", 'test "$(cat /proc/1/comm)" = mysqld'], timeout=5)
                    run(["docker", "exec", container, "mysqladmin", "ping", "-uroot", "--silent"], timeout=5)
                    break
                except Denied:
                    time.sleep(1)
            else:
                raise Denied("isolated_restore_database_not_ready")
            producer = subprocess.Popen(["gzip", "-cd", str(path)], stdout=subprocess.PIPE,
                                        stderr=subprocess.DEVNULL, close_fds=True)
            consumer = subprocess.Popen(["docker", "exec", "-i", container, "mysql", "-uroot", "--binary-mode"],
                                        stdin=producer.stdout, stdout=subprocess.DEVNULL,
                                        stderr=subprocess.DEVNULL, close_fds=True)
            producer.stdout.close()
            require(consumer.wait(timeout=180) == 0 and producer.wait(timeout=10) == 0, "isolated_database_restore_failed")
            names = sorted(baseline["table_rows"])
            require(all(re.fullmatch(r"[A-Za-z0-9_]+", name) for name in names), "unexpected_restore_table_identifier")
            statements = ";".join("SELECT '" + name + "',COUNT(*) FROM `" + name + "`" for name in names)
            options = ["docker", "exec", container, "mysql", "-uroot", "--batch", "--skip-column-names",
                       "--database", self.approval["database"]["name"], "-e"]
            rows = run([*options, statements]).decode().splitlines()
            actual = {name: int(count) for name, count in (row.split("\t") for row in rows)}
            require(actual == baseline["table_rows"], "restored_table_counts_differ")
            ledger = run([*options, "SELECT id,migration,batch FROM migrations ORDER BY id"]).decode().splitlines()
            actual_ledger = [{"id": int(row[0]), "migration": row[1], "batch": int(row[2])}
                             for row in (line.split("\t") for line in ledger)]
            normalized = [{"id": int(row["id"]), "migration": row["migration"], "batch": int(row["batch"])}
                          for row in baseline["ledger"]]
            require(actual_ledger == normalized, "restored_migration_ledger_differs")
            return {"backup_sha256": checksum, "image": image,
                    "table_rows_sha256": digest(canonical(baseline["table_rows"])),
                    "ledger_sha256": digest(canonical(baseline["ledger"])), "completed_at": int(time.time())}
        except (OSError, subprocess.TimeoutExpired):
            raise Denied("isolated_database_restore_failed") from None
        finally:
            for process in (consumer, producer):
                if process is not None and process.poll() is None:
                    process.kill()
                    process.wait(timeout=10)
            run(["docker", "rm", "--force", "--volumes", container])

    def backups(self):
        directory = DEPLOY / "backups"
        secure_directory(directory)
        result = {}
        baseline = self.probe(running=True)
        self.approved_database_source(baseline["identity"])
        table_names = list(baseline["table_rows"])
        for kind, script, pattern in (("database", self.backup_database_script, "bunyan-mysql-*.sql.gz"),
                                      ("storage", "backup-storage.sh", "bunyan-storage-*.tar.gz")):
            before = set(directory.glob(pattern))
            environment = os.environ.copy()
            environment["BUNYAN_BACKUP_IMAGE"] = self.approval["images"]["baseline_app"]
            run([SCRIPTS / script], env=environment, timeout=3600)
            created = set(directory.glob(pattern)) - before
            require(len(created) == 1, "backup_output_not_unique")
            path = created.pop()
            checksum = verify_backup(path, kind, table_names if kind == "database" else None)
            self.flush_backup(path)
            result[kind] = {"path": str(path), "sha256": checksum, "finished_at": int(time.time())}
            if kind == "database":
                record = decode(secure_read(Path(str(path) + ".receipt.json")))
                self.verify_database_backup_receipt(record, baseline["identity"])
                require(record["path"] == str(path) and record["sha256"] == checksum, "backup_receipt_archive_mismatch")
                result[kind] = record
                result[kind]["restore"] = self.restore_database_backup(path, checksum, baseline)
        return result

    def approved_database_source(self, application_identity):
        trusted, checksum = trusted_database_identity()
        expected = {"name": self.approval["database"]["name"],
                    "server_uuid": self.approval["database"]["server_uuid"],
                    "container_id": self.approval["database"]["container_id"],
                    "image": self.approval["database"]["restore_image"]}
        require(trusted["source"] == expected and checksum == self.approval["bindings"][SOURCE_BINDING],
                "database_identity_receipt_not_bound_to_release")
        verify_database_source(expected, application_identity)
        return expected, checksum

    def verify_database_backup_receipt(self, record, application_identity):
        require(type(record) is dict and set(record) == {"path", "sha256", "finished_at", "source", "source_identity_sha256"},
                "database_backup_receipt_required")
        expected, checksum = self.approved_database_source(application_identity)
        require(record["source"] == expected and record["source_identity_sha256"] == checksum,
                "database_backup_receipt_source_mismatch")

    def verify_backups(self, backups, baseline):
        require(set(backups) == {"database", "storage"}, "both_backups_required")
        database = {key: value for key, value in backups["database"].items() if key != "restore"}
        self.verify_database_backup_receipt(database, baseline["identity"])
        stored = decode(secure_read(Path(database["path"] + ".receipt.json")))
        require(stored == database, "database_backup_receipt_changed")
        for kind, record in backups.items():
            require(0 <= int(time.time()) - record["finished_at"] <= 3600, "fresh_backups_required")
            require(Path(record["path"]).parent == DEPLOY / "backups",
                    "backup_path_not_approved")
            require(verify_backup(record["path"], kind) == record["sha256"], "backup_hash_changed")
        restore = backups["database"]["restore"]
        require(restore["backup_sha256"] == backups["database"]["sha256"]
                and restore["image"] == self.approval["database"]["restore_image"]
                and restore["table_rows_sha256"] == digest(canonical(baseline["table_rows"]))
                and restore["ledger_sha256"] == digest(canonical(baseline["ledger"]))
                and backups["database"]["finished_at"] <= restore["completed_at"] <= int(time.time()),
                "verified_restore_evidence_required")

    def migrate(self):
        self.assert_no_migration_container()
        self.compose("run", "--rm", "--no-deps", "-T", "--pull", "never",
                     "--name", self.migration_container_name, *self.migration_environment,
                     "app", "php", "artisan", "migrate",
                     "--force", "--no-interaction", *("--path=" + path for path in self.migration_paths), timeout=120)

    def switch(self, direction):
        self.compose("up", "-d", "--no-build", "--no-deps", "--pull", "never", "--force-recreate",
                     "app", "worker", "web", direction=direction, timeout=240)

    def health(self, direction):
        self.containers(direction)
        run([SCRIPTS / "health-check.sh"], timeout=180)
        value = self.probe(running=True)
        require(value["runtime"]["consumer_present"] == (direction == "candidate"), "running_release_code_mismatch")
        return value

    def publish(self, direction, original):
        # Repairable after a crash between previous.env and current.env: the
        # durable journal retains the exact original record and intended pair.
        target = {"RELEASE": (self.baseline if direction == "baseline" else self.approval["candidate"])[:12],
                  "APP_IMAGE": self.approval["images"][direction + "_app"],
                  "WEB_IMAGE": self.approval["images"][direction + "_web"],
                  "DEPLOYED_AT": time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime())}
        encode = lambda value: "".join(key + "=" + value[key] + "\n" for key in
                                     ("RELEASE", "APP_IMAGE", "WEB_IMAGE", "DEPLOYED_AT")).encode()
        atomic_write(DEPLOY / "releases/previous.env", encode(original))
        atomic_write(DEPLOY / "releases/current.env", encode(target))

    def resume(self):
        run(["docker", "exec", "--user", "www-data", "--workdir", "/var/www/html",
             "bunyan-app-1", "php", "artisan", "up", "--no-interaction"])
        run(["systemctl", "start", TIMER])
        require(run(["systemctl", "is-active", TIMER]).strip() == b"active", "scheduler_resume_failed")
