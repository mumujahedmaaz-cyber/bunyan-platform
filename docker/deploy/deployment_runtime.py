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

from approval_validation import (BASELINE, CANDIDATE, Denied, IMAGE, MIGRATION,
                                 MIGRATION_NAME, atomic_write, canonical, decode,
                                 digest, parse_release, require, secure_directory,
                                 secure_read, validate_manifests)

APP = Path("/opt/bunyan")
DEPLOY = Path("/opt/bunyan-deploy")
SCRIPTS = DEPLOY / "scripts"
STATE = DEPLOY / "state"
LOCK = Path("/run/lock/bunyan-deploy.lock")
APPROVAL_FILE = DEPLOY / "approvals/email-outbox-040ba280e6dd.json"
JOURNAL_FILE = STATE / "email-outbox-preparation.json"
TIMER = "bunyan-scheduler.timer"
SERVICE = "bunyan-scheduler.service"
PACKAGE = ("approval_validation.py", "deployment_runtime.py", "protected_migration.py", "probe.php")
SCRIPT_NAMES = ("activate-release.sh", "rollback.sh", "backup-db.sh", "backup-storage.sh",
                "preflight.sh", "health-check.sh", "deploy-update.sh", "daily-backup.sh", "build-release.sh",
                "email-migration-approval.sh", "prepare-email-migration.sh")
BINDINGS = tuple(str(path) for path in (
    APP / "compose.yaml", APP / ".env.production", APP / ".env.mysql",
    DEPLOY / "compose.release.yaml", *(SCRIPTS / name for name in (*SCRIPT_NAMES, *PACKAGE))))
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
    def __init__(self, approval, config_directory):
        self.approval = approval
        self.config_directory = Path(config_directory)
        self.direction = "candidate"

    def bind_files(self):
        for name in BINDINGS:
            path = Path(name)
            if name.startswith(str(APP) + "/"):
                # Checkout owners may be deploy users. Bytes are approval-bound,
                # then copied to a root-owned snapshot before Compose uses them.
                require(path.is_file() and not path.is_symlink(), "configuration_file_invalid")
                data = path.read_bytes()
            else:
                data = secure_read(path)
            require(digest(data) == self.approval["bindings"][name], "deployment_binding_changed")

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
        require(run(["git", "-C", APP, "branch", "--show-current"]).strip() == b"main"
                and not run(["git", "-C", APP, "status", "--porcelain"]).strip(), "clean_main_checkout_required")
        require(run(["git", "-C", APP, "rev-parse", "HEAD"]).decode().strip() == CANDIDATE, "candidate_checkout_changed")
        run(["git", "-C", APP, "merge-base", "--is-ancestor", BASELINE, CANDIDATE])
        old, new = self.git_manifest(BASELINE), self.git_manifest(CANDIDATE)
        validate_manifests(old, new, self.approval["manifest_sha256"])
        for direction, expected in (("baseline", old), ("candidate", new)):
            require(self.image_manifest(self.approval["images"][direction + "_app"]) == expected,
                    "image_source_manifest_mismatch")
            self.verify_image_source(self.approval["images"][direction + "_app"],
                                     BASELINE if direction == "baseline" else CANDIDATE)
            web = self.approval["images"][direction + "_web"]
            require(decode(run(["docker", "image", "inspect", web]))[0]["Id"] == web, "web_image_missing")
        return old

    def current(self):
        record = parse_release(secure_read(DEPLOY / "releases/current.env"))
        full = run(["git", "-C", APP, "rev-parse", "--verify", record["RELEASE"] + "^{commit}"]).decode().strip()
        require(full in {BASELINE, CANDIDATE}, "active_release_not_approved")
        direction = "baseline" if full == BASELINE else "candidate"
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
        payload = secure_read(SCRIPTS / "probe.php")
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
        existing = run(["docker", "ps", "-a", "--filter", "name=^/bunyan-email-outbox-migration$", "--format", "{{.Names}}"])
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
            processes = run(["docker", "top", "bunyan-app-1", "-eo", "args"]).decode()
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
        existing = run(["docker", "ps", "-a", "--filter", "name=^/bunyan-email-backup-restore$", "--format", "{{.Names}}"])
        require(not existing.strip(), "restore_container_requires_manual_review")
        container = run(["docker", "run", "--rm", "--detach", "--pull", "never", "--network", "none",
                         "--name", "bunyan-email-backup-restore", "--label", "bunyan.backup-restore=" + checksum,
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
        table_names = list(baseline["table_rows"])
        for kind, script, pattern in (("database", "backup-db.sh", "bunyan-mysql-*.sql.gz"),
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
                result[kind]["restore"] = self.restore_database_backup(path, checksum, baseline)
        return result

    def verify_backups(self, backups, baseline):
        require(set(backups) == {"database", "storage"}, "both_backups_required")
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
                     "--name", "bunyan-email-outbox-migration",
                     "-e", "EMAIL_OUTBOX_ENABLED=false", "app", "php", "artisan", "migrate",
                     "--force", "--no-interaction", "--path=" + MIGRATION, timeout=120)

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
        target = {"RELEASE": (BASELINE if direction == "baseline" else CANDIDATE)[:12],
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
