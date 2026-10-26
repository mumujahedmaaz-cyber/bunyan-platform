#!/usr/bin/env python3
"""Operator-approved Saddad migration using the existing durable deployment state machine."""

import argparse
import os
from pathlib import Path
import sys
import tempfile
import time

from approval_validation import (Denied, DeploymentLock, Journal, IMAGE, atomic_write, canonical, decode,
                                 digest, parse_release, require, secure_directory, secure_read)
from deployment_runtime import (APP, DEPLOY, LOCK, SERVICE, STATE, TIMER,
                                run, trusted_database_identity,
                                verify_database_source)
from protected_migration import ProtectedDeployment, make_directories
from saddad_approval import (APPROVAL_ID, ATTESTATIONS, MIGRATIONS, MIGRATION_NAMES,
                             state, validate_approval, validate_schema_delta)
from saddad_runtime import APPROVAL_FILE, JOURNAL_FILE, SADDAD_BINDINGS, SaddadRuntime


class SaddadProfile:
    migration_names = MIGRATION_NAMES
    validate_approval = staticmethod(validate_approval)
    schema_state = staticmethod(state)
    validate_schema_delta = staticmethod(validate_schema_delta)

    def __init__(self, baseline):
        self.baseline = baseline

    @staticmethod
    def validate_candidate(candidate):
        require(candidate["runtime"]["saddad_present"] is True,
                "candidate_saddad_code_missing")
        require(candidate["runtime"]["ai_enabled"] is False,
                "candidate_saddad_ai_must_be_disabled")


def approval_inputs(arguments):
    images = {name: getattr(arguments, name) for name in
              ("baseline_app", "baseline_web", "candidate_app", "candidate_web")}
    require(all(type(value) is str and IMAGE.fullmatch(value) for value in images.values()),
            "four_explicit_immutable_image_ids_required")
    require(arguments.target is not None, "explicit_final_target_required")
    record = parse_release(secure_read(DEPLOY / "releases/current.env"))
    baseline = run(["git", "-C", APP, "rev-parse", "--verify", record["RELEASE"] + "^{commit}"]).decode().strip()
    draft = {"baseline": baseline, "images": images}
    trusted, _ = trusted_database_identity()
    source = trusted["source"]
    draft["database"] = {**{key: source[key] for key in ("name", "server_uuid", "container_id")},
                         "restore_image": source["image"]}
    runtime = SaddadRuntime(draft, STATE)
    candidate = runtime.resolve_target(arguments.target)
    actual = runtime.probe(running=True)
    verify_database_source(source, actual["identity"])
    manifest_hashes = runtime.approval_manifest_hashes(candidate)
    timestamp = int(time.time())
    draft.update(version=3, id=APPROVAL_ID, candidate=candidate, migrations=MIGRATIONS,
                 manifest_sha256=manifest_hashes,
                 bindings={name: digest(Path(name).read_bytes() if name.startswith(str(APP) + "/")
                                        else secure_read(name)) for name in SADDAD_BINDINGS},
                 scheduler_sha256={key: digest(run(["systemctl", "cat", unit]))
                                   for key, unit in (("timer", TIMER), ("service", SERVICE))},
                 approved_by="REVIEW_REQUIRED", approved_at=timestamp, expires_at=timestamp + 3600,
                 backup_policy={"mode": "verified_database_and_storage", "approved_by": "REVIEW_REQUIRED"},
                 attestations={key: False for key in ATTESTATIONS})
    runtime.manifests()
    require(runtime.current()["release"] == baseline, "approval_requires_exact_baseline")
    runtime.containers("baseline")
    require(state(actual) == "absent", "saddad_migrations_already_applied")
    print(canonical(draft).decode())


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("operation", choices=("approval-inputs", "install-approval", "check", "check-rollback",
                                               "prepare", "deploy", "activate", "rollback", "abort-before-migration"))
    parser.add_argument("--approval", required=True)
    parser.add_argument("--file", type=Path)
    parser.add_argument("--confirm")
    parser.add_argument("--target")
    for name in ("baseline-app", "baseline-web", "candidate-app", "candidate-web"):
        parser.add_argument("--" + name)
    arguments = parser.parse_args()
    require(sys.platform == "linux" and os.geteuid() == 0, "ubuntu_root_execution_required")
    require(arguments.approval == APPROVAL_ID, "explicit_saddad_approval_id_required")
    make_directories()
    with DeploymentLock(LOCK):
        if arguments.operation == "approval-inputs":
            require(arguments.file is None and arguments.confirm is None, "unexpected_arguments")
            approval_inputs(arguments)
            return
        require(all(getattr(arguments, name) is None for name in
                    ("baseline_app", "baseline_web", "candidate_app", "candidate_web")),
                "unexpected_image_arguments")
        if arguments.operation == "install-approval":
            require(arguments.file is not None and arguments.target is not None
                    and arguments.confirm is not None, "explicit_saddad_install_confirmation_required")
            approval = validate_approval(decode(secure_read(arguments.file)), SADDAD_BINDINGS)
            require(arguments.confirm == approval["baseline"] + ":" + approval["candidate"]
                    and arguments.target == approval["candidate"], "saddad_approval_confirmation_mismatch")
            with tempfile.TemporaryDirectory(prefix="saddad-install-", dir=STATE) as temporary:
                runtime = SaddadRuntime(approval, temporary)
                runtime.resolve_target(arguments.target)
                runtime.bind_files()
                runtime.manifests()
                require(runtime.current()["release"] == approval["baseline"],
                        "saddad_approval_requires_baseline")
                runtime.containers("baseline")
                runtime.approved_database_source(runtime.probe(running=True)["identity"])
                require(state(runtime.probe(running=True)) == "absent",
                        "saddad_migrations_already_applied")
            atomic_write(APPROVAL_FILE, canonical(approval), exclusive=True)
            print("Saddad approval installed; no schema or containers changed.")
            return
        require(arguments.file is None and arguments.confirm is None and arguments.target is None,
                "unexpected_arguments")
        approval = validate_approval(decode(secure_read(APPROVAL_FILE)), SADDAD_BINDINGS,
                                     forward=arguments.operation not in
                                     {"rollback", "check-rollback", "abort-before-migration"})
        journal = Journal(JOURNAL_FILE, approval)
        profile = SaddadProfile(approval["baseline"])
        if arguments.operation in {"check", "check-rollback"}:
            with tempfile.TemporaryDirectory(prefix="saddad-check-", dir=STATE) as temporary:
                deployment = ProtectedDeployment(approval, journal, SaddadRuntime(approval, temporary), profile=profile)
                phase = deployment.check(forward=arguments.operation == "check")
                print("Protected Saddad checks passed; journal phase: " + phase)
            return
        config = STATE / "saddad-hybrid-ai-configuration"
        if not config.exists():
            config.mkdir(mode=0o700)
        secure_directory(config)
        deployment = ProtectedDeployment(approval, journal, SaddadRuntime(approval, config), profile=profile)
        getattr(deployment, arguments.operation.replace("-", "_"))()
        print("Protected Saddad operation completed: " + arguments.operation + "; AI remains disabled.")


def cli():
    try:
        main()
    except Denied as error:
        print("Saddad deployment stopped safely: " + str(error), file=sys.stderr)
        return 1
    except Exception as error:
        # Exception text, subprocess output and local variables can contain secrets.
        location = error.__traceback__
        while location.tb_next is not None:
            location = location.tb_next
        print("Saddad deployment stopped safely: " + type(error).__name__
              + " at " + Path(location.tb_frame.f_code.co_filename).name
              + ":" + str(location.tb_lineno)
              + (" errno=" + str(error.errno) if isinstance(error, OSError) else ""), file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(cli())
