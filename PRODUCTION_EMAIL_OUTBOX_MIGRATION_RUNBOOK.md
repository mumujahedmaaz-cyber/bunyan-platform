# Dormant email consumer: protected migration runbook

The exact installation, validation, deployment and rollback commands are maintained
in [docker/deploy/README.md](docker/deploy/README.md). Follow that procedure in
order after separate operational approval. This document does not authorize
production access or execution. Keep `EMAIL_OUTBOX_ENABLED=false` throughout.

## Reviewed migration

Only `2026_10_25_002949_add_provider_request_snapshot_to_notification_deliveries_table.php`
is approved, with SHA-256
`85ea510df4562487ca22511395b4dfa060e7a40068c9099d76318a3ea08c96fc`.
The pinned baseline is `a640f0e35e6d54e7af2a5b79a373c30bd8b8acd1`;
the candidate is the final full SHA resolved from the actual clean deployment
target, explicitly confirmed after merge/release selection. No PR-head or future
merge SHA is embedded. Generate version-2 approval only after that commit and
its immutable images exist; changed targets reject stale approvals.
A separate root-owned source approval distinguishes schema name from MySQL's
server UUID and binds the exact database container/image before backups can run.
Both backup and deployment receipts retain and verify that source identity.

The MySQL migration adds nullable `LONGTEXT provider_request_json` and nullable
`TIMESTAMP provider_first_attempt_at` in one `ALTER TABLE ... ALGORITHM=INSTANT`.
Existing rows remain valid with null values. No backfill, index or new uniqueness
constraint is needed. Unsupported INSTANT operations fail rather than silently
copying the table. Metadata lock wait is limited to 15 seconds and the original
session setting is restored in `finally`. Actual MySQL 8.4 table eligibility and
resource availability still require the documented staging/server checks.

MySQL DDL and Laravel's subsequent migration-ledger insert are not one atomic
transaction. If interrupted between them, inspect both columns and the ledger;
the protected controller refuses automatic rerun of absent, partial or mismatched
evidence after a recorded migration attempt. Do not use `migrate:rollback` as
deployment recovery. The migration's `down()` also refuses to delete non-null
deduplication evidence, but that guard is not a substitute for retaining schema.

## Encryption and compatibility

The new consumer persists an encrypted request snapshot before contacting the
provider. Laravel's encrypted cast needs the stable production APP_KEY and any
existing previous keys; the migration itself neither reads nor rotates keys.
Never print or copy keys into approval JSON or logs. The deployment probes compare
key fingerprints without exposing raw values. Do not lose keys required to
decrypt existing evidence.

The dormant consumer does not need these columns until explicitly enabled.
The old release can continue writing existing notification fields after the
additive change. Retain the new columns and migration ledger during code rollback.
Review any strict consumers of serialized notification model/API fields in staging:
the old model does not have the new model's explicit hidden-field declaration.
The stored snapshot is encrypted, but an unexpected additional serialized field
can still violate a strict client contract.

## Required sequence

1. Complete the native Linux tests and an isolated Docker/MySQL rehearsal; review
   the exact supplied server scripts and actual production Compose/systemd files.
2. Verify baseline state, stable encryption configuration, effective disabled email
   configuration, available disk/memory and immutable retained rollback images.
3. Install the reviewed patch outside the application checkout. Build and validate
   the pinned candidate images using existing `build-release.sh`; capture immutable
   content IDs and compare app contents/migration manifests with Git.
4. Review and explicitly install the expiring approval, including the one-time
   local-only backup exception. Run the protected read-only check.
5. Run the protected combined deployment command. One existing deployment lock is
   held continuously while pausing the existing scheduler, draining writers,
   taking and fsyncing fresh verified database/storage backups, restoring the SQL
   archive into a new network-isolated MySQL container, and verifying every table
   count and migration record before executing the sole approved migration.
6. Validate schema/ledger, activate immutable images, validate health and disabled
   sending, atomically publish release state, then resume the existing scheduler.
7. If interrupted, follow the phase-specific recovery instructions in the linked
   procedure. Before DDL, the explicit abort operation can restore baseline code;
   after DDL, reconcile evidence and use code-only rollback. Never automatically
   restore the database, remove evidence, delete the journal or repeat uncertain DDL.

The explicit temporary local-only policy is limited to this pre-production release
pair and migration. It still requires both verified backups and a successful
isolated SQL restore. Same-host copies cannot survive server/disk loss or host
compromise. Verified Cloudflare R2 backups are mandatory before important real
user data is stored. No off-site integration is implemented in this phase.

Production inspection and execution have not occurred. Linux/Docker/systemd
checks unavailable on the development workstation must not be reported as passed.
Do not enable automatic mail until a separately authorized controlled real-email
test has passed.
