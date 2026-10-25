"""Release target and backup-source security regressions; no production access."""

import copy
import os
from pathlib import Path
import sys
import tempfile
import time
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / "docker/deploy"))
from approval_validation import Denied, canonical, validate_approval
from deployment_runtime import (BINDINGS, SOURCE_BINDING, UbuntuRuntime, approve_database_identity, create_database_backup,
                                observe_database_source, run, trusted_database_identity,
                                validate_database_source, verify_database_source)
from test_protected_deployment import approval_fixture


def source_fixture():
    database = approval_fixture()["database"]
    return {"name": database["name"], "server_uuid": database["server_uuid"],
            "container_id": database["container_id"], "image": database["restore_image"]}


class FinalReleaseIdentityTest(unittest.TestCase):
    def test_actual_git_target_accepts_final_commit_and_rejects_stale_approval_before_image_checks(self):
        with tempfile.TemporaryDirectory(prefix="bunyan-release-fixture-") as folder:
            run(["git", "init", "--quiet", "--initial-branch=main", folder])
            def commit():
                run(["git", "-C", folder, "-c", "user.name=CI Fixture", "-c", "user.email=ci@example.test",
                     "commit", "--quiet", "--no-gpg-sign", "--allow-empty", "-m", "synthetic release"])
                return run(["git", "-C", folder, "rev-parse", "HEAD"]).decode().strip()
            first = commit()
            approval = approval_fixture(); approval["candidate"] = first
            runtime = UbuntuRuntime(approval, folder)
            with patch("deployment_runtime.APP", Path(folder)), patch.object(runtime, "image_manifest") as images:
                self.assertEqual(first, runtime.resolve_target(first))
                final = commit()
                self.assertNotEqual(first, final)
                self.assertEqual(final, runtime.resolve_target())
                with self.assertRaisesRegex(Denied, "candidate_checkout_changed"):
                    runtime.manifests()
                images.assert_not_called()
                approval["candidate"] = final
                self.assertEqual(final, runtime.resolve_target(approval["candidate"]))
                (Path(folder) / "untracked").write_text("synthetic")
                with self.assertRaisesRegex(Denied, "clean_main_checkout_required"):
                    runtime.resolve_target(final)

    def test_legacy_approval_and_placeholder_approver_cannot_be_installed(self):
        for change in ({"version": 1}, {"id": "email-outbox-legacy"}, {"approved_by": "REVIEW_REQUIRED"}):
            approval = approval_fixture(); approval.update(change)
            with self.subTest(change=change), self.assertRaises(Denied):
                validate_approval(approval, BINDINGS, now=1000)


class DatabaseSourceIdentityTest(unittest.TestCase):
    def test_independent_approval_requires_fresh_observation_exact_live_tuple_and_named_confirmation(self):
        source = source_fixture()
        observation = {"version": 1, "source": source, "observed_at": 900}
        confirmation = ":".join(source[key] for key in ("name", "server_uuid", "container_id", "image"))
        trusted = approve_database_identity(observation, source, confirmation, "independent-reviewer", now=1000)
        self.assertEqual(source, trusted["source"])
        self.assertEqual("independent-reviewer", trusted["approved_by"])
        self.assertNotIn("approved_by", observation)
        for changed, live, confirm, reviewer, now in (
                (observation, source, None, "reviewer", 1000),
                (observation, source, confirmation, "REVIEW_REQUIRED", 1000),
                (observation, source, confirmation, "reviewer", 5000),
                ({**observation, "observed_at": 1001}, source, confirmation, "reviewer", 1000),
                ({**observation, "source": {**source, "name": "other"}}, source, confirmation, "reviewer", 1000),
                (observation, {**source, "container_id": "a" * 64}, confirmation, "reviewer", 1000)):
            with self.assertRaises(Denied):
                approve_database_identity(changed, live, confirm, reviewer, now=now)

    def test_schema_uuid_container_and_image_mismatches_stop_before_a_dump_or_file_is_created(self):
        source = source_fixture()
        identity = {key: source[key] for key in ("name", "server_uuid")}
        for key, value in (("name", "other_schema"), ("server_uuid", "22222222-2222-2222-2222-222222222222"),
                           ("container_id", "a" * 64), ("image", "sha256:" + "b" * 64)):
            wrong = {**source, key: value}
            with self.subTest(key=key), \
                    patch("deployment_runtime.trusted_database_identity", return_value=({"source": source}, "b" * 64)), \
                    patch("deployment_runtime.running_database_identity", return_value=identity), \
                    patch("deployment_runtime.observe_database_source", return_value=wrong), \
                    patch("deployment_runtime.subprocess.Popen") as dump, \
                    patch("deployment_runtime.tempfile.mkstemp") as temporary:
                with self.assertRaisesRegex(Denied, "database_source_not_approved"):
                    create_database_backup(Path("/never-created"))
                dump.assert_not_called(); temporary.assert_not_called()

    def test_missing_trusted_identity_cannot_fall_back_to_environment(self):
        with patch.dict(os.environ, {"MYSQL_DATABASE": "fake", "BUNYAN_DATABASE_UUID": "fake"}), \
                patch("deployment_runtime.trusted_database_identity", side_effect=Denied("missing_receipt")), \
                patch("deployment_runtime.subprocess.Popen") as dump:
            with self.assertRaises(Denied): create_database_backup(Path("/never-created"))
            dump.assert_not_called()

    def test_observation_uses_explicit_schema_and_exact_inspected_container_not_host_overrides(self):
        source = source_fixture()
        item = {"Id": source["container_id"], "Image": source["image"],
                "Config": {"Labels": {"com.docker.compose.project": "bunyan", "com.docker.compose.service": "mysql"}},
                "State": {"Running": True, "Health": {"Status": "healthy"}}}
        row = (source["name"] + "\t" + source["server_uuid"] + "\t8.4.9\n").encode()
        with patch.dict(os.environ, {"MYSQL_DATABASE": "untrusted_schema", "MYSQL_SERVER_UUID": "untrusted_uuid"}), \
                patch("deployment_runtime.run", side_effect=[canonical([item]), row]) as commands:
            self.assertEqual(source, observe_database_source(source["name"]))
            query = commands.call_args.args[0]
            self.assertEqual(source["container_id"], query[2])
            self.assertEqual(source["name"], query[-1])
            self.assertIn('test "$MYSQL_DATABASE" = "$1"', query[5])
            self.assertIn("--protocol=SOCKET", query[5])
        with patch("deployment_runtime.run", side_effect=[canonical([item]), b"other_schema\tuuid\t8.4.9\n"]):
            with self.assertRaises(Denied): observe_database_source(source["name"])

    def test_unverifiable_instance_or_application_schema_mismatch_is_rejected(self):
        source = source_fixture()
        with patch("deployment_runtime.run", side_effect=Denied("authentication_failed")):
            with self.assertRaises(Denied): observe_database_source(source["name"])
        with patch("deployment_runtime.observe_database_source", return_value=source):
            for identity in ({"name": "other", "server_uuid": source["server_uuid"]},
                             {"name": source["name"], "server_uuid": "22222222-2222-2222-2222-222222222222"}):
                with self.assertRaises(Denied): verify_database_source(source, identity)

    def test_missing_or_mismatched_backup_source_receipts_and_changed_trust_binding_are_rejected(self):
        approval = approval_fixture(); source = source_fixture()
        runtime = UbuntuRuntime(approval, "/fixture")
        record = {"path": "/fixture.sql.gz", "sha256": "a" * 64, "finished_at": 1000,
                  "source": source, "source_identity_sha256": approval["bindings"][SOURCE_BINDING]}
        identity = {key: source[key] for key in ("name", "server_uuid")}
        with patch("deployment_runtime.trusted_database_identity", return_value=({"source": source}, "b" * 64)), \
                patch("deployment_runtime.observe_database_source", return_value=source):
            runtime.verify_database_backup_receipt(record, identity)
            for key in ("source", "source_identity_sha256"):
                broken = {field: value for field, value in record.items() if field != key}
                with self.assertRaises(Denied): runtime.verify_database_backup_receipt(broken, identity)
            for field, value in (("name", "other"), ("server_uuid", "22222222-2222-2222-2222-222222222222")):
                broken = copy.deepcopy(record); broken["source"][field] = value
                with self.assertRaises(Denied): runtime.verify_database_backup_receipt(broken, identity)
            broken = {**record, "source_identity_sha256": "c" * 64}
            with self.assertRaises(Denied): runtime.verify_database_backup_receipt(broken, identity)
            approval["bindings"][SOURCE_BINDING] = "c" * 64
            with self.assertRaises(Denied): runtime.verify_database_backup_receipt(record, identity)

    def test_incomplete_observation_cannot_substitute_instance_uuid_for_schema_name(self):
        with self.assertRaises(Denied): validate_database_source({"server_uuid": source_fixture()["server_uuid"]})


@unittest.skipUnless(sys.platform == "linux" and hasattr(os, "geteuid") and os.geteuid() == 0,
                     "requires actual disposable Linux root for private trust receipt checks")
class LinuxDatabaseIdentityTest(unittest.TestCase):
    def test_trusted_source_receipt_requires_private_root_owned_file_and_complete_approved_identity(self):
        with tempfile.TemporaryDirectory(prefix="bunyan-source-trust-") as folder:
            path = Path(folder) / "source.json"
            record = {"version": 1, "source": source_fixture(), "approved_by": "ci-independent-reviewer",
                      "approved_at": int(time.time())}
            path.write_bytes(canonical(record)); path.chmod(0o600)
            with patch("deployment_runtime.TRUSTED_DATABASE_FILE", path):
                self.assertEqual(record, trusted_database_identity()[0])
                path.chmod(0o644)
                with self.assertRaises(Denied): trusted_database_identity()
                path.chmod(0o600); os.chown(path, 65534, 65534)
                with self.assertRaises(Denied): trusted_database_identity()
