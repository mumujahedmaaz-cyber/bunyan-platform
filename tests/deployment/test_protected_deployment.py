"""Controller component tests: real controller, external Ubuntu adapter doubled.

These are not Linux/Docker integration tests; test_linux_integration.py is separate.
"""

import copy
import importlib.util
import io
from pathlib import Path
import sys
import tarfile
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / "docker/deploy"))
from approval_validation import (APPROVAL_ID, ATTESTATIONS, BASELINE, MIGRATION, MIGRATION_NAME,
                                 MIGRATION_SHA256, Denied, canonical, decode, digest,
                                 parse_release, schema_state, validate_approval,
                                 validate_manifests, validate_schema_delta)
from deployment_runtime import BINDINGS, UbuntuRuntime, archive_manifest
from protected_migration import ProtectedDeployment

CANDIDATE = "f" * 40  # Synthetic fixture; production resolves the final Git target.


def approval_fixture():
    old = {"database/migrations/old.php": {"sha256": "a" * 64, "mode": 0o644}}
    new = {**old, MIGRATION: {"sha256": MIGRATION_SHA256, "mode": 0o644}}
    return {"version": 2, "id": APPROVAL_ID, "baseline": BASELINE,
            "candidate": CANDIDATE, "migration_sha256": MIGRATION_SHA256,
            "images": {name: "sha256:" + str(index) * 64 for index, name in enumerate(
                ("baseline_app", "baseline_web", "candidate_app", "candidate_web"), 1)},
            "manifest_sha256": {"baseline": digest(canonical(old)), "candidate": digest(canonical(new))},
            "database": {"name": "bunyan_test_fixture", "server_uuid": "11111111-1111-1111-1111-111111111111",
                         "restore_image": "sha256:" + "5" * 64, "container_id": "6" * 64},
            "bindings": {name: "b" * 64 for name in BINDINGS}, "scheduler_sha256": {"timer": "c" * 64, "service": "d" * 64},
            "approved_by": "fixture-reviewer", "approved_at": 900, "expires_at": 2000,
            "backup_policy": {"mode": "local_only_one_time", "exception_id": APPROVAL_ID + "-local-only",
                              "reason": "early_preproduction_no_important_user_data", "approved_by": "fixture-reviewer",
                              "approved_at": 900, "expires_at": 2000},
            "attestations": {name: True for name in ATTESTATIONS}}


def probe_fixture(applied=False):
    value = {"identity": {"name": "bunyan_test_fixture", "server_uuid": "11111111-1111-1111-1111-111111111111", "version": "8.4.13"},
             "metadata": {"columns": ["existing"], "indexes": ["existing"], "constraints": ["existing"]},
             "new_columns": [], "ledger": [{"id": 1, "migration": "old", "batch": 1}],
             "notification_rows": 3, "evidence_rows": None,
             "table_rows": {"notification_deliveries": 3, "migrations": 1},
             "runtime": {"consumer_present": False, "key_digest": "k" * 64, "previous_key_digests": [], "maintenance": False}}
    if applied:
        value["new_columns"] = [{"COLUMN_NAME": name, "COLUMN_TYPE": kind, "IS_NULLABLE": "YES",
                                 "COLUMN_DEFAULT": None, "EXTRA": ""} for name, kind in
                                (("provider_request_json", "longtext"), ("provider_first_attempt_at", "timestamp"))]
        value["ledger"].append({"id": 2, "migration": MIGRATION_NAME, "batch": 2})
        value["evidence_rows"] = 0
        value["table_rows"]["migrations"] = 2
    return value


class Crash(BaseException):
    pass


class MemoryJournal:
    """Persistence is tested against actual fsync/rename in the Linux suite."""
    def __init__(self):
        self.value = None
        self.interrupt_phase = None

    @property
    def phase(self):
        return self.value["phase"] if self.value else "new"

    def record(self, phase, **evidence):
        self.value = {**(self.value or {}), **copy.deepcopy(evidence), "phase": phase}
        if self.interrupt_phase == phase:
            self.interrupt_phase = None
            raise Crash()


class FakeUbuntu:
    def __init__(self, approval):
        self.approval, self.calls = approval, []
        self.recorded = self.running = "baseline"
        self.applied = False
        self.maintenance = False
        self.timer_active = True
        self.backups_valid = self.images_valid = self.bindings_valid = True
        self.fail_candidate_health = False
        self.crash_publish = False
        self.fail_migration = False
        self.after_migrate = None
        self.evidence_rows = 0
        self.additional_rows = 0

    def bind_files(self):
        require_fixture(self.bindings_valid, "deployment_binding_changed")

    def snapshot_configuration(self): pass
    def configuration(self): pass

    def manifests(self):
        require_fixture(self.images_valid, "image_application_source_mismatch")
        return {"database/migrations/old.php": {"sha256": "a" * 64, "mode": 0o644}}

    def scheduler(self): return self.timer_active

    def current(self):
        release = BASELINE if self.recorded == "baseline" else self.approval["candidate"]
        return {"release": release, "record": {"RELEASE": release[:12],
                "APP_IMAGE": self.approval["images"][self.recorded + "_app"],
                "WEB_IMAGE": self.approval["images"][self.recorded + "_web"], "DEPLOYED_AT": "2026-10-25T00:00:00Z"}}

    def probe(self, direction=None, running=False):
        result = probe_fixture(self.applied)
        result["runtime"]["consumer_present"] = (self.running if running else direction) == "candidate"
        result["runtime"]["maintenance"] = self.maintenance
        result["notification_rows"] += self.additional_rows
        if self.applied: result["evidence_rows"] = self.evidence_rows
        return result

    def containers(self, direction=None, allow_stopped=False, allow_pair=False):
        require_fixture(self.images_valid and (allow_pair or self.running == direction), "running_image_not_approved")

    def initial_preflight(self): self.calls.append("preflight")

    def quiesce(self, recovery=False):
        self.calls.append("quiesce")
        self.maintenance, self.timer_active = True, False

    def assert_quiesced(self, allow_unclean=False):
        require_fixture(self.maintenance and not self.timer_active, "not_quiesced")

    def assert_no_migration_container(self): pass

    def backups(self):
        self.calls.append("backups")
        return {name: {"sha256": "e" * 64} for name in ("database", "storage")}

    def verify_backups(self, backups, baseline):
        self.calls.append("verify_backups")
        require_fixture(self.backups_valid and set(backups) == {"database", "storage"}, "backup_validation_failed")

    def migrate(self):
        self.calls.append("migrate")
        if self.fail_migration: raise Denied("ddl_failed")
        self.applied = True
        if self.after_migrate: self.after_migrate()

    def switch(self, direction):
        self.calls.append("switch_" + direction)
        self.running = direction

    def health(self, direction):
        self.calls.append("health_" + direction)
        if direction == "candidate" and self.fail_candidate_health:
            raise Denied("health_failed")
        self.containers(direction)
        return self.probe(running=True)

    def publish(self, direction, original):
        self.calls.append("publish_" + direction)
        if self.crash_publish:
            self.crash_publish = False
            raise Crash()
        self.recorded = direction

    def resume(self):
        self.calls.append("resume")
        self.maintenance, self.timer_active = False, True


def require_fixture(condition, message):
    if not condition: raise Denied(message)


class ApprovalValidationTest(unittest.TestCase):
    def test_unknown_fields_duplicate_json_keys_and_non_boolean_attestations_reject(self):
        for mutation in (lambda a: a.update(extra=True), lambda a: a["attestations"].update(external_writers_paused=1)):
            approval = approval_fixture(); mutation(approval)
            with self.assertRaises(Denied): validate_approval(approval, BINDINGS, now=1000)
        with self.assertRaises(Denied): decode(b'{"version":1,"version":1}')

    def test_wrong_releases_hashes_images_and_missing_bindings_reject(self):
        for key, value in (("baseline", "0" * 40), ("candidate", "0" * 40), ("migration_sha256", "0" * 64)):
            approval = approval_fixture(); approval[key] = value
            with self.subTest(key=key), self.assertRaises(Denied): validate_approval(approval, BINDINGS, now=1000)
        for mutate in (lambda a: a["images"].update(candidate_app="bunyan-app:latest"),
                       lambda a: a["bindings"].pop(next(iter(BINDINGS)))):
            approval = approval_fixture(); mutate(approval)
            with self.assertRaises(Denied): validate_approval(approval, BINDINGS, now=1000)

    def test_expired_forward_approval_cannot_block_code_only_rollback(self):
        approval = approval_fixture()
        with self.assertRaises(Denied): validate_approval(approval, BINDINGS, now=3000)
        validate_approval(approval, BINDINGS, now=3000, forward=False)

    def test_local_backup_exception_cannot_be_omitted_reused_for_another_release_or_silently_changed(self):
        for mutation in (lambda a: a.pop("backup_policy"),
                         lambda a: a["backup_policy"].update(exception_id="another-release"),
                         lambda a: a["backup_policy"].update(approved_by="not-the-approver"),
                         lambda a: a["backup_policy"].update(mode="skip_backups")):
            approval = approval_fixture(); mutation(approval)
            with self.assertRaises(Denied): validate_approval(approval, BINDINGS, now=1000)

    def test_complete_manifests_reject_second_addition_edit_removal_and_wrong_hash(self):
        old = {"database/migrations/old.php": {"sha256": "a" * 64, "mode": 0o644}}
        new = {**old, MIGRATION: {"sha256": MIGRATION_SHA256, "mode": 0o644}}
        for mutate in (lambda n: n.update(extra={"sha256": "b" * 64, "mode": 0o644}),
                       lambda n: n.pop("database/migrations/old.php"),
                       lambda n: n["database/migrations/old.php"].update(sha256="b" * 64),
                       lambda n: n[MIGRATION].update(sha256="0" * 64)):
            changed = copy.deepcopy(new); mutate(changed)
            with self.assertRaises(Denied): validate_manifests(old, changed, approval_fixture()["manifest_sha256"])

    def test_docker_tar_rejects_symlinks_hardlinks_traversal_nested_and_duplicate_entries(self):
        for kind, name, duplicate in ((tarfile.SYMTYPE, "migrations/link.php", False),
                                      (tarfile.LNKTYPE, "migrations/link.php", False),
                                      (tarfile.REGTYPE, "migrations/../x", False),
                                      (tarfile.REGTYPE, "migrations/nested/x", False),
                                      (tarfile.REGTYPE, "migrations/old.php", True)):
            output = io.BytesIO()
            with tarfile.open(fileobj=output, mode="w") as archive:
                for _ in range(2 if duplicate else 1):
                    entry = tarfile.TarInfo(name); entry.type = kind; entry.linkname = "target"
                    archive.addfile(entry, io.BytesIO())
            with self.subTest(name=name, kind=kind), self.assertRaises(Denied): archive_manifest(output.getvalue())

    def test_partial_columns_duplicate_ledger_and_existing_schema_changes_reject(self):
        before = probe_fixture()
        for mutate in (lambda p: p["new_columns"].pop(), lambda p: p["ledger"].append(p["ledger"][-1]),
                       lambda p: p["new_columns"][0].update(IS_NULLABLE="NO"),
                       lambda p: p["metadata"].update(indexes=[]),
                       lambda p: p["ledger"][-1].update(batch=99)):
            after = probe_fixture(True); mutate(after)
            with self.assertRaises(Denied): validate_schema_delta(before, after)

    def test_release_record_is_data_and_cannot_execute_shell(self):
        for data in (b'RELEASE=$(touch /tmp/unsafe)\n', b'RELEASE=abc\nRELEASE=abc\n'):
            with self.assertRaises(Denied): parse_release(data)


class DeploymentControllerTest(unittest.TestCase):
    def setUp(self):
        self.approval = approval_fixture()
        self.journal = MemoryJournal()
        self.runtime = FakeUbuntu(self.approval)
        self.controller = ProtectedDeployment(self.approval, self.journal, self.runtime, clock=lambda: 1000)

    def test_fresh_backups_precede_one_ddl_and_repeat_prepare_does_not_migrate(self):
        self.controller.prepare(); self.controller.prepare()
        self.assertEqual(1, self.runtime.calls.count("migrate"))
        self.assertLess(self.runtime.calls.index("backups"), self.runtime.calls.index("migrate"))
        self.assertEqual("prepared", self.journal.phase)
        self.assertTrue(self.runtime.maintenance)

    def test_combined_deployment_runs_both_phases_once_without_nested_wrapper(self):
        self.controller.deploy(); self.controller.deploy()
        self.assertEqual("activated", self.journal.phase)
        self.assertEqual(1, self.runtime.calls.count("migrate"))
        self.assertEqual(1, self.runtime.calls.count("switch_candidate"))

    def test_non_notification_table_changes_after_backups_prevent_migration(self):
        original_probe = self.runtime.probe
        changed = False

        def probe(*args, **kwargs):
            result = original_probe(*args, **kwargs)
            if changed:
                result["table_rows"]["unexpected_writer_table"] = 1
            return result

        def verify(backups, baseline):
            nonlocal changed
            changed = True

        self.runtime.probe = probe
        self.runtime.verify_backups = verify
        with self.assertRaisesRegex(Denied, "baseline_changed_after_quiescence"):
            self.controller.prepare()
        self.assertNotIn("migrate", self.runtime.calls)
        self.assertEqual("backed_up", self.journal.phase)

    def test_rejected_approval_and_wrong_images_cannot_quiesce_backup_or_migrate(self):
        self.runtime.images_valid = False
        with self.assertRaises(Denied): self.controller.prepare()
        self.assertEqual([], self.runtime.calls)
        self.runtime.images_valid = True; self.approval["candidate"] = "0" * 40
        with self.assertRaises(Denied): self.controller.prepare()
        self.assertEqual([], self.runtime.calls)

    def test_missing_or_invalid_backup_evidence_prevents_ddl(self):
        self.runtime.backups_valid = False
        with self.assertRaises(Denied): self.controller.prepare()
        self.assertNotIn("migrate", self.runtime.calls)
        self.assertEqual("backed_up", self.journal.phase)

    def test_crash_before_ddl_leaves_intent_and_never_automatically_retries(self):
        self.journal.interrupt_phase = "migration_started"
        with self.assertRaises(Crash): self.controller.prepare()
        with self.assertRaises(Denied): self.controller.prepare()
        self.assertNotIn("migrate", self.runtime.calls)

    def test_failed_ddl_never_automatically_retries(self):
        self.runtime.fail_migration = True
        with self.assertRaises(Denied): self.controller.prepare()
        with self.assertRaises(Denied): self.controller.prepare()
        self.assertEqual(1, self.runtime.calls.count("migrate"))

    def test_crash_after_committed_ddl_reconciles_without_resending_ddl(self):
        self.runtime.after_migrate = lambda: (_ for _ in ()).throw(Crash())
        with self.assertRaises(Crash): self.controller.prepare()
        self.assertEqual("migration_started", self.journal.phase)
        self.controller.prepare()
        self.assertEqual("prepared", self.journal.phase)
        self.assertEqual(1, self.runtime.calls.count("migrate"))

    def test_ddl_ledger_crash_gap_stops_instead_of_repairing_or_retrying(self):
        self.journal.interrupt_phase = "migration_started"
        with self.assertRaises(Crash): self.controller.prepare()
        self.runtime.applied = True
        original = self.runtime.probe
        def partial(**arguments):
            value = original(**arguments); value["ledger"].pop(); return value
        self.runtime.probe = partial
        with self.assertRaises(Denied): self.controller.prepare()
        self.assertNotIn("migrate", self.runtime.calls)

    def test_backup_interruption_requires_review_before_new_backup_or_ddl(self):
        self.journal.interrupt_phase = "backup_started"
        with self.assertRaises(Crash): self.controller.prepare()
        with self.assertRaises(Denied): self.controller.prepare()
        self.assertNotIn("backups", self.runtime.calls)
        self.assertNotIn("migrate", self.runtime.calls)

    def test_explicit_abort_before_ddl_restores_service_without_schema_changes_or_evidence_deletion(self):
        self.runtime.backups_valid = False
        with self.assertRaises(Denied): self.controller.prepare()
        self.controller.clock = lambda: 3000
        self.controller.abort_before_migration(); self.controller.abort_before_migration()
        self.assertEqual("aborted", self.journal.phase)
        self.assertFalse(self.runtime.applied)
        self.assertFalse(self.runtime.maintenance)
        self.assertTrue(self.runtime.timer_active)
        self.assertIn("backups", self.journal.value)
        self.assertNotIn("migrate", self.runtime.calls)
        with self.assertRaises(Denied): self.controller.deploy()

    def test_abort_after_migration_intent_is_forbidden_even_when_schema_is_absent(self):
        self.journal.interrupt_phase = "migration_started"
        with self.assertRaises(Crash): self.controller.prepare()
        with self.assertRaises(Denied): self.controller.abort_before_migration()

    def test_activation_and_repeated_activation_preserve_schema_and_avoid_recreation(self):
        self.controller.prepare(); self.controller.activate(); self.controller.activate()
        self.assertEqual("activated", self.journal.phase)
        self.assertEqual(1, self.runtime.calls.count("switch_candidate"))
        self.assertTrue(self.runtime.applied)
        self.assertFalse(self.runtime.maintenance)

    def test_interrupted_release_record_publication_reconciles_without_recreating(self):
        self.controller.prepare(); self.runtime.crash_publish = True
        with self.assertRaises(Crash): self.controller.activate()
        self.assertEqual("activation_started", self.journal.phase)
        self.controller.activate()
        self.assertEqual("candidate", self.runtime.recorded)
        self.assertEqual(1, self.runtime.calls.count("switch_candidate"))

    def test_failed_health_recovers_baseline_code_and_records_baseline_release(self):
        self.controller.prepare(); self.runtime.fail_candidate_health = True
        with self.assertRaises(Denied): self.controller.activate()
        self.assertEqual("rolled_back", self.journal.phase)
        self.assertEqual("baseline", self.runtime.recorded)
        self.assertTrue(self.runtime.applied)
        self.assertEqual(1, self.runtime.calls.count("migrate"))

    def test_rollback_after_approval_expiry_keeps_encrypted_evidence_and_new_rows(self):
        self.controller.prepare(); self.controller.activate()
        self.runtime.evidence_rows, self.runtime.additional_rows = 2, 7
        self.runtime.backups_valid = False
        self.controller.clock = lambda: 3000
        self.controller.rollback(); self.controller.rollback()
        self.assertEqual("baseline", self.runtime.recorded)
        self.assertEqual(2, self.runtime.evidence_rows)
        self.assertEqual("rolled_back", self.journal.phase)
        self.assertEqual(1, self.runtime.calls.count("switch_baseline"))

    def test_rollback_prevents_automatic_forward_reactivation(self):
        self.controller.prepare(); self.controller.activate(); self.controller.rollback()
        with self.assertRaises(Denied): self.controller.activate()

    def test_check_does_not_accept_a_prepared_journal_with_missing_schema(self):
        self.controller.prepare(); self.runtime.applied = False
        with self.assertRaises(Denied): self.controller.check()

    def test_rollback_cannot_ignore_unknown_running_images(self):
        self.controller.prepare(); self.controller.activate(); self.runtime.images_valid = False
        with self.assertRaises(Denied): self.controller.rollback()
        self.assertNotIn("switch_baseline", self.runtime.calls)


if __name__ == "__main__":
    unittest.main()
