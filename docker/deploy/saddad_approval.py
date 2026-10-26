"""Strict approval and additive schema proof for the two Saddad AI tables."""

import re
import time
from pathlib import Path

from approval_validation import COMMIT, HASH, IMAGE, IMAGE_KEYS, UUID, canonical, digest, require

APPROVAL_ID = "saddad-hybrid-ai-v1"
MIGRATIONS = {
    "database/migrations/2026_10_26_105554_create_saddad_ai_gate_table.php":
        "e79e49094f5989a2beba91ab943db986f54fdbf3596e1f1b88bf7df52ceb8211",
    "database/migrations/2026_10_26_113102_create_saddad_ai_providers_table.php":
        "2b84940ec810360d916c773c699fbb677d9171e1c2319967b53acbb085bc7c39",
}
MIGRATION_NAMES = frozenset(Path(path).stem for path in MIGRATIONS)
TABLES = frozenset({"saddad_ai_gate", "saddad_ai_providers"})
ATTESTATIONS = frozenset({"capacity_verified", "recovery_keys_verified", "backup_policy_reviewed",
                          "ai_disabled_confirmed"})
APPROVAL_KEYS = {"version", "id", "baseline", "candidate", "migrations", "images",
                 "manifest_sha256", "database", "bindings", "scheduler_sha256", "approved_by",
                 "approved_at", "expires_at", "backup_policy", "attestations"}
EMPTY_STATE_SHA256 = digest(b"{}")


def validate_approval(approval, binding_names, now=None, forward=True):
    now = int(time.time()) if now is None else now
    require(type(approval) is dict and set(approval) == APPROVAL_KEYS, "saddad_approval_schema_invalid")
    require(type(approval["version"]) is int and approval["version"] == 3
            and approval["id"] == APPROVAL_ID, "saddad_approval_identity_invalid")
    require(type(approval["baseline"]) is str and COMMIT.fullmatch(approval["baseline"])
            and type(approval["candidate"]) is str and COMMIT.fullmatch(approval["candidate"])
            and approval["baseline"] != approval["candidate"]
            and approval["baseline"] != "0" * 40 and approval["candidate"] != "0" * 40,
            "saddad_release_pair_invalid")
    require(approval["migrations"] == MIGRATIONS, "saddad_migration_hashes_invalid")
    require(type(approval["images"]) is dict and set(approval["images"]) == IMAGE_KEYS
            and all(type(value) is str and IMAGE.fullmatch(value) for value in approval["images"].values()),
            "saddad_immutable_images_required")
    require(type(approval["manifest_sha256"]) is dict
            and set(approval["manifest_sha256"]) == {"baseline", "candidate"}
            and all(type(value) is str and HASH.fullmatch(value)
                    for value in approval["manifest_sha256"].values()), "saddad_manifest_hashes_invalid")
    require(type(approval["database"]) is dict
            and set(approval["database"]) == {"name", "server_uuid", "restore_image", "container_id"}
            and type(approval["database"]["name"]) is str
            and re.fullmatch(r"[A-Za-z0-9_]+", approval["database"]["name"])
            and type(approval["database"]["server_uuid"]) is str
            and UUID.fullmatch(approval["database"]["server_uuid"])
            and type(approval["database"]["container_id"]) is str
            and HASH.fullmatch(approval["database"]["container_id"])
            and type(approval["database"]["restore_image"]) is str
            and IMAGE.fullmatch(approval["database"]["restore_image"]), "saddad_database_identity_invalid")
    require(type(approval["bindings"]) is dict and set(approval["bindings"]) == set(binding_names)
            and all(type(value) is str and HASH.fullmatch(value) for value in approval["bindings"].values()),
            "saddad_bindings_invalid")
    require(type(approval["scheduler_sha256"]) is dict
            and set(approval["scheduler_sha256"]) == {"timer", "service"}
            and all(type(value) is str and HASH.fullmatch(value)
                    for value in approval["scheduler_sha256"].values()), "saddad_scheduler_invalid")
    require(type(approval["approved_by"]) is str
            and re.fullmatch(r"[A-Za-z0-9_.@-]{1,100}", approval["approved_by"])
            and approval["approved_by"] != "REVIEW_REQUIRED", "saddad_named_approver_required")
    require(type(approval["approved_at"]) is int and type(approval["expires_at"]) is int
            and 0 <= approval["approved_at"] <= now
            and approval["approved_at"] < approval["expires_at"] <= approval["approved_at"] + 86400,
            "saddad_approval_time_invalid")
    if forward:
        require(now < approval["expires_at"], "saddad_approval_expired")
    require(approval["backup_policy"] == {"mode": "verified_database_and_storage", "approved_by": approval["approved_by"]},
            "saddad_backup_policy_not_approved")
    require(type(approval["attestations"]) is dict and set(approval["attestations"]) == ATTESTATIONS
            and all(value is True for value in approval["attestations"].values()),
            "saddad_attestations_required")
    return approval


def validate_manifests(old, new, expected):
    require(all(path not in old for path in MIGRATIONS), "saddad_migration_already_in_baseline")
    require(new == {**old, **{path: {"sha256": sha, "mode": 0o644}
                            for path, sha in MIGRATIONS.items()}}, "saddad_migration_tree_changed")
    require(digest(canonical(old)) == expected["baseline"]
            and digest(canonical(new)) == expected["candidate"], "saddad_manifest_not_approved")


def state(probe):
    present = {row["TABLE_NAME"] for row in probe["metadata"]["tables"] if row["TABLE_NAME"] in TABLES}
    ledger = [row for row in probe["ledger"] if row["migration"] in MIGRATION_NAMES]
    if not present and not ledger:
        return "absent"
    require(present == TABLES and {row["migration"] for row in ledger} == MIGRATION_NAMES
            and len(ledger) == 2, "saddad_partial_or_duplicate_schema")
    columns = {row["TABLE_NAME"]: [] for row in probe["metadata"]["tables"] if row["TABLE_NAME"] in TABLES}
    for row in probe["metadata"]["columns"]:
        if row["TABLE_NAME"] in TABLES:
            columns[row["TABLE_NAME"]].append(row)
    expected = {"saddad_ai_gate": {"id": "tinyint unsigned", "window": "bigint unsigned",
                                   "admitted": "tinyint unsigned"},
                "saddad_ai_providers": {"name": "varchar(20)", "state": "json"}}
    for table, names in expected.items():
        require({row["COLUMN_NAME"]: row["COLUMN_TYPE"] for row in columns[table]} == names,
                "saddad_table_columns_invalid")
        require(all(row["IS_NULLABLE"] == "NO" for row in columns[table]), "saddad_nullable_column_invalid")
        indexes = [row for row in probe["metadata"]["indexes"] if row["TABLE_NAME"] == table]
        primary = "id" if table == "saddad_ai_gate" else "name"
        require(len(indexes) == 1 and indexes[0]["INDEX_NAME"] == "PRIMARY"
                and indexes[0]["COLUMN_NAME"] == primary and int(indexes[0]["NON_UNIQUE"]) == 0,
                "saddad_primary_index_invalid")
        require(not any(row["TRIGGER_NAME"] for row in probe["metadata"]["triggers"]
                        if row["EVENT_OBJECT_TABLE"] == table), "saddad_trigger_invalid")
    require(probe["table_rows"].get("saddad_ai_gate") == 1
            and probe["table_rows"].get("saddad_ai_providers") == 4, "saddad_seed_row_count_invalid")
    return "applied"


def _without_saddad(metadata):
    return {kind: [row for row in rows if row.get("TABLE_NAME") not in TABLES]
            for kind, rows in metadata.items()}


def validate_schema_delta(before, after, require_null=True, require_same_rows=True):
    require(before["identity"] == after["identity"], "saddad_database_identity_changed")
    require(state(before) == "absent" and state(after) == "applied", "saddad_schema_transition_invalid")
    require(before["metadata"] == _without_saddad(after["metadata"]), "saddad_existing_schema_changed")
    historical = [row for row in after["ledger"] if row["migration"] not in MIGRATION_NAMES]
    require(before["ledger"] == historical, "saddad_historical_ledger_changed")
    added = [row for row in after["ledger"] if row["migration"] in MIGRATION_NAMES]
    require([row["migration"] for row in added] == [Path(path).stem for path in MIGRATIONS]
            and all(int(row["batch"]) == max((int(old["batch"]) for old in before["ledger"]), default=0) + 1
                    for row in added)
            and int(added[0]["id"]) > max((int(old["id"]) for old in before["ledger"]), default=0)
            and int(added[1]["id"]) > int(added[0]["id"]), "saddad_migration_ledger_invalid")
    if require_same_rows:
        expected_rows = {**before["table_rows"], "migrations": before["table_rows"]["migrations"] + 2,
                         "saddad_ai_gate": 1, "saddad_ai_providers": 4}
        require(after["table_rows"] == expected_rows
                and before["notification_rows"] == after["notification_rows"], "saddad_existing_rows_changed")
    if require_null:
        require(after["saddad_state"]["gate"] == [{"id": 1, "window": 0, "admitted": 0}]
                and after["saddad_state"]["providers"] == [
                    {"name": name, "state_sha256": EMPTY_STATE_SHA256}
                    for name in sorted(("gemini", "groq", "openrouter", "ollama"))],
                "saddad_seed_state_invalid")
