"""Saddad approval and controller recovery contracts; no production dependencies."""

import copy
import hashlib
from pathlib import Path
import subprocess
import sys
import unittest
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "docker/deploy"))
sys.path.insert(0, str(Path(__file__).resolve().parent))
from approval_validation import Denied, canonical, digest
from deployment_runtime import running_database_identity
from protected_migration import ProtectedDeployment
from saddad_approval import (APPROVAL_ID, ATTESTATIONS, EMPTY_STATE_SHA256, MIGRATIONS,
                             state, validate_approval, validate_manifests, validate_schema_delta)
from saddad_migration import SaddadProfile
from saddad_runtime import SADDAD_BINDINGS, SaddadRuntime
from test_protected_deployment import Crash, FakeUbuntu, MemoryJournal

BASELINE = "a" * 40
CANDIDATE = "f" * 40


def approval_fixture():
    old = {"database/migrations/old.php": {"sha256": "a" * 64, "mode": 0o644}}
    new = {**old, **{path: {"sha256": sha, "mode": 0o644} for path, sha in MIGRATIONS.items()}}
    return {"version": 3, "id": APPROVAL_ID, "baseline": BASELINE, "candidate": CANDIDATE,
            "migrations": dict(MIGRATIONS),
            "images": {name: "sha256:" + str(index) * 64 for index, name in enumerate(
                ("baseline_app", "baseline_web", "candidate_app", "candidate_web"), 1)},
            "manifest_sha256": {"baseline": digest(canonical(old)), "candidate": digest(canonical(new))},
            "database": {"name": "bunyan_fixture", "server_uuid": "11111111-1111-1111-1111-111111111111",
                         "restore_image": "sha256:" + "5" * 64, "container_id": "6" * 64},
            "bindings": {name: "b" * 64 for name in SADDAD_BINDINGS},
            "scheduler_sha256": {"timer": "c" * 64, "service": "d" * 64},
            "approved_by": "operator-one", "approved_at": 900, "expires_at": 2000,
            "backup_policy": {"mode": "verified_database_and_storage", "approved_by": "operator-one"},
            "attestations": {name: True for name in ATTESTATIONS}}


def probe_fixture(applied=False):
    metadata = {name: [] for name in ("tables", "columns", "indexes", "constraints", "keys",
                                     "references", "checks", "triggers")}
    metadata["tables"].append({"TABLE_NAME": "migrations"})
    result = {"identity": {"name": "bunyan_fixture", "server_uuid": "11111111-1111-1111-1111-111111111111",
                           "version": "8.4.13"},
              "metadata": metadata, "new_columns": [],
              "ledger": [{"id": 1, "migration": "old", "batch": 1}],
              "notification_rows": 3, "table_rows": {"migrations": 1, "notification_deliveries": 3},
              "saddad_state": {"gate": None, "providers": None},
              "runtime": {"saddad_present": False, "key_digest": "k" * 64,
                          "previous_key_digests": [], "maintenance": False}}
    if applied:
        for table, fields, primary in (
            ("saddad_ai_gate", (("id", "tinyint unsigned"), ("window", "bigint unsigned"),
                                ("admitted", "tinyint unsigned")), "id"),
            ("saddad_ai_providers", (("name", "varchar(20)"), ("state", "json")), "name")):
            metadata["tables"].append({"TABLE_NAME": table})
            metadata["columns"].extend({"TABLE_NAME": table, "COLUMN_NAME": name,
                                        "COLUMN_TYPE": kind, "IS_NULLABLE": "NO"} for name, kind in fields)
            metadata["indexes"].append({"TABLE_NAME": table, "INDEX_NAME": "PRIMARY",
                                        "COLUMN_NAME": primary, "NON_UNIQUE": 0})
            result["table_rows"][table] = 1 if table == "saddad_ai_gate" else 4
        result["table_rows"]["migrations"] = 3
        result["ledger"].extend({"id": index, "migration": Path(path).stem, "batch": 2}
                                for index, path in enumerate(MIGRATIONS, 2))
        result["saddad_state"] = {"gate": [{"id": 1, "window": 0, "admitted": 0}],
                                  "providers": [{"name": name, "state_sha256": EMPTY_STATE_SHA256}
                                                for name in sorted(("gemini", "groq", "openrouter", "ollama"))]}
    return result


class FakeSaddadUbuntu(FakeUbuntu):
    bindings = SADDAD_BINDINGS

    def current(self):
        release = self.approval["baseline"] if self.recorded == "baseline" else self.approval["candidate"]
        return {"release": release, "record": {"RELEASE": release[:12],
                "APP_IMAGE": self.approval["images"][self.recorded + "_app"],
                "WEB_IMAGE": self.approval["images"][self.recorded + "_web"],
                "DEPLOYED_AT": "2026-10-26T00:00:00Z"}}

    def probe(self, direction=None, running=False):
        result = probe_fixture(self.applied)
        result["runtime"]["saddad_present"] = (self.running if running else direction) == "candidate"
        result["runtime"]["ai_enabled"] = False
        result["runtime"]["maintenance"] = self.maintenance
        result["notification_rows"] += self.additional_rows
        return result


class SaddadApprovalTest(unittest.TestCase):
    def test_reviewed_git_migration_bytes_match_both_pinned_hashes(self):
        for path, expected in MIGRATIONS.items():
            data = subprocess.check_output(["git", "show", "HEAD:" + path], cwd=ROOT)
            self.assertEqual(expected, hashlib.sha256(data).hexdigest(), path)

    def test_exact_hashes_and_manifest_only_allow_two_additions(self):
        approval = approval_fixture()
        validate_approval(approval, SADDAD_BINDINGS, now=1000)
        old = {"database/migrations/old.php": {"sha256": "a" * 64, "mode": 0o644}}
        new = {**old, **{path: {"sha256": sha, "mode": 0o644} for path, sha in MIGRATIONS.items()}}
        validate_manifests(old, new, approval["manifest_sha256"])
        for path in MIGRATIONS:
            wrong = copy.deepcopy(new); wrong[path]["sha256"] = "0" * 64
            with self.assertRaises(Denied): validate_manifests(old, wrong, approval["manifest_sha256"])
        wrong = copy.deepcopy(new); wrong["database/migrations/unrelated.php"] = {"sha256": "0" * 64, "mode": 0o644}
        with self.assertRaises(Denied): validate_manifests(old, wrong, approval["manifest_sha256"])

    def test_missing_operator_approval_and_stale_or_changed_identity_reject(self):
        for mutation in (
            lambda a: a.update(approved_by="REVIEW_REQUIRED"),
            lambda a: a["attestations"].update(capacity_verified=False),
            lambda a: a["migrations"].update({next(iter(MIGRATIONS)): "0" * 64}),
            lambda a: a["database"].update(server_uuid="0" * 36),
            lambda a: a["images"].update(candidate_app="app:latest"),
            lambda a: a["bindings"].pop(next(iter(SADDAD_BINDINGS))),
            lambda a: a.update(baseline=a["candidate"]),
            lambda a: a["backup_policy"].update(mode="skip"),
        ):
            value = approval_fixture(); mutation(value)
            with self.assertRaises(Denied): validate_approval(value, SADDAD_BINDINGS, now=1000)
        with self.assertRaises(Denied): validate_approval(approval_fixture(), SADDAD_BINDINGS, now=3000)
        validate_approval(approval_fixture(), SADDAD_BINDINGS, now=3000, forward=False)

    def test_schema_requires_both_tables_exact_seed_and_unchanged_existing_data(self):
        before, after = probe_fixture(), probe_fixture(True)
        validate_schema_delta(before, after)
        for mutation in (
            lambda value: value["metadata"]["columns"].pop(),
            lambda value: value["ledger"].pop(),
            lambda value: value["saddad_state"]["providers"].pop(),
            lambda value: value["table_rows"].update(notification_deliveries=4),
            lambda value: value["metadata"]["indexes"][0].update(NON_UNIQUE=1),
        ):
            changed = copy.deepcopy(after); mutation(changed)
            with self.assertRaises(Denied): validate_schema_delta(before, changed)
        partial = copy.deepcopy(after)
        partial["metadata"]["tables"].pop()
        with self.assertRaises(Denied): state(partial)


class SaddadControllerTest(unittest.TestCase):
    def setUp(self):
        self.approval = approval_fixture()
        self.journal = MemoryJournal()
        self.runtime = FakeSaddadUbuntu(self.approval)
        self.controller = ProtectedDeployment(self.approval, self.journal, self.runtime,
                                              clock=lambda: 1000, profile=SaddadProfile(BASELINE))

    def test_deploy_performs_backups_before_two_migrations_and_activate_once(self):
        self.controller.deploy(); self.controller.deploy()
        self.assertEqual("activated", self.journal.phase)
        self.assertEqual(1, self.runtime.calls.count("migrate"))
        self.assertEqual(1, self.runtime.calls.count("switch_candidate"))
        self.assertLess(self.runtime.calls.index("backups"), self.runtime.calls.index("migrate"))

    def test_bad_approval_and_wrong_image_stop_before_quiescence(self):
        self.approval["attestations"]["ai_disabled_confirmed"] = False
        with self.assertRaises(Denied): self.controller.deploy()
        self.assertEqual([], self.runtime.calls)
        self.approval["attestations"]["ai_disabled_confirmed"] = True
        self.runtime.images_valid = False
        with self.assertRaises(Denied): self.controller.deploy()
        self.assertEqual([], self.runtime.calls)

    def test_crash_after_migration_intent_never_retries_ddl(self):
        self.journal.interrupt_phase = "migration_started"
        with self.assertRaises(Crash): self.controller.deploy()
        self.assertEqual("migration_started", self.journal.phase)
        with self.assertRaises(Denied): self.controller.prepare()
        self.assertEqual(0, self.runtime.calls.count("migrate"))

    def test_partial_first_migration_requires_manual_reconciliation(self):
        original_probe = self.runtime.probe
        self.runtime.after_migrate = lambda: None

        def partial_probe(*args, **kwargs):
            result = original_probe(*args, **kwargs)
            if self.runtime.applied:
                result["ledger"].pop()
            return result

        self.runtime.probe = partial_probe
        with self.assertRaises(Denied):
            self.controller.deploy()
        self.assertEqual("migration_started", self.journal.phase)
        with self.assertRaises(Denied):
            self.controller.prepare()
        self.assertEqual(1, self.runtime.calls.count("migrate"))

    def test_failed_activation_preserves_schema_on_rollback(self):
        self.runtime.fail_candidate_health = True
        with self.assertRaisesRegex(Denied, "activation_failed_code_rolled_back_schema_retained"):
            self.controller.deploy()
        self.assertTrue(self.runtime.applied)
        self.assertEqual("rolled_back", self.journal.phase)
        self.assertEqual("baseline", self.runtime.running)
        self.assertEqual(1, self.runtime.calls.count("migrate"))

    def test_operator_rollback_keeps_tables_and_ledger(self):
        self.controller.deploy()
        self.controller.rollback()
        self.assertTrue(self.runtime.applied)
        self.assertEqual("rolled_back", self.journal.phase)
        self.assertEqual("baseline", self.runtime.running)
        self.assertEqual(1, self.runtime.calls.count("migrate"))

    def test_runtime_migrate_passes_only_two_reviewed_paths_and_disabled_flag(self):
        runtime = SaddadRuntime(self.approval, ROOT)
        with patch.object(runtime, "assert_no_migration_container"):
            with patch.object(runtime, "compose") as compose:
                runtime.migrate()
        arguments = compose.call_args.args
        self.assertEqual(["--path=" + path for path in MIGRATIONS],
                         [value for value in arguments if value.startswith("--path=")])
        self.assertIn("SADDAD_AI_ENABLED=false", arguments)

    def test_baseline_without_ai_code_accepts_explicit_false_flag(self):
        value = probe_fixture()
        value["runtime"].update(environment="production", debug=False,
                                ai_enabled=None, ai_environment_flag="false", has_key=True)
        runtime = SaddadRuntime(self.approval, ROOT)
        with patch("saddad_runtime.secure_read", return_value=b"probe"), \
                patch.object(runtime, "compose", return_value=canonical(value)):
            self.assertEqual(value, runtime.probe(direction="baseline"))
        with patch("deployment_runtime.secure_read", return_value=b"probe"), \
                patch("deployment_runtime.run", return_value=canonical(value)):
            self.assertEqual(value["identity"], running_database_identity("saddad"))
