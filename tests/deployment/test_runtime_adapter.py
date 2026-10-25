"""Exercise real archive parsing, command construction and adapter validation."""

import gzip
import io
from pathlib import Path
import stat
import subprocess
import sys
import tarfile
import tempfile
from types import SimpleNamespace
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / "docker/deploy"))
from approval_validation import Denied, canonical, digest
from deployment_runtime import UbuntuRuntime, run, verify_backup
from test_protected_deployment import approval_fixture, probe_fixture


class RuntimeAdapterTest(unittest.TestCase):
    def test_isolated_restore_uses_only_new_container_and_requires_matching_rows(self):
        for correct_rows in (True, False):
            with self.subTest(correct_rows=correct_rows):
                runtime = UbuntuRuntime(approval_fixture(), "/root/fixture-config")
                baseline = probe_fixture()
                container = "f" * 64
                recorded = []
                runtime.on_restore_container = recorded.append
                commands = []

                def external(command, **options):
                    commands.append(command)
                    if command[:3] == ["docker", "image", "inspect"]:
                        return canonical([{"Id": runtime.approval["database"]["restore_image"]}])
                    if command[:2] == ["docker", "run"]:
                        return container.encode()
                    if command[-1].startswith("SELECT 'migrations'"):
                        return b"migrations\t1\nnotification_deliveries\t3\n" if correct_rows else b"migrations\t0\n"
                    if command[-1] == "SELECT id,migration,batch FROM migrations ORDER BY id":
                        return b"1\told\t1\n"
                    return b""

                process = SimpleNamespace(stdout=io.BytesIO(), wait=lambda timeout: 0, poll=lambda: 0)
                with patch("deployment_runtime.run", side_effect=external), \
                        patch("deployment_runtime.subprocess.Popen", return_value=process):
                    if correct_rows:
                        proof = runtime.restore_database_backup("/fixture.sql.gz", "a" * 64, baseline)
                        self.assertEqual("a" * 64, proof["backup_sha256"])
                    else:
                        with self.assertRaisesRegex(Denied, "restored_table_counts_differ"):
                            runtime.restore_database_backup("/fixture.sql.gz", "a" * 64, baseline)
                self.assertEqual([container], recorded)
                creation = next(command for command in commands if command[:2] == ["docker", "run"])
                self.assertEqual("none", creation[creation.index("--network") + 1])
                self.assertNotIn("--mount", creation)
                self.assertNotIn("--volume", creation)
                self.assertNotIn("--publish", creation)
                self.assertEqual(["docker", "rm", "--force", "--volumes", container], commands[-1])

    def test_external_command_errors_do_not_expose_stderr_or_provider_keys(self):
        result = subprocess.CompletedProcess(["fixture"], 1, b"", b"SECRET_PROVIDER_KEY complete-token-url")
        with patch("deployment_runtime.subprocess.run", return_value=result):
            with self.assertRaises(Denied) as caught:
                run(["fixture"])
        self.assertEqual("external_command_failed", str(caught.exception))

    def test_compose_pins_both_images_project_and_never_passes_a_shell_command(self):
        approval = approval_fixture()
        runtime = UbuntuRuntime(approval, "/root/fixture-config")
        with patch("deployment_runtime.run", return_value=b"") as called:
            runtime.switch("baseline")
        arguments, options = called.call_args
        command = [str(argument) for argument in arguments[0]]
        self.assertIn("--no-build", command)
        self.assertIn("--no-deps", command)
        self.assertEqual("never", command[command.index("--pull") + 1])
        self.assertEqual("bunyan", command[command.index("--project-name") + 1])
        self.assertEqual(approval["images"]["baseline_app"], options["env"]["BUNYAN_APP_IMAGE"])
        self.assertEqual(approval["images"]["baseline_web"], options["env"]["BUNYAN_WEB_IMAGE"])

    def test_migration_command_cannot_execute_unapproved_files_or_dependencies(self):
        runtime = UbuntuRuntime(approval_fixture(), "/root/fixture-config")
        with patch.object(runtime, "assert_no_migration_container"), patch.object(runtime, "compose") as compose:
            runtime.migrate()
        arguments = compose.call_args.args
        self.assertIn("--no-deps", arguments)
        self.assertIn("EMAIL_OUTBOX_ENABLED=false", arguments)
        self.assertEqual(1, sum(str(value).startswith("--path=") for value in arguments))
        self.assertNotIn("--graceful", arguments)
        self.assertEqual("bunyan-email-outbox-migration", arguments[arguments.index("--name") + 1])

    def test_fresh_backup_pair_matching_checksums_and_restore_proof_are_required(self):
        runtime = UbuntuRuntime(approval_fixture(), "/root/fixture-config")
        backups = {kind: {"path": "/opt/bunyan-deploy/backups/" + kind,
                          "sha256": "a" * 64, "finished_at": 1000}
                   for kind in ("database", "storage")}
        baseline = probe_fixture()
        backups["database"]["restore"] = {"backup_sha256": "a" * 64,
            "image": runtime.approval["database"]["restore_image"],
            "table_rows_sha256": digest(canonical(baseline["table_rows"])),
            "ledger_sha256": digest(canonical(baseline["ledger"])), "completed_at": 1001}
        with patch("deployment_runtime.time.time", return_value=1100), \
                patch.object(runtime, "verify_database_backup_receipt"), \
                patch("deployment_runtime.secure_read", side_effect=lambda path: canonical(
                    {key: value for key, value in backups["database"].items() if key != "restore"})), \
                patch("deployment_runtime.verify_backup", return_value="a" * 64):
            runtime.verify_backups(backups, baseline)
            with self.assertRaises(Denied): runtime.verify_backups({"database": backups["database"]}, baseline)
            backups["database"]["restore"]["image"] = "sha256:" + "0" * 64
            with self.assertRaises(Denied): runtime.verify_backups(backups, baseline)
        with patch("deployment_runtime.time.time", return_value=5001), \
                patch.object(runtime, "verify_database_backup_receipt"), \
                patch("deployment_runtime.secure_read", return_value=canonical(
                    {key: value for key, value in backups["database"].items() if key != "restore"})):
            with self.assertRaises(Denied): runtime.verify_backups(backups, baseline)
        with patch("deployment_runtime.time.time", return_value=1100), \
                patch.object(runtime, "verify_database_backup_receipt"), \
                patch("deployment_runtime.secure_read", return_value=canonical(
                    {key: value for key, value in backups["database"].items() if key != "restore"})), \
                patch("deployment_runtime.verify_backup", side_effect=["a" * 64, "b" * 64]):
            with self.assertRaises(Denied): runtime.verify_backups(backups, baseline)

    def test_real_gzip_contents_require_complete_dump_and_all_tables(self):
        with tempfile.TemporaryDirectory(prefix="bunyan-backup-parser-") as folder:
            path = Path(folder) / "fixture.sql.gz"
            def check(contents, expected):
                path.write_bytes(gzip.compress(contents))
                # Ownership checks have separate actual Linux tests. Only the
                # platform-independent archive parser is isolated here.
                info = SimpleNamespace(st_mode=stat.S_IFREG | 0o600, st_uid=0, st_nlink=1,
                                       st_size=path.stat().st_size)
                with patch("deployment_runtime.secure_directory"), patch.object(Path, "lstat", return_value=info):
                    return verify_backup(path, "database", expected)
            complete = b'CREATE TABLE `fixture` (id int);\n-- Dump completed on 2026-10-25\n'
            self.assertEqual(64, len(check(complete, ["fixture"])))
            with self.assertRaises(Denied): check(b'CREATE TABLE `fixture` (id int);\n', ["fixture"])
            with self.assertRaises(Denied): check(complete, ["fixture", "missing"])
            with self.assertRaises(Denied): check(b'-- Dump completed on 2026-10-25\n', ["fixture"])


if __name__ == "__main__":
    unittest.main()
