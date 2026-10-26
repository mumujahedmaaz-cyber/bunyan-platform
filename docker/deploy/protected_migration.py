#!/usr/bin/env python3
"""Explicit, single-release schema preparation and code-only activation.

The ordinary activation migration guard remains unchanged. This entry point is
only reached with an explicit approval argument, under the same deployment lock.
"""

import argparse
import os
from pathlib import Path
import sys
import tempfile
import time

from approval_validation import (APPROVAL_ID, BASELINE, Denied, DeploymentLock, Journal,
                                 MIGRATION_NAME, atomic_write, canonical, decode,
                                 require, schema_state, secure_directory, secure_read,
                                 validate_approval, validate_schema_delta)
from deployment_runtime import (APP, APPROVAL_FILE, BINDINGS, DEPLOY, JOURNAL_FILE, LOCK,
                                SERVICE, STATE, TIMER, TRUSTED_DATABASE_FILE,
                                UbuntuRuntime, approve_database_identity, observe_database_source, running_database_identity,
                                run, trusted_database_identity, verify_database_source)


class EmailProfile:
    baseline = BASELINE
    migration_names = frozenset({MIGRATION_NAME})
    validate_approval = staticmethod(validate_approval)
    schema_state = staticmethod(schema_state)
    validate_schema_delta = staticmethod(validate_schema_delta)

    @staticmethod
    def validate_candidate(candidate):
        require(candidate["runtime"]["consumer_present"] is True, "candidate_consumer_missing")


class ProtectedDeployment:
    def __init__(self, approval, journal, runtime, clock=time.time, profile=None):
        self.approval, self.journal, self.runtime, self.clock = approval, journal, runtime, clock
        self.profile = profile or EmailProfile()

    def validate(self, forward=True):
        self.profile.validate_approval(self.approval, getattr(self.runtime, "bindings", BINDINGS), now=int(self.clock()), forward=forward)
        self.runtime.bind_files()
        self.runtime.snapshot_configuration()
        self.runtime.configuration()
        old_manifest = self.runtime.manifests()
        self.runtime.scheduler()
        current = self.runtime.current()
        candidate = self.runtime.probe(direction="candidate")
        self.profile.validate_candidate(candidate)
        actual = self.runtime.probe(running=True) if forward else candidate
        require(candidate["runtime"]["key_digest"] == actual["runtime"]["key_digest"]
                and candidate["runtime"]["previous_key_digests"] == actual["runtime"]["previous_key_digests"],
                "encryption_keys_changed")
        ledger_names = [row["migration"] for row in actual["ledger"] if row["migration"] not in self.profile.migration_names]
        expected_names = [Path(name).stem for name in old_manifest if name.endswith(".php")]
        require(sorted(ledger_names) == sorted(expected_names), "historical_migration_set_changed")
        return current, actual

    def prepared(self, probe, allow_new_data=False):
        require(self.journal.value is not None and "baseline_probe" in self.journal.value,
                "durable_preparation_evidence_missing")
        before = self.journal.value["baseline_probe"]
        require(before["runtime"]["key_digest"] == probe["runtime"]["key_digest"]
                and before["runtime"]["previous_key_digests"] == probe["runtime"]["previous_key_digests"],
                "encryption_keys_changed")
        self.profile.validate_schema_delta(before, probe, require_null=not allow_new_data,
                              require_same_rows=not allow_new_data)

    def check(self, forward=True):
        current, probe = self.validate(forward=forward)
        if self.journal.phase == "new":
            require(forward and current["release"] == self.profile.baseline and self.profile.schema_state(probe) == "absent",
                    "unexpected_initial_schema_or_release")
            self.runtime.containers("baseline")
        else:
            self.runtime.containers(allow_stopped=True, allow_pair=True)
            if self.journal.phase in {"quiescing", "quiesced", "backup_started", "backed_up"}:
                require(forward, "code_rollback_requires_applied_schema_use_abort_before_migration")
                require(current["release"] == self.profile.baseline and self.profile.schema_state(probe) == "absent",
                        "preparation_state_changed")
            else:
                require(self.profile.schema_state(probe) == "applied", "prepared_schema_missing_or_uncertain")
                self.prepared(probe, allow_new_data=self.journal.phase in {
                    "activated", "rollback_started", "rolled_back", "resuming_candidate", "resuming_baseline"})
        return self.journal.phase

    def prepare(self):
        current, probe = self.validate()
        phase = self.journal.phase
        require(current["release"] == self.profile.baseline, "preparation_requires_baseline_release")
        self.runtime.containers("baseline", allow_stopped=phase != "new")
        if phase in {"prepared", "migration_started"}:
            self.runtime.assert_quiesced()
            self.runtime.assert_no_migration_container()
            # A crash before invoking migrate and a rejected ALTER are also
            # uncertain attempts: never rerun them automatically, even if absent.
            require(self.profile.schema_state(probe) == "applied", "migration_attempt_requires_manual_reconciliation")
            self.prepared(probe)
            self.journal.record("prepared")
            return
        require(phase in {"new", "quiescing", "quiesced", "backed_up"}, "preparation_phase_requires_review")
        if phase == "new":
            require(self.profile.schema_state(probe) == "absent" and not probe["runtime"]["maintenance"],
                    "initial_state_not_clean")
            require(self.runtime.scheduler() is True, "existing_scheduler_must_initially_be_active")
            self.runtime.initial_preflight()
            self.journal.record("quiescing", original_record=current["record"], baseline_probe=probe)
        if self.journal.phase == "quiescing":
            self.runtime.quiesce()
            paused = self.runtime.probe(running=True)
            require(self.profile.schema_state(paused) == "absent", "schema_changed_during_quiescence")
            require(paused["metadata"] == self.journal.value["baseline_probe"]["metadata"]
                    and paused["ledger"] == self.journal.value["baseline_probe"]["ledger"],
                    "schema_or_ledger_changed_during_quiescence")
            self.journal.record("quiesced", baseline_probe=paused)
        self.runtime.assert_quiesced()
        if self.journal.phase == "quiesced":
            require(self.profile.schema_state(self.runtime.probe(running=True)) == "absent", "schema_changed_before_backups")
            self.journal.record("backup_started")
            self.runtime.on_restore_container = lambda container: self.journal.record(
                "backup_started", restore_container_id=container)
            backups = self.runtime.backups()
            self.journal.record("backed_up", backups=backups)
        self.runtime.verify_backups(self.journal.value["backups"], self.journal.value["baseline_probe"])
        before = self.runtime.probe(running=True)
        require(self.profile.schema_state(before) == "absent", "schema_changed_before_migration")
        original = self.journal.value["baseline_probe"]
        require(before["metadata"] == original["metadata"] and before["ledger"] == original["ledger"]
                and before["table_rows"] == original["table_rows"]
                and before["notification_rows"] == original["notification_rows"], "baseline_changed_after_quiescence")
        self.runtime.bind_files()
        self.runtime.assert_quiesced()
        self.journal.record("migration_started", baseline_probe=before)
        # Any exception leaves the durable intent intact. No catch retries DDL.
        self.runtime.migrate()
        after = self.runtime.probe(running=True)
        self.prepared(after)
        self.journal.record("prepared")

    def _finish(self, direction):
        health = self.runtime.health(direction)
        self.prepared(health, allow_new_data=True)
        original = self.journal.value["original_record"]
        if direction == "baseline":
            # A failed candidate may never have become a verified release.
            # Preserve the real pre-rollback record, never invent one for it.
            original = self.journal.value["rollback_from_record"]
        self.runtime.publish(direction, original)
        self.journal.record("resuming_" + direction)
        self.runtime.resume()
        self.runtime.health(direction)
        self.journal.record("activated" if direction == "candidate" else "rolled_back")

    def activate(self):
        current, probe = self.validate()
        phase = self.journal.phase
        require(phase in {"prepared", "activation_started", "resuming_candidate", "activated"},
                "prepared_schema_required")
        self.prepared(probe, allow_new_data=phase != "prepared")
        if phase == "activated":
            require(current["release"] == self.approval["candidate"], "activated_release_record_changed")
            self.runtime.health("candidate")
            require(self.runtime.scheduler() is True, "scheduler_not_resumed")
            return
        if phase in {"activation_started", "resuming_candidate"}:
            # Reconcile completed effects; never blindly repeat Compose up.
            self.runtime.containers("candidate")
            self._finish("candidate")
            return
        require(current["release"] == self.profile.baseline, "forward_release_identity_changed")
        self.runtime.containers("baseline", allow_stopped=True)
        self.runtime.assert_quiesced()
        self.runtime.verify_backups(self.journal.value["backups"], self.journal.value["baseline_probe"])
        self.journal.record("activation_started")
        try:
            self.runtime.switch("candidate")
            self._finish("candidate")
        except Exception:
            # This is code-only recovery. Evidence, columns and ledger survive.
            try:
                self.journal.record("rollback_started", automatic=True,
                                    rollback_from_record=self.runtime.current()["record"])
                self.runtime.containers(allow_stopped=True, allow_pair=True)
                self.runtime.quiesce(recovery=True)
                self.runtime.switch("baseline")
                self._finish("baseline")
            except Exception:
                self.journal.record("recovery_required")
                raise Denied("automatic_code_rollback_failed_manual_recovery_required") from None
            raise Denied("activation_failed_code_rolled_back_schema_retained") from None

    def deploy(self):
        # main() holds the one existing lock across BOTH phases. No public
        # lock-acquiring activation wrapper is called from inside this method.
        if self.journal.phase not in {"prepared", "activation_started", "resuming_candidate", "activated"}:
            self.prepare()
        self.activate()

    def rollback(self):
        current, probe = self.validate(forward=False)
        require(self.journal.phase in {"prepared", "activation_started", "resuming_candidate", "activated",
                                       "rollback_started", "resuming_baseline", "rolled_back", "recovery_required"},
                "rollback_requires_preparation_evidence")
        self.prepared(probe, allow_new_data=True)
        self.runtime.containers(allow_stopped=True, allow_pair=True)
        if self.journal.phase == "rolled_back":
            require(current["release"] == self.profile.baseline, "rollback_release_record_changed")
            self.runtime.health("baseline")
            require(self.runtime.scheduler() is True, "scheduler_not_resumed")
            return
        if self.journal.phase == "resuming_baseline":
            self.runtime.containers("baseline")
            self._finish("baseline")
            return
        # No fresh-backup/forward-expiry gate can obstruct exact code recovery.
        self.journal.record("rollback_started", automatic=False, rollback_from_record=current["record"])
        self.runtime.quiesce(recovery=True)
        self.runtime.switch("baseline")
        self._finish("baseline")

    def abort_before_migration(self):
        current, probe = self.validate(forward=False)
        require(self.journal.phase in {"quiescing", "quiesced", "backup_started", "backed_up", "aborting", "aborted"},
                "cannot_abort_after_any_migration_intent")
        require(current["release"] == self.profile.baseline and self.profile.schema_state(probe) == "absent",
                "abort_requires_unchanged_baseline_and_absent_migration")
        before = self.journal.value["baseline_probe"]
        require(before["metadata"] == probe["metadata"] and before["ledger"] == probe["ledger"],
                "abort_schema_or_ledger_changed")
        self.runtime.containers("baseline", allow_stopped=True)
        if self.journal.phase == "aborted":
            self.runtime.health("baseline")
            require(self.runtime.scheduler() is True, "scheduler_not_resumed")
            return
        self.journal.record("aborting")
        self.runtime.quiesce(recovery=True)
        self.runtime.switch("baseline")
        require(self.profile.schema_state(self.runtime.health("baseline")) == "absent", "abort_schema_changed")
        self.runtime.resume()
        self.runtime.health("baseline")
        self.journal.record("aborted")


def make_directories():
    for directory in (DEPLOY / "approvals", STATE):
        if not directory.exists():
            secure_directory(directory.parent)
            directory.mkdir(mode=0o700)
        secure_directory(directory)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("operation", choices=("database-identity-inputs", "trust-database-identity", "approval-inputs", "install-approval", "check", "check-rollback", "prepare", "deploy", "activate", "rollback", "abort-before-migration"))
    parser.add_argument("--approval", required=True, help="Explicit approval ID: " + APPROVAL_ID)
    parser.add_argument("--file", type=Path, help="Protected root-owned JSON for release/source approval installation")
    parser.add_argument("--confirm", help="Exact baseline:candidate for approval installation")
    parser.add_argument("--target", help="Explicit final full candidate SHA, checked against actual clean main HEAD")
    parser.add_argument("--confirm-source", help="Independently reviewed schema:server_uuid:container_id:image tuple")
    parser.add_argument("--approved-by", help="Named independent database identity approver")
    parser.add_argument("--approve-local-backup-exception", action="store_true",
                        help="Explicit one-time local-only backup exception; install-approval only")
    for name in ("baseline-app", "baseline-web", "candidate-app", "candidate-web"):
        parser.add_argument("--" + name, help="Immutable Docker image content ID; approval-inputs only")
    arguments = parser.parse_args()
    require(sys.platform == "linux" and os.geteuid() == 0, "ubuntu_root_execution_required")
    require(arguments.approval == APPROVAL_ID, "explicit_approval_id_required")
    make_directories()
    with DeploymentLock(LOCK):
        if arguments.operation in {"database-identity-inputs", "trust-database-identity"}:
            require(arguments.target is None and arguments.confirm is None and not arguments.approve_local_backup_exception
                    and all(getattr(arguments, name) is None for name in
                            ("baseline_app", "baseline_web", "candidate_app", "candidate_web")), "unexpected_arguments")
            identity = running_database_identity()
            source = observe_database_source(identity["name"])
            verify_database_source(source, identity)
            if arguments.operation == "database-identity-inputs":
                require(arguments.file is None and arguments.confirm_source is None and arguments.approved_by is None,
                        "unexpected_arguments")
                print(canonical({"version": 1, "source": source, "observed_at": int(time.time())}).decode())
                return
            require(arguments.file is not None and arguments.confirm_source is not None
                    and arguments.approved_by is not None, "independent_source_confirmation_required")
            trusted = approve_database_identity(decode(secure_read(arguments.file)), source,
                                                arguments.confirm_source, arguments.approved_by)
            atomic_write(TRUSTED_DATABASE_FILE, canonical(trusted), exclusive=True)
            print("Independent database source identity installed; no backups or schema changes performed.")
            return
        require(arguments.confirm_source is None and arguments.approved_by is None, "unexpected_arguments")
        if arguments.operation == "approval-inputs":
            from approval_validation import ATTESTATIONS, IMAGE, MIGRATION_SHA256, digest
            require(arguments.file is None and arguments.confirm is None and not arguments.approve_local_backup_exception,
                    "unexpected_arguments")
            images = {name: getattr(arguments, name) for name in
                      ("baseline_app", "baseline_web", "candidate_app", "candidate_web")}
            require(all(type(value) is str and IMAGE.fullmatch(value) for value in images.values()),
                    "four_explicit_immutable_image_ids_required")
            require(arguments.target is not None, "explicit_final_target_required")
            draft = {"images": images}
            runtime = UbuntuRuntime(draft, STATE)
            candidate = runtime.resolve_target(arguments.target)
            trusted, _ = trusted_database_identity()
            identity = running_database_identity()
            verify_database_source(trusted["source"], identity)
            source = trusted["source"]
            manifest_hashes = runtime.approval_manifest_hashes(candidate)
            timestamp = int(time.time())
            draft.update(version=2, id=arguments.approval, baseline=BASELINE, candidate=candidate,
                         migration_sha256=MIGRATION_SHA256,
                         manifest_sha256=manifest_hashes,
                         database={**{key: source[key] for key in ("name", "server_uuid", "container_id")}, "restore_image": source["image"]},
                         bindings={name: digest(Path(name).read_bytes() if name.startswith(str(APP) + "/")
                                                else secure_read(name)) for name in BINDINGS},
                         scheduler_sha256={key: digest(run(["systemctl", "cat", unit]))
                                           for key, unit in (("timer", TIMER), ("service", SERVICE))},
                         approved_by="REVIEW_REQUIRED", approved_at=timestamp, expires_at=timestamp + 3600,
                         backup_policy={"mode": "local_only_one_time", "exception_id": APPROVAL_ID + "-local-only",
                                        "reason": "early_preproduction_no_important_user_data", "approved_by": "REVIEW_REQUIRED",
                                        "approved_at": timestamp, "expires_at": timestamp + 3600},
                         attestations={key: False for key in ATTESTATIONS})
            runtime.manifests()
            require(runtime.current()["release"] == BASELINE, "approval_requires_exact_baseline")
            runtime.containers("baseline")
            print(canonical(draft).decode())
            return
        require(all(getattr(arguments, name) is None for name in
                    ("baseline_app", "baseline_web", "candidate_app", "candidate_web")), "unexpected_image_arguments")
        if arguments.operation == "install-approval":
            require(arguments.approve_local_backup_exception, "explicit_local_backup_exception_flag_required")
            require(arguments.file is not None and arguments.target is not None, "explicit_final_target_required")
            approval = validate_approval(decode(secure_read(arguments.file)), BINDINGS)
            require(arguments.confirm == BASELINE + ":" + approval["candidate"]
                    and arguments.target == approval["candidate"], "explicit_approval_confirmation_required")
            with tempfile.TemporaryDirectory(prefix="email-install-check-", dir=STATE) as temporary:
                runtime = UbuntuRuntime(approval, temporary)
                runtime.resolve_target(arguments.target)
                runtime.bind_files()
                runtime.manifests()
                require(runtime.current()["release"] == BASELINE, "approval_requires_exact_baseline")
                runtime.containers("baseline")
                runtime.approved_database_source(running_database_identity())
            atomic_write(APPROVAL_FILE, canonical(approval), exclusive=True)
            print("Protected approval installed; no schema or containers changed.")
            return
        require(arguments.file is None and arguments.confirm is None and arguments.target is None and not arguments.approve_local_backup_exception,
                "unexpected_arguments")
        approval = validate_approval(decode(secure_read(APPROVAL_FILE)), BINDINGS,
                                     forward=arguments.operation not in {"rollback", "check-rollback", "abort-before-migration"})
        journal = Journal(JOURNAL_FILE, approval)
        config = STATE / "email-outbox-configuration"
        if arguments.operation in {"check", "check-rollback"}:
            # Temporary root-only snapshot; check never mutates deployment state.
            with tempfile.TemporaryDirectory(prefix="email-check-", dir=STATE) as temporary:
                runtime = UbuntuRuntime(approval, temporary)
                phase = ProtectedDeployment(approval, journal, runtime).check(forward=arguments.operation == "check")
                print("Protected checks passed; journal phase: " + phase)
            return
        if not config.exists():
            config.mkdir(mode=0o700)
        secure_directory(config)
        deployment = ProtectedDeployment(approval, journal, UbuntuRuntime(approval, config))
        getattr(deployment, arguments.operation.replace("-", "_"))()
        print("Protected operation completed: " + arguments.operation + "; email sending remains disabled.")


if __name__ == "__main__":
    try:
        main()
    except (Denied, OSError, ValueError, KeyError, TypeError):
        # No traceback/subprocess stderr: it can contain environment secrets.
        print("Protected deployment stopped safely. Inspect the private journal and verified infrastructure state.",
              file=sys.stderr)
        sys.exit(1)
