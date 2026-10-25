# Email outbox migration: dormant production deployment

## Scope and evidence

This runbook prepares a deployment with `EMAIL_OUTBOX_ENABLED=false`. It does not
authorize execution, enable sending, or replace the existing deployment workflow.
No production connection, backup, image build/pull, migration, or activation was
performed during this review.

The production baseline supplied by the operator resolves locally to
`a640f0e35e6d54e7af2a5b79a373c30bd8b8acd1`. Its notification model, internal
notification-status API, encryption cast, and migration sources were inspected
from Git. The `/opt/bunyan-deploy` scripts and Ubuntu systemd units are not in
this checkout. Their exact arguments, paths, locking, credentials, and failure
handlers must be inspected on the server before converting this runbook into
an executable procedure. Do not guess backup, timer, or rollback command names.

The only approved schema delta for this procedure is:

`database/migrations/2026_10_25_002949_add_provider_request_snapshot_to_notification_deliveries_table.php`

## Migration review

| Check | Result |
| --- | --- |
| MySQL 8.4 / InnoDB | PASS locally: a populated table accepts the explicit instant operation. Production table eligibility still needs verification. |
| Existing rows | PASS locally: unchanged; both new fields read NULL. No backfill or existing-value rewrite. |
| Indexes / foreign keys | PASS locally: unchanged. No new index, uniqueness, or FK constraint. |
| New columns | Nullable LONGTEXT and nullable TIMESTAMP with NULL default; no automatic current timestamp. |
| Encryption | Snapshot writes use the existing EncryptedJson cast and are hidden from current-model serialization. Migration SQL does not encrypt or decrypt rows. |
| Repeat application | PASS locally: Laravel's migration repository prevents a second DDL execution. |
| Statement failure | PASS locally: a conflicting second column rejects the single ALTER without adding the first column. |
| Database rollback | Not an automatic recovery action. down() refuses to remove either field when any request evidence exists. |
| Actual old production image | Source compatibility reviewed; image-level smoke testing on a restored database remains required. |

The reviewed migration now issues ONE statement:

```sql
ALTER TABLE notification_deliveries
    ADD COLUMN provider_request_json LONGTEXT NULL,
    ADD COLUMN provider_first_attempt_at TIMESTAMP NULL DEFAULT NULL,
    ALGORITHM=INSTANT;
```

The earlier Laravel Schema form compiled to two separate ALTER statements.
The single statement avoids that partial-column failure mode. Explicit INSTANT
fails closed if the production table cannot support it; do not remove the clause
or fall back to COPY/INPLACE without a separate capacity and locking review.
Instant operations still acquire metadata locks and have table-format and row
version limits. Inspect table engine/row format, full-text indexes, row-version
capacity, long transactions, and metadata-lock blockers. The migration bounds its
own session metadata-lock wait to 15 seconds and restores the prior value in
finally, on either success or SQL failure. It changes no global server setting.

InnoDB atomic DDL does NOT make the ALTER and Laravel's later migration-repository
INSERT one transaction. MySQL DDL implicitly commits. A crash after ALTER but
before the repository INSERT requires manual reconciliation, not a blind retry.

Sources: [MySQL 8.4 online DDL](https://dev.mysql.com/doc/refman/8.4/en/innodb-online-ddl-operations.html),
[implicit commits](https://dev.mysql.com/doc/refman/8.4/en/implicit-commit.html),
[Laravel migrations](https://laravel.com/docs/13.x/migrations), and
[Laravel encryption](https://laravel.com/docs/13.x/encryption).

## Previous-release and consumer compatibility

- The baseline notification model and API insert/update named columns. Extra
  nullable columns do not prevent those operations. The local test demonstrates
  legacy named-column updates preserving encrypted journal data.
- The old model does not hide/cast the new snapshot attribute. Its serialized
  notification API can acquire two additional NULL fields, and, after future
  sends, expose the encrypted envelope rather than the current model's hidden
  field. Check strict downstream JSON clients; do not claim identical API shape.
- The old outbox claim API is unfiltered. `EMAIL_OUTBOX_ENABLED=false` gates only
  the new consumer, not a legacy external sender. Keep any competing verification
  sender paused during migration and disabled during this dormant rollout.
- The disabled new command works even before the new columns exist and without
  provider credentials; this is locally tested. The enabled path needs both
  columns and the unchanged APP_KEY. Enabling too early can claim an event before
  a missing-column write fails; do not rely on that as a harmless startup check.
- Preserve APP_KEY and any configured previous encryption keys across the old
  image, migration container, new app, and worker. Do not run key:generate or rotate
  keys during this deployment. Protect key material in the existing backup plan.
- A rollback to old code can retain the additive schema. It must not restart an
  old verification sender or erase snapshots, first-attempt times, or delivery
  state. Full old-image smoke testing is a staging prerequisite, not a local claim.

## Required narrow change to activate-release.sh

The current file-tree equality guard will intentionally reject this release even
AFTER the database migration is applied. Merely running migrate does not fix a
filesystem comparison. Keep its default behavior unchanged. Do not add a generic
--force/--skip-migration-check switch, ignore this filename globally, copy the new
migration into the active release, or edit the active release's baseline manifest.

Add an explicitly selected, protected **prepared-schema approval receipt** branch
at the current migration-difference rejection point. This is a proposed contract,
not an assertion that such an interface already exists on the server. Reuse the
existing activation/rollback scripts and their shared exclusive deployment lock.
Activation must remain a code/image switch; it must not start running migrations.

The exception is allowed ONLY if ALL of the following are true:

1. A root/deploy-administrator-owned receipt, not supplied from a writable release
   checkout, identifies the full baseline release above, approved candidate release,
   old/new app AND web image digests, complete old/new migration-tree manifests,
   the one allowed migration relative path, and its reviewed SHA-256.
2. Manifests are computed from the actual pinned image filesystem, not just git
   diff or tags. Include all regular files, their relative paths and byte hashes;
   reject symlinks/unexpected entries. This checkout currently has untracked work,
   so git diff alone would miss the new migration. Resolve line-ending differences
   during artifact review, never by weakening the runtime byte-hash comparison.
3. Forward activation has exactly ONE added file at the approved path and hash;
   every baseline migration remains byte-identical. No removal, rename, modified
   migration, extra file, or different baseline/candidate digest is permitted.
4. The database has exactly one applied repository row for the approved basename,
   both columns have the reviewed definitions, and post-migration evidence confirms
   no other migration-repository or existing-schema delta occurred. A receipt alone,
   or a row in migrations without the columns, is insufficient.
5. The effective candidate runtime configuration is disabled, the fresh backup IDs
   and validation evidence are recorded, and every existing activation check passes.
6. Code rollback to the EXACT approved baseline pair is also supported under the
   same receipt: its tree delta is the reverse of the same one-file addition,
   while the database keeps the new columns and applied migration row. No other
   missing/removed migration is allowed. Test this path before activation.

In predicate form, replace only the unconditional mismatch rejection:

```text
allow = existing_checks_pass AND (
    complete_migration_trees_equal
    OR (
        explicit_protected_prepared_schema_receipt
        AND exact_approved_forward_or_code_rollback_image_pair
        AND exact_one_file_tree_delta_with_reviewed_hash
        AND verified_already_applied_database_state
        AND effective_email_consumer_disabled
    )
)
```

Keep all image authenticity, health, ownership, locking, backup, and rollback checks.
Do not treat an unknown, stale, expired, or incomplete receipt as a bypass. Record
its identifier, image digests and non-secret validation results in the deployment
audit trail. Verify that automatic failure handlers never call database rollback
or restore. If an operator cannot implement and test this exact restricted branch
in the real scripts, STOP; there is no authorized generic bypass.

Test the server patch on a nonproduction copy: missing receipt; wrong baseline;
wrong image digest; wrong file hash; second added file; changed/removed old file;
symlink; missing repository row; missing/wrong columns; and an unapproved rollback
must all fail. The exact prepared pair and its schema-preserving rollback must
pass. Unchanged-tree deployments retain their original behavior.

## Operator sequence — perform only after separate deployment approval

### 1. Read-only preflight and maintenance preparation

Inspect the real scripts under /opt/bunyan-deploy and the existing timer/service.
Verify active release/digests are still the approved baseline. Identify the real
Compose project, files, image overrides, env-file path, service user, backup
commands, exclusive lock, migration role, and rollback entry point. Confirm that
rollback selects prior immutable images without SQL rollback/restore. Resolve
these prerequisites before running any template command below.

Inspect free space on BOTH the Docker/image filesystem and MySQL/backup volumes.
15 GB available is not a capacity approval: account for compressed/unpacked new
images, retained rollback images, database/storage backup staging, log growth,
and an operational reserve. Build on CI/a separate builder where possible. Use
verified off-VM backup streaming if existing scripts support it. Do not prune
active/rollback images or backups to force this release to fit.

Keep EMAIL_OUTBOX_ENABLED=false in every app/worker/migration environment. Verify
the effective cached flag as well as its env-file value, without dumping services
configuration or keys. Use the existing maintenance procedure to quiesce writers,
drain workers/in-flight senders, and pause/drain the existing scheduler service
and timer as needed for a consistent DB/storage restore point. No new scheduler
is needed. Record exactly what to resume.

### 2. Fresh backups FIRST, before schema mutation or release activation

Run the existing verified DATABASE backup script and STORAGE backup script with
their actual reviewed arguments. Check exit status, archive/checksum integrity,
completion time, database identity, and protected recovery-key availability.
Record both backup IDs and verify copies are available independently of the VM.
Use the existing restore-rehearsal evidence, or rehearse on an isolated staging
database/storage pair. Do not restore over production as a deployment test.
If either backup or capacity check fails, STOP before migration.

### 3. Build, pin, and validate candidate artifacts

Use the existing reviewed build/CI flow to produce matching immutable app/web
release images. Resolve references to registry digests; do not deploy the local
Compose example's bunyan-app:local/bunyan-web:local tags. Verify app and worker use
the same candidate app digest and web matches the same reviewed source release.
Inspect provenance/content rather than assuming a revision LABEL exists.

Run the Laravel suite, composer platform requirements, and the web image's
nginx -t/access-log privacy checks in staging/CI. Restore a backup to an isolated
MySQL 8.4 environment and exercise BOTH the old image and the candidate against
the additive schema, including any strict notification API client. No real mail.
Pull only approved digests onto the VM after capacity and backups are confirmed;
retain the previous app/web digests. Compute the complete migration manifests
and reviewed-file hash from these images and prepare the protected receipt.

### 4. Validate the exact migration state

Use the candidate image, correct production database, stable keys, and an approved
migration-role connection. A one-shot candidate container may connect to the
existing database while the old active app remains selected. Do not modify or
mount new code into the old active image. No plain migrate, seed, fresh, reset,
rollback, or generic deployment setup command is permitted.

The only eligible initial state is: new columns ABSENT, approved migration row
ABSENT, and all historical migration/schema definitions matching the baseline.
Check that no other pending migration is bundled in the candidate. Capture
notification row count and existing column/index/FK metadata while writers are
quiesced. Metadata checks must not dump payloads, tokens, or encrypted snapshots.

If BOTH columns and exactly one repository row already exist, validate their
definitions and provenance and skip execution; do not "apply again to be sure".
If only one column exists, a row exists without columns, or definitions differ,
STOP as schema drift. If both columns exist but the row is absent, STOP for the
DDL/repository crash-gap investigation. Do not automatically INSERT a repository
row, delete a column, edit an applied file, or rerun the migration. A DBA must
approve any repository repair after proving the exact DDL completed.

If an earlier revision of this migration has already been applied somewhere
shared, STOP: do not overwrite its history with the new single-statement form.
Use a separately reviewed reconciliation/forward plan instead.

### 5. Apply only the approved file, under the existing exclusive deployment lock

The following is a TEMPLATE, not the known server invocation. Populate these
variables only from the inspected existing workflow; verify the app service and
working directory. The candidate override must select the already validated
digest, existing database network, and existing persistent storage, with no
build or recreation of MySQL. Use the approved migration role; do not assume the
ordinary runtime role has ALTER permission.

```bash
candidate_compose=(docker compose --project-name "$approved_compose_project"
  --env-file "$approved_env_file" -f "$approved_compose_file"
  -f "$approved_candidate_override")

"${candidate_compose[@]}" run --rm --no-deps -T -e EMAIL_OUTBOX_ENABLED=false app \
  php artisan migrate --force --no-interaction \
  --path=database/migrations/2026_10_25_002949_add_provider_request_snapshot_to_notification_deliveries_table.php
```

This invocation belongs to the manually approved preparation step, NOT an
activation-script auto-migration hook. It must run once with no automatic retries.
Do not use --graceful (which masks migration failure), and do not rely only on
an --isolated exit code to prove execution. Hold the existing external deployment
lock through migration verification and activation; avoid nested lock deadlocks.

### 6. Verify before activation

Require success AND independent database checks: both expected nullable column
definitions, exactly one applied migration row, unchanged existing row count,
unchanged prior columns/indexes/FKs and repository rows, and both new values NULL
on pre-existing notifications. The targeted status command is read-only:

```bash
"${candidate_compose[@]}" run --rm --no-deps -T -e EMAIL_OUTBOX_ENABLED=false app \
  php artisan migrate:status \
  --path=database/migrations/2026_10_25_002949_add_provider_request_snapshot_to_notification_deliveries_table.php
```

Persist non-secret schema/backup/digest verification in the protected approval
receipt. On any nonzero exit or uncertain connection loss, inspect the state
matrix above before deciding anything else; a successful ALTER may have committed.

### 7. Activate using the existing scripts and the restricted receipt branch

Use the actual inspected activation interface with the approved receipt. Its
default guard stays intact for every other release. Refresh runtime configuration
caches through the existing workflow AFTER the final production env is supplied;
one-shot container cache writes do not configure later app/worker containers.
Verify the effective boolean flag is false in every actual runtime. Do not print
APP_KEY, RESEND_API_KEY, full env/config output, or notification payloads.

Check app health, authentication and existing public/admin workflows, unchanged
notification counts/state, safe container AND host access logging, and queue/
scheduler health. The disabled command can be invoked as a no-send smoke test:

```bash
php artisan bunyan:consume-verification-emails --limit=1
```

Run it only in the verified disabled activated runtime: expect "Verification email
consumer is disabled." and no claims, attempts, deliveries, or provider requests.
Resume only the previously paused processes, including the existing systemd
timer, after confirming the current image/configuration. Keep legacy verification
senders and automatic email sending disabled. A controlled real-email test is a
separate, future approval gate; it is not part of this deployment.

## Failure and rollback procedure

- Before DDL: retain the baseline images; resume the prior verified runtime if
  safe. Do not activate a mismatched candidate or weaken the migration guard.
- Rejected instant ALTER: investigate the cause. Do not drop ALGORITHM=INSTANT
  and retry as a table-copy operation with the assumed 15 GB budget.
- DDL succeeded but activation failed: keep the additive columns and migration
  row. Old code can remain active subject to the compatibility smoke tests above.
- Failed health checks after activation: disable/quiesce new work and use the
  existing schema-preserving code rollback to the approved baseline digests.
  The restricted reverse-pair approval is required if rollback also uses the
  migration-tree guard. Revalidate caches and runtime flags after rollback.
- Never automatically run migrate:rollback/down/reset/fresh, drop columns,
  delete/reset delivery evidence, or restore the pre-migration database/storage
  backup. Preserve journals even when no email was sent during this release.
- A backup restore is a separate incident-recovery operation requiring explicit
  approval and provider/deduplication reconciliation. Restoring stale outbox state
  can cause duplicate sending; code rollback alone must not perform that restore.

Automatic activation remains blocked until the real script patch, protected
receipt, capacity checks, staging old/new-image rehearsal, and fresh backup
verification are complete. Dormant application code compatibility is not evidence
that those production operational prerequisites have passed.
