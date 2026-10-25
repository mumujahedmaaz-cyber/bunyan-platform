"""Opt-in GitHub-hosted Linux integration test with REAL isolated MySQL 8.4.

Uses real Laravel migrations, encrypted casts, Bash backup, archive verification,
Docker restore and durable journal. App image switching/systemd remain fixtures;
this is not a full production-topology rehearsal. Never imported by discovery.
"""

import copy
import io
import os
from pathlib import Path
import re
import sys
import tarfile
import tempfile
import time
import unittest
from unittest.mock import patch
import uuid

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "docker/deploy"))
from approval_validation import (BASELINE, MIGRATION, MIGRATION_SHA256, Journal,
                                 canonical, decode, digest, validate_schema_delta)
from deployment_runtime import (SOURCE_BINDING, UbuntuRuntime, create_database_backup,
                                observe_database_source, run, verify_backup)
from protected_migration import ProtectedDeployment
from test_protected_deployment import FakeUbuntu, approval_fixture


class InterruptedMigration(BaseException):
    pass


class MySQLRehearsalTest(unittest.TestCase):
    def test_real_backup_restore_migration_crash_recovery_and_evidence_preserving_rollback(self):
        self.assertEqual("linux", sys.platform)
        self.assertEqual(0, os.geteuid())
        self.assertEqual("true", os.environ.get("GITHUB_ACTIONS"))
        self.assertEqual("github-hosted", os.environ.get("RUNNER_ENVIRONMENT"))
        self.assertIn(os.environ.get("DOCKER_HOST", ""), ("", "unix:///var/run/docker.sock"))
        self.assertFalse((ROOT / "bootstrap/cache/config.php").exists())
        self.assertFalse((ROOT / ".env").exists(), "CI rehearsal must not load an application environment file")
        self.assertFalse((ROOT / ".env.production").exists())
        self.assertFalse((ROOT / ".env.mysql").exists())
        for credential in ("SSH_AUTH_SOCK", "AWS_ACCESS_KEY_ID", "AWS_SECRET_ACCESS_KEY", "RESEND_API_KEY"):
            self.assertFalse(os.environ.get(credential), "No deployment/provider credentials allowed")

        with tempfile.TemporaryDirectory(prefix="bunyan-ci-mysql-") as folder:
            root = Path(folder)
            root.chmod(0o700)
            socket_dir = root / "socket"; socket_dir.mkdir(mode=0o1777); socket_dir.chmod(0o1777)
            backups = root / "backups"; backups.mkdir(mode=0o700)
            baseline = root / "baseline"; baseline.mkdir(mode=0o700)
            self.assertEqual(MIGRATION_SHA256, digest((ROOT / MIGRATION).read_bytes()))
            manifest = {}
            names = run(["git", "-c", "safe.directory=" + str(ROOT), "-C", ROOT, "ls-tree", "-r", "--name-only", BASELINE,
                         "--", "database/migrations"]).decode().splitlines()
            self.assertEqual(40, len(names))
            for name in names:
                contents = run(["git", "-c", "safe.directory=" + str(ROOT), "-C", ROOT, "show", BASELINE + ":" + name])
                (baseline / Path(name).name).write_bytes(contents)
                manifest[name] = {"sha256": digest(contents), "mode": 0o644}

            # Pull public MySQL only. All database containers are subsequently
            # pinned by content ID and have neither networking nor exposed ports.
            run(["docker", "pull", "mysql:8.4"], timeout=240)
            image = decode(run(["docker", "image", "inspect", "mysql:8.4"]))[0]["Id"]
            # Use this image's ACTUAL client/config socket default. Environment
            # MYSQL_UNIX_PORT cannot override a socket set by an option file.
            client_help = run(["docker", "run", "--rm", "--network", "none", "--pull", "never",
                               "--entrypoint", "mysql", image, "--help"]).decode()
            sockets = re.findall(r"^socket\s+(/[A-Za-z0-9_./-]+)\s*$", client_help, re.MULTILINE)
            self.assertEqual(1, len(sockets), "MySQL image must expose one client socket default")
            socket = Path(sockets[0])
            self.assertNotIn("..", socket.parts)
            source_name = "bunyan-ci-mysql-" + uuid.uuid4().hex
            source = run(["docker", "run", "--detach", "--pull", "never", "--network", "none",
                          "--name", source_name, "--label", "bunyan.ci-fixture=true",
                          "--label", "com.docker.compose.project=bunyan", "--label", "com.docker.compose.service=mysql",
                          "--env", "MYSQL_ALLOW_EMPTY_PASSWORD=yes",
                          "--env", "MYSQL_DATABASE=bunyan_audit_disposable_testing",
                          "--env", "MYSQL_USER=bunyan_ci", "--env", "MYSQL_PASSWORD=ci_only_password",
                          "--health-cmd", f"mysqladmin --socket={socket} ping -uroot --silent",
                          "--health-interval", "1s", "--health-timeout", "5s", "--health-retries", "120",
                          "--mount", f"type=bind,src={socket_dir},dst={socket.parent}",
                          image, "--skip-networking", "--socket=" + str(socket)]).decode().strip()
            self.addCleanup(lambda: run(["docker", "rm", "--force", "--volumes", source]))
            for attempt in range(120):
                state = decode(run(["docker", "inspect", source]))[0]
                self.assertEqual("none", state["HostConfig"]["NetworkMode"])
                self.assertFalse(state["HostConfig"]["PortBindings"])
                try:
                    run(["docker", "exec", source, "sh", "-c", 'test "$(cat /proc/1/comm)" = mysqld'], timeout=5)
                    run(["docker", "exec", source, "mysqladmin", "--socket=" + str(socket), "ping", "-uroot", "--silent"], timeout=5)
                    if state["State"].get("Health", {}).get("Status") != "healthy":
                        time.sleep(1)
                        continue
                    break
                except Exception:
                    if not state["State"]["Running"]:
                        self.fail("Isolated MySQL initialization failed")
                    time.sleep(1)
            else:
                self.fail("Isolated MySQL readiness timed out")

            environment = {"PATH": os.environ["PATH"], "HOME": str(root), "GITHUB_ACTIONS": "true",
                           "RUNNER_ENVIRONMENT": "github-hosted", "APP_ENV": "testing", "APP_DEBUG": "false",
                           "APP_KEY": "base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=",
                           "EMAIL_OUTBOX_ENABLED": "false", "RESEND_API_KEY": "", "MAIL_MAILER": "array",
                           "QUEUE_CONNECTION": "sync", "CACHE_STORE": "array", "SESSION_DRIVER": "array",
                           "DB_CONNECTION": "mysql", "DB_HOST": "localhost", "DB_PORT": "3306",
                           "DB_SOCKET": str(socket_dir / socket.name),
                           "DB_DATABASE": "bunyan_audit_disposable_testing", "DB_USERNAME": "root", "DB_PASSWORD": ""}

            def php(*arguments):
                return run(["php", ROOT / "tests/deployment/mysql_rehearsal.php", *arguments],
                           env=environment, cwd=ROOT, timeout=180)

            php("baseline", str(baseline))
            approval = approval_fixture()
            identity = decode(run(["php", ROOT / "docker/deploy/probe.php"], env=environment, cwd=ROOT))["identity"]
            approval["database"].update(name=identity["name"], server_uuid=identity["server_uuid"])
            approval["database"]["container_id"] = source
            approval["database"]["restore_image"] = image
            approval["manifest_sha256"] = {
                "baseline": digest(canonical(manifest)),
                "candidate": digest(canonical({**manifest, MIGRATION: {"sha256": MIGRATION_SHA256, "mode": 0o644}})),
            }
            owner = self
            trusted_path = root / "source-identity.json"
            with patch("deployment_runtime.MYSQL_CONTAINER", source_name):
                observed = observe_database_source(identity["name"])
            trusted = {"version": 1, "source": observed, "approved_by": "ci-independent-reviewer",
                       "approved_at": int(time.time())}
            trusted_path.write_bytes(canonical(trusted)); trusted_path.chmod(0o600)
            approval["bindings"][SOURCE_BINDING] = digest(trusted_path.read_bytes())

            class FixtureRuntime(FakeUbuntu):
                # Only host topology is doubled. DB/backup/restore/journal and
                # the controller decisions below are the real implementations.
                def manifests(self):
                    return manifest

                def probe(self, direction=None, running=False):
                    result = decode(run(["php", ROOT / "docker/deploy/probe.php"], env=environment, cwd=ROOT))
                    result["runtime"]["maintenance"] = self.maintenance
                    return result

                def backups(self):
                    database_record = create_database_backup(backups)
                    sql = list(backups.glob("*.sql.gz")); owner.assertEqual(1, len(sql))
                    before = self.probe(running=True)
                    adapter = UbuntuRuntime(approval, root)
                    adapter.on_restore_container = self.on_restore_container
                    checksum = verify_backup(sql[0], "database", list(before["table_rows"]))
                    adapter.flush_backup(sql[0])
                    owner.assertEqual(observed, database_record["source"])
                    record = {"database": database_record}
                    record["database"]["restore"] = adapter.restore_database_backup(sql[0], checksum, before)
                    archive = backups / "synthetic-storage.tar.gz"
                    with tarfile.open(archive, "w:gz") as output:
                        data = b"synthetic CI storage only\n"; entry = tarfile.TarInfo("fixture.txt"); entry.size = len(data)
                        output.addfile(entry, io.BytesIO(data))
                    archive.chmod(0o600)
                    record["storage"] = {"path": str(archive), "sha256": verify_backup(archive, "storage"),
                                         "finished_at": int(time.time())}
                    return record

                def verify_backups(self, records, before):
                    UbuntuRuntime(approval, root).verify_backups(records, before)

                def migrate(self):
                    self.calls.append("migrate")
                    php("migration")
                    if self.after_migrate:
                        self.after_migrate()

            runtime = FixtureRuntime(approval)
            journal_path = root / "journal.json"
            journal = Journal(journal_path, approval)
            controller = ProtectedDeployment(approval, journal, runtime, clock=lambda: 1000)
            initial = runtime.probe(running=True)
            with patch("deployment_runtime.DEPLOY", root), \
                    patch("deployment_runtime.MYSQL_CONTAINER", source_name), \
                    patch("deployment_runtime.TRUSTED_DATABASE_FILE", trusted_path), \
                    patch("deployment_runtime.running_database_identity", return_value=identity):
                # Real source queries must reject a wrong schema and instance
                # BEFORE creating any archive, even with plausible table counts.
                for key, value in (("name", "wrong_schema"),
                                   ("server_uuid", "22222222-2222-2222-2222-222222222222")):
                    wrong = {**trusted, "source": {**observed, key: value}}
                    trusted_path.write_bytes(canonical(wrong))
                    with self.assertRaises(Exception): create_database_backup(backups)
                    self.assertFalse(list(backups.iterdir()))
                trusted_path.write_bytes(canonical(trusted))
                runtime.after_migrate = lambda: (_ for _ in ()).throw(InterruptedMigration())
                with self.assertRaises(InterruptedMigration):
                    controller.prepare()
                self.assertEqual("migration_started", Journal(journal_path, approval).phase)
                validate_schema_delta(initial, runtime.probe(running=True))
                runtime.after_migrate = None
                controller = ProtectedDeployment(approval, Journal(journal_path, approval), runtime, clock=lambda: 1000)
                controller.prepare(); controller.prepare(); controller.activate()
                self.assertEqual(1, runtime.calls.count("migrate"))
                stored_backups = copy.deepcopy(controller.journal.value["backups"])
                stored_backups["database"]["source"]["server_uuid"] = "22222222-2222-2222-2222-222222222222"
                with self.assertRaises(Exception):
                    UbuntuRuntime(approval, root).verify_backups(stored_backups, initial)
                php("evidence")
                checksum = php("evidence-checksum")
                before_rollback = runtime.probe(running=True)
                self.assertEqual(1, before_rollback["evidence_rows"])
                controller.clock = lambda: 3000  # Forward approval has expired.
                controller.rollback(); controller.rollback()
                after_rollback = runtime.probe(running=True)
                self.assertEqual("rolled_back", Journal(journal_path, approval).phase)
                self.assertEqual(before_rollback["new_columns"], after_rollback["new_columns"])
                self.assertEqual(before_rollback["ledger"], after_rollback["ledger"])
                self.assertEqual(before_rollback["table_rows"], after_rollback["table_rows"])
                self.assertEqual(checksum, php("evidence-checksum"))
                self.assertEqual(1, after_rollback["evidence_rows"])
                # Corruption must be detected, never accepted as restore evidence.
                original = next(backups.glob("*.sql.gz"))
                corrupt = backups / "corrupt.sql.gz"; corrupt.write_bytes(original.read_bytes()[:-8]); corrupt.chmod(0o600)
                with self.assertRaises(Exception):
                    verify_backup(corrupt, "database")


if __name__ == "__main__":
    result = unittest.TextTestRunner(verbosity=2).run(unittest.defaultTestLoader.loadTestsFromTestCase(MySQLRehearsalTest))
    message = f"MySQL 8.4 Docker rehearsal: {result.testsRun} executed; failures={len(result.failures)}; errors={len(result.errors)}; skipped={len(result.skipped)}"
    print(message)
    if os.environ.get("GITHUB_STEP_SUMMARY"):
        with open(os.environ["GITHUB_STEP_SUMMARY"], "a") as summary:
            summary.write(message + "\n\n")
    sys.exit(0 if result.wasSuccessful() and result.testsRun == 1 and not result.skipped else 1)
