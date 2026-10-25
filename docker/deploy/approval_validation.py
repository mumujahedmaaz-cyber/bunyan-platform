"""Fail-closed validation and durable state for the one approved email migration.

Standard library only. No environment variable changes the production trust root.
"""

import contextlib
import hashlib
import json
import os
from pathlib import Path
import re
import stat
import tempfile
import time

BASELINE = "a640f0e35e6d54e7af2a5b79a373c30bd8b8acd1"
APPROVAL_ID = "email-outbox-snapshot-v2"
# Historical permission compatibility only; NEVER selects a deployment target.
LEGACY_GROUP_WRITABLE_MIGRATIONS = frozenset({
    BASELINE, "e283958cdd3605473f990af16171fa753cfd2c56",
})
MIGRATION = "database/migrations/2026_10_25_002949_add_provider_request_snapshot_to_notification_deliveries_table.php"
MIGRATION_NAME = Path(MIGRATION).stem
MIGRATION_SHA256 = "85ea510df4562487ca22511395b4dfa060e7a40068c9099d76318a3ea08c96fc"
IMAGE_KEYS = {"baseline_app", "baseline_web", "candidate_app", "candidate_web"}
HASH = re.compile(r"[0-9a-f]{64}\Z")
IMAGE = re.compile(r"sha256:[0-9a-f]{64}\Z")
COMMIT = re.compile(r"[0-9a-f]{40}\Z")
UUID = re.compile(r"[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\Z")
APPROVAL_KEYS = {
    "version", "id", "baseline", "candidate", "migration_sha256", "images",
    "manifest_sha256", "database", "bindings", "scheduler_sha256", "approved_by",
    "approved_at", "expires_at", "backup_policy", "attestations",
}
ATTESTATIONS = {"external_writers_paused", "legacy_senders_disabled", "capacity_verified",
                "old_new_image_rehearsal_passed", "recovery_keys_verified", "host_logging_verified"}


class Denied(RuntimeError):
    """Messages are fixed labels; never include subprocess output or secrets."""


def require(condition, reason):
    if not condition:
        raise Denied(reason)


def canonical(value):
    return json.dumps(value, sort_keys=True, separators=(",", ":"), ensure_ascii=True).encode()


def digest(data):
    return hashlib.sha256(data).hexdigest()


def _unique(pairs):
    result = {}
    for key, value in pairs:
        require(key not in result, "duplicate_json_key")
        result[key] = value
    return result


def decode(data):
    try:
        return json.loads(data, object_pairs_hook=_unique,
                          parse_constant=lambda value: (_ for _ in ()).throw(Denied("invalid_json_number")))
    except (ValueError, UnicodeError) as error:
        raise Denied("invalid_json") from None


def secure_directory(path, uid=0):
    """Validate every existing ancestor without following symlinks."""
    path = Path(path)
    require(path.is_absolute(), "absolute_trust_path_required")
    for directory in reversed((path, *path.parents)):
        info = directory.lstat()
        sticky_root = info.st_uid == 0 and bool(info.st_mode & stat.S_ISVTX)
        require(stat.S_ISDIR(info.st_mode) and info.st_uid in {0, uid}
                and (info.st_mode & 0o022 == 0 or sticky_root), "untrusted_directory")


def secure_read(path, uid=0, limit=4 * 1024 * 1024):
    path = Path(path)
    secure_directory(path.parent, uid)
    descriptor = os.open(path, os.O_RDONLY | getattr(os, "O_NOFOLLOW", 0))
    try:
        info = os.fstat(descriptor)
        require(stat.S_ISREG(info.st_mode) and info.st_uid == uid
                and info.st_nlink == 1 and info.st_mode & 0o022 == 0
                and info.st_size <= limit, "untrusted_file")
        with os.fdopen(descriptor, "rb", closefd=False) as source:
            result = source.read(limit + 1)
        require(len(result) <= limit, "file_too_large")
        return result
    finally:
        os.close(descriptor)


def atomic_write(path, data, uid=0, exclusive=False):
    """Persist data and containing directory; never truncate the previous journal."""
    path = Path(path)
    secure_directory(path.parent, uid)
    if path.exists() or path.is_symlink():
        require(not exclusive, "record_already_exists")
        secure_read(path, uid)
    descriptor, temporary = tempfile.mkstemp(prefix=".email-", dir=path.parent)
    try:
        os.fchmod(descriptor, 0o600)
        with os.fdopen(descriptor, "wb") as target:
            target.write(data)
            target.flush()
            os.fsync(target.fileno())
        if exclusive:
            os.link(temporary, path, follow_symlinks=False)
            os.unlink(temporary)
        else:
            os.replace(temporary, path)
        directory = os.open(path.parent, os.O_RDONLY | getattr(os, "O_DIRECTORY", 0))
        try:
            os.fsync(directory)
        finally:
            os.close(directory)
    finally:
        if os.path.lexists(temporary):
            os.unlink(temporary)


class DeploymentLock:
    """The same BSD flock as the existing Bash scripts, never a skip-lock flag."""

    def __init__(self, path, uid=0):
        self.path, self.uid, self.descriptor = Path(path), uid, None

    def __enter__(self):
        import fcntl
        secure_directory(self.path.parent, self.uid)
        # /run/lock may be sticky/world-writable. The lock itself must be a
        # root-owned regular single-link file, opened without following symlinks.
        inherited = False
        try:
            parent_info = os.fstat(9)
            path_info = self.path.lstat()
            inherited = (parent_info.st_dev, parent_info.st_ino) == (path_info.st_dev, path_info.st_ino)
        except (OSError, FileNotFoundError):
            pass
        self.descriptor = os.dup(9) if inherited else os.open(
            self.path, os.O_CREAT | os.O_RDWR | os.O_NOFOLLOW, 0o600)
        info = os.fstat(self.descriptor)
        if not (stat.S_ISREG(info.st_mode) and info.st_uid == self.uid
                and info.st_nlink == 1 and info.st_mode & 0o022 == 0):
            os.close(self.descriptor)
            self.descriptor = None
            raise Denied("untrusted_lock")
        try:
            fcntl.flock(self.descriptor, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            os.close(self.descriptor)
            self.descriptor = None
            raise Denied("another_deployment_is_running") from None
        os.set_inheritable(self.descriptor, False)
        return self

    def __exit__(self, *unused):
        if self.descriptor is not None:
            # Closing, not LOCK_UN: never release a caller's inherited lock.
            os.close(self.descriptor)


def validate_approval(approval, binding_names, now=None, forward=True):
    now = int(time.time()) if now is None else now
    require(type(approval) is dict and set(approval) == APPROVAL_KEYS, "approval_schema_invalid")
    require(type(approval["version"]) is int and approval["version"] == 2, "approval_version_invalid")
    require(approval["id"] == APPROVAL_ID, "approval_id_invalid")
    require(approval["baseline"] == BASELINE and type(approval["candidate"]) is str
            and COMMIT.fullmatch(approval["candidate"])
            and approval["candidate"] not in {BASELINE, "0" * 40},
            "release_pair_not_approved")
    require(approval["migration_sha256"] == MIGRATION_SHA256, "migration_hash_not_approved")
    require(type(approval["images"]) is dict and set(approval["images"]) == IMAGE_KEYS,
            "image_pair_invalid")
    require(all(type(value) is str and IMAGE.fullmatch(value) for value in approval["images"].values()),
            "immutable_image_ids_required")
    require(type(approval["manifest_sha256"]) is dict
            and set(approval["manifest_sha256"]) == {"baseline", "candidate"}, "manifests_required")
    require(all(type(value) is str and HASH.fullmatch(value)
                for value in approval["manifest_sha256"].values()), "manifest_hash_invalid")
    require(type(approval["bindings"]) is dict and set(approval["bindings"]) == set(binding_names),
            "deployment_bindings_incomplete")
    require(all(type(value) is str and HASH.fullmatch(value)
                for value in approval["bindings"].values()), "binding_hash_invalid")
    require(type(approval["database"]) is dict and set(approval["database"]) == {"name", "server_uuid", "restore_image", "container_id"},
            "database_identity_required")
    require(re.fullmatch(r"[A-Za-z0-9_]+", approval["database"]["name"] or "")
            and UUID.fullmatch(approval["database"]["server_uuid"] or "")
            and HASH.fullmatch(approval["database"]["container_id"] or "")
            and type(approval["database"]["restore_image"]) is str
            and IMAGE.fullmatch(approval["database"]["restore_image"]), "database_identity_invalid")
    require(type(approval["scheduler_sha256"]) is dict
            and set(approval["scheduler_sha256"]) == {"timer", "service"}
            and all(type(value) is str and HASH.fullmatch(value)
                    for value in approval["scheduler_sha256"].values()), "scheduler_bindings_invalid")
    require(type(approval["approved_by"]) is str and re.fullmatch(r"[A-Za-z0-9_.@-]{1,100}",
                                                               approval["approved_by"])
            and approval["approved_by"] != "REVIEW_REQUIRED", "approver_required")
    require(type(approval["approved_at"]) is int and type(approval["expires_at"]) is int
            and 0 <= approval["approved_at"] <= now
            and approval["approved_at"] < approval["expires_at"] <= approval["approved_at"] + 86400,
            "approval_time_invalid")
    if forward:
        require(now < approval["expires_at"], "approval_expired")
    policy = approval["backup_policy"]
    require(type(policy) is dict and set(policy) == {"mode", "exception_id", "reason", "approved_by", "approved_at", "expires_at"},
            "explicit_local_backup_exception_required")
    require(policy["mode"] == "local_only_one_time"
            and policy["exception_id"] == APPROVAL_ID + "-local-only"
            and policy["reason"] == "early_preproduction_no_important_user_data"
            and policy["approved_by"] == approval["approved_by"]
            and type(policy["approved_at"]) is int and policy["approved_at"] == approval["approved_at"]
            and type(policy["expires_at"]) is int and policy["expires_at"] == approval["expires_at"],
            "local_backup_exception_not_approved")
    require(type(approval["attestations"]) is dict and set(approval["attestations"]) == ATTESTATIONS
            and all(value is True for value in approval["attestations"].values()), "operator_attestations_required")
    return approval


def validate_manifests(old, new, expected):
    require(MIGRATION not in old and MIGRATION in new, "unexpected_migration_tree")
    require(new[MIGRATION] == {"sha256": MIGRATION_SHA256, "mode": 0o644}, "migration_bytes_changed")
    require(new == {**old, MIGRATION: new[MIGRATION]}, "unapproved_migration_tree_change")
    require(digest(canonical(old)) == expected["baseline"]
            and digest(canonical(new)) == expected["candidate"], "manifest_not_approved")


def validate_image_manifest(observed, git_manifest, release):
    """Check image contents separately from canonical Git approval hashes.

    Only the two reviewed historical releases may have 0664 instead of Git 0644.
    Image IDs must already have been verified by image_manifest(). No other
    permission change, file type, path change or content change is normalized.
    """
    require(set(observed) == set(git_manifest), "image_source_manifest_mismatch")
    for path, expected in git_manifest.items():
        actual = observed[path]
        require(set(actual) == {"sha256", "mode"} and actual["sha256"] == expected["sha256"],
                "image_source_manifest_mismatch")
        compatible = (release in LEGACY_GROUP_WRITABLE_MIGRATIONS
                      and expected["mode"] == 0o644 and actual["mode"] == 0o664)
        require(actual["mode"] == expected["mode"] or compatible, "image_migration_mode_not_approved")


def schema_state(probe):
    columns = probe["new_columns"]
    ledger = [row for row in probe["ledger"] if row["migration"] == MIGRATION_NAME]
    if not columns and not ledger:
        return "absent"
    require(len(ledger) == 1 and len(columns) == 2, "partial_or_duplicate_schema_state")
    by_name = {column["COLUMN_NAME"]: column for column in columns}
    for name, kind in (("provider_request_json", "longtext"), ("provider_first_attempt_at", "timestamp")):
        column = by_name.get(name, {})
        require(column.get("COLUMN_TYPE") == kind and column.get("IS_NULLABLE") == "YES"
                and column.get("COLUMN_DEFAULT") is None and column.get("EXTRA") == "",
                "column_definition_not_approved")
    return "applied"


def validate_schema_delta(before, after, require_null=True, require_same_rows=True):
    require(before["identity"] == after["identity"], "database_identity_changed")
    require(schema_state(before) == "absent" and schema_state(after) == "applied", "schema_transition_invalid")
    require(before["metadata"] == after["metadata"], "unapproved_schema_change")
    old_ledger = [row for row in after["ledger"] if row["migration"] != MIGRATION_NAME]
    require(before["ledger"] == old_ledger, "historical_migration_ledger_changed")
    added = next(row for row in after["ledger"] if row["migration"] == MIGRATION_NAME)
    require(int(added["batch"]) == max((int(row["batch"]) for row in before["ledger"]), default=0) + 1
            and int(added["id"]) > max((int(row["id"]) for row in before["ledger"]), default=0),
            "migration_repository_entry_invalid")
    if require_same_rows:
        require(before["notification_rows"] == after["notification_rows"], "notification_rows_changed")
        expected_rows = {**before["table_rows"], "migrations": before["table_rows"]["migrations"] + 1}
        require(after["table_rows"] == expected_rows, "existing_table_rows_changed")
    if require_null:
        require(after["evidence_rows"] == 0, "unexpected_provider_evidence_during_disabled_deployment")


class Journal:
    def __init__(self, path, approval, uid=0, clock=time.time):
        self.path, self.uid, self.clock = Path(path), uid, clock
        self.approval_hash = digest(canonical(approval))
        self.value = None
        if self.path.exists() or self.path.is_symlink():
            self.value = decode(secure_read(self.path, uid))
            require(self.value["approval_sha256"] == self.approval_hash, "journal_approval_mismatch")
            events = self.value["events"]
            previous = "0" * 64
            for index, event in enumerate(events):
                require(event["sequence"] == index + 1 and event["previous"] == previous,
                        "journal_chain_invalid")
                previous = digest(canonical(event))
            require(events and self.value["phase"] == events[-1]["phase"], "journal_phase_invalid")
            evidence = {key: value for key, value in self.value.items() if key != "events"}
            require(events[-1]["evidence_sha256"] == digest(canonical(evidence)), "journal_evidence_invalid")

    @property
    def phase(self):
        return self.value["phase"] if self.value else "new"

    def record(self, phase, **evidence):
        value = dict(self.value or {"approval_sha256": self.approval_hash, "events": []})
        value.update(evidence)
        value["phase"] = phase
        events = list(value["events"])
        events.append({"sequence": len(events) + 1, "time": int(self.clock()), "phase": phase,
                       "previous": digest(canonical(events[-1])) if events else "0" * 64,
                       "evidence_sha256": digest(canonical({key: item for key, item in value.items() if key != "events"}))})
        value.update(phase=phase, events=events)
        atomic_write(self.path, canonical(value), self.uid, exclusive=self.value is None)
        self.value = value


def parse_release(data):
    lines = data.decode("ascii").splitlines()
    fields = {}
    for line in lines:
        key, separator, value = line.partition("=")
        require(separator and key in {"RELEASE", "APP_IMAGE", "WEB_IMAGE", "DEPLOYED_AT"}
                and key not in fields and re.fullmatch(r"[A-Za-z0-9_./:@+-]+", value or ""),
                "release_record_invalid")
        fields[key] = value
    require(set(fields) == {"RELEASE", "APP_IMAGE", "WEB_IMAGE", "DEPLOYED_AT"}
            and re.fullmatch(r"[a-f0-9]{12}|[a-f0-9]{40}", fields["RELEASE"]), "release_record_invalid")
    return fields
