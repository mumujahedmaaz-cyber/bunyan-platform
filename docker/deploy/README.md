# Protected email migration deployment

This is an implemented, **uninstalled** server-side package. No command in this
document was run on production. Installation and deployment need separate human
approval. Keep `EMAIL_OUTBOX_ENABLED=false`; this procedure never enables mail.

## Exact scope and known environment

- Baseline: `a640f0e35e6d54e7af2a5b79a373c30bd8b8acd1`.
- Candidate: `040ba280e6ddeb5cf8da7eb274097f2a73067411`.
- Sole schema addition:
  `database/migrations/2026_10_25_002949_add_provider_request_snapshot_to_notification_deliveries_table.php`.
- Exact file SHA-256:
  `85ea510df4562487ca22511395b4dfa060e7a40068c9099d76318a3ea08c96fc`.
- Application `/opt/bunyan`; protected scripts `/opt/bunyan-deploy/scripts`;
  existing lock `/run/lock/bunyan-deploy.lock`; Compose project `bunyan`.
- Supplied release override selects `BUNYAN_APP_IMAGE` for app/worker and
  `BUNYAN_WEB_IMAGE` for web. No new production Compose or systemd configuration
  is invented or installed by this package.
- Existing `bunyan-scheduler.timer` runs the supplied oneshot service every minute
  in UTC. Its exact Docker command, 90-second timeout, calendar, accuracy and
  unit hashes are checked. No second scheduler is created.

The current source constants deliberately reject a different candidate, even if
`main` moves. A different release requires a separately reviewed implementation
and approval. Do not just substitute the latest Git SHA in a receipt.

## Temporary local-backup-only exception

The operator explicitly approved a one-time exception for this early pre-production
deployment, before important real user data exists. Approval JSON must identify
`email-outbox-040ba280e6dd-local-only`, the exact release pair and migration hash,
the named approver and matching approval/expiry times. Installing it additionally
requires `--approve-local-backup-exception`. It cannot mean skip backups.

Both **fresh database and storage backups remain mandatory**. The controller
checks archive integrity, complete database table coverage, SHA-256, restrictive
permissions and age <= 3600 seconds immediately before migration. It flushes
files/directories to disk. It restores the database dump into a NEW isolated
container using the running MySQL image's immutable content ID, `--network none`,
`--skip-networking`, no published ports, no production credentials and no existing
volume mounts. It compares every restored table count and the migration ledger,
then removes only that new container and its anonymous volume.

No NFS/CIFS, Cloudflare credentials, R2 upload client, or off-site infrastructure
is implemented. Local backups can be lost with this server or disk. **Verified
Cloudflare R2 off-site backups and a restore rehearsal are prerequisites before
important real user data is stored.** This exception is not a general production
backup policy and does not renew automatically after rollback or abort.

## Package and execution flow

`PRODUCTION_EMAIL_MIGRATION_INTEGRATION.patch` is generated from these files and
the exact operator-supplied script fixtures. It contains every required library;
there are no success stubs or missing deployment helpers.

- `approval_validation.py`: strict JSON, protected file handling, native flock,
  manifest/schema validation and atomic fsync-backed journal.
- `deployment_runtime.py`: sanitized Docker/systemd/Git adapter, root-only Compose
  configuration snapshots, read-only probes, backups, isolated restore and image
  activation. No shell evaluation of receipt or release-record data.
- `protected_migration.py`: explicit approval installation and the complete
  prepare/deploy/activate/rollback/abort state machine.
- `email-migration-approval.sh`: explicit dispatch from existing activation and
  rollback wrappers. The ordinary migration-equality guard remains intact.
- `prepare-email-migration.sh`: explicit combined deployment or prepare-only entry.
- Patched `activate-release.sh`, `rollback.sh`, `backup-db.sh`, `backup-storage.sh`.
- `probe.php`: read-only metadata/count/configuration probe. It outputs no row
  payloads, tokens, complete verification URLs or raw keys. Its private evidence
  includes encryption-key fingerprints, not key material.

The recommended `--deploy` command holds the EXISTING lock continuously across
draining, backups, restore verification, the one migration, schema checks,
activation, state publication and recovery. It calls internal controller methods,
not a nested public lock-acquiring script. Child commands close lock descriptors.
An inherited FD 9 for this exact lock can be reused through a real nonblocking
flock acquisition; no marker, environment flag or generic skip-lock option exists.

The journal is `/opt/bunyan-deploy/state/email-outbox-preparation.json`, mode 0600.
Configuration snapshots contain existing environment values, copied unchanged
into a mode-0700 directory with mode-0600 files. They must be protected as secrets;
do not print or export them in logs. The approval binds all environment/config
file hashes, both commits, all four immutable image IDs, source/migration manifests,
DB name/server UUID and scheduler hashes. Image Git source is independently
compared for app/config/routes/database/views/bootstrap/composer files; no revision
LABEL is assumed. Web images are selected by the explicitly approved content ID.

## Validation gate — isolated Linux first

Python 3.10+, Bash, util-linux flock, Git, gzip/tar, Docker Compose v2 and the
already-present MySQL 8.4 image are required. Confirm Compose supports `config
--format json` and `run/up --pull never`. Check disk capacity for new app/web
images, retained rollback images, TWO backups, and the temporary restore volume.
The stated 15 GB is not capacity approval. Never prune the rollback images or
backups to force a deployment to fit.

On a disposable Linux checkout (never production):

```bash
python3 -B tests/deployment/regenerate_patch.py --check
sudo /usr/bin/python3 -B -m unittest discover -s tests/deployment -v
for script in docker/deploy/*.sh; do bash -n "$script"; done
shellcheck --severity=error --exclude=SC1091 docker/deploy/*.sh
php artisan test --compact
php vendor/bin/pint --dirty --format agent
```

The Python suite distinguishes controller/adapter tests from real Linux subprocess,
flock, file-permission, fsync/rename, interrupted-process and state-publication
tests. `run_ci.py` requires Linux root and fails if ANY discovered test is skipped
or if all seven native tests do not pass. GitHub Actions runs this gate on a fresh
GitHub-hosted Ubuntu 24.04 runner with real Bash and util-linux flock.

The separate `mysql_rehearsal.py` CI integration test pulls public MySQL 8.4 and
pins its content ID. A new container has no network or published ports, a new
anonymous data volume and one temporary Unix socket directory. No production
environment files, SSH agent, Resend credentials or Git checkout credentials are
passed. It builds the real 40-migration baseline and synthetic notification row,
executes the backup script with ONLY fixture path/container/socket bindings,
validates the gzip dump, and exercises the actual isolated restore adapter. The
real reviewed Laravel migration, metadata probe, encrypted cast and durable
journal are used to test interrupted migration reconciliation, repeat execution
and code rollback preserving the schema, ledger and encrypted evidence. A damaged
dump must fail integrity validation. The storage archive contains synthetic data.

App image switching and systemd are still doubled in that MySQL test. These tests
are NOT a full Docker/MySQL/systemd topology rehearsal. The CI job summary records
the exact native pass/skip counts and MySQL rehearsal result. No database dump or
environment snapshot is uploaded. Use a `codex/` review branch and manual
`Bunyan CI` workflow dispatch to validate without triggering the existing image
publishing job, which is restricted to main pushes. This adds no deployment job
or production credentials. Inspect the actual run for the exact tooling commit;
do not interpret configured tests as executed tests.

Rehearse the full controller in an isolated Ubuntu VM with a restored DB and
storage, the supplied systemd units and Compose topology, and no real provider
credentials. Verify default unapproved activation still rejects this migration,
all negative tests stop before DDL, backup restore succeeds, the combined command
holds the same lock, repeat runs do not rerun DDL/Compose, and code rollback keeps
the new columns/ledger/evidence. Test a killed process after each durable intent.
Do not claim production readiness until this rehearsal and native Linux suite pass.

## Exact operator sequence — future authorized execution only

### 1. Validate and install the reviewed server package

Transfer the reviewed patch and validation fixtures outside `/opt/bunyan`, for
example to a new protected `/root/bunyan-email-review` staging directory. This is
an operator-created review location, not an assumed existing production path.
Verify transfer checksums independently. Keep the application checkout clean.
Privately compare the actual scripts against the supplied originals; stop if
they differ. The fixture health-check script and Compose override are references,
not instructions to overwrite currently deployed configuration.

After patch review and installation approval:

```bash
sudo -i
umask 077
cd /opt/bunyan-deploy
git -c core.autocrlf=false apply --check /root/bunyan-email-review/PRODUCTION_EMAIL_MIGRATION_INTEGRATION.patch
git -c core.autocrlf=false apply /root/bunyan-email-review/PRODUCTION_EMAIL_MIGRATION_INTEGRATION.patch
chown root:root scripts/activate-release.sh scripts/rollback.sh scripts/backup-db.sh scripts/backup-storage.sh \
  scripts/email-migration-approval.sh scripts/prepare-email-migration.sh \
  scripts/approval_validation.py scripts/deployment_runtime.py scripts/protected_migration.py scripts/probe.php
chmod 0700 scripts/activate-release.sh scripts/rollback.sh scripts/backup-db.sh scripts/backup-storage.sh \
  scripts/email-migration-approval.sh scripts/prepare-email-migration.sh
chmod 0600 scripts/approval_validation.py scripts/deployment_runtime.py scripts/protected_migration.py scripts/probe.php
bash -n scripts/activate-release.sh
bash -n scripts/rollback.sh
```

Retain protected copies/checksums of prior deployment scripts before installation.
All `/opt/bunyan-deploy` ancestors and script directories must be root-owned and
not group/world writable. New approvals/state directories are created root-only.
Review helper installation independently of application deployment; it runs no DDL.

### 2. Prepare the exact existing workflow artifacts

Independently verify active release is still the full baseline. Verify the actual
production compose.yaml matches the committed candidate; the release override and
systemd units must match the supplied behavior. Check worker timeout 60 seconds,
grace period 120 seconds, MySQL health, storage volume and retained images.
Keep external writers/legacy verification senders paused or disabled as approved.

Set/verify EMAIL_OUTBOX_ENABLED=false through the separately approved environment
workflow WITHOUT rotating APP_KEY or other secrets. Existing app/worker containers
must already have the explicit false environment value and a false effective cached
flag (or no consumer/key in the baseline). This package refuses to modify those
environment files, change secrets or silently rebuild a stale enabled cache.

Use the existing build-release.sh only after a clean main checkout is pinned to
the exact candidate; no reset, forced checkout, or moving-main substitution:

```bash
cd /opt/bunyan
test "$(git branch --show-current)" = main
test -z "$(git status --porcelain)"
git fetch origin
git merge --ff-only 040ba280e6ddeb5cf8da7eb274097f2a73067411
test "$(git rev-parse HEAD)" = 040ba280e6ddeb5cf8da7eb274097f2a73067411
/opt/bunyan-deploy/scripts/build-release.sh
```

Build on a separate builder/pull reviewed immutable images instead if the verified
capacity budget does not support building locally. Do not deploy local mutable
tags directly: capture their actual content IDs in the approval below.

### 3. Generate, independently review and explicitly install one-time approval

The following captures actual image IDs without reading credentials:

```bash
baseline_app=$(docker inspect -f '{{.Image}}' bunyan-app-1)
baseline_web=$(docker inspect -f '{{.Image}}' bunyan-web-1)
candidate_app=$(docker image inspect -f '{{.Id}}' bunyan-app:release-040ba280e6dd)
candidate_web=$(docker image inspect -f '{{.Id}}' bunyan-web:release-040ba280e6dd)
/usr/bin/python3 -B /opt/bunyan-deploy/scripts/protected_migration.py approval-inputs \
  --approval email-outbox-040ba280e6dd \
  --baseline-app "$baseline_app" --baseline-web "$baseline_web" \
  --candidate-app "$candidate_app" --candidate-web "$candidate_web" \
  > /root/bunyan-email-approval.review.json
chmod 0600 /root/bunyan-email-approval.review.json
```

This produces an **unapproved** draft. Privately review all identities, hashes,
image provenance, source manifests, scheduler definitions and capacity/staging
evidence. Set the actual approver, approval/expiry epoch seconds (maximum 24 hours)
and each required attestation only after verification. Set backup_policy's approver
and times to match, explicitly approving the narrow local-only risk. Do not
auto-fill attestations, change hashes to make a failing check pass, or publish
the review JSON/config snapshots. External-writer and rehearsal attestations are
human approvals, not claims that software can independently prove them.

Install the protected receipt explicitly:

```bash
/usr/bin/python3 -B /opt/bunyan-deploy/scripts/protected_migration.py install-approval \
  --approval email-outbox-040ba280e6dd --file /root/bunyan-email-approval.review.json \
  --approve-local-backup-exception \
  --confirm a640f0e35e6d54e7af2a5b79a373c30bd8b8acd1:040ba280e6ddeb5cf8da7eb274097f2a73067411
/opt/bunyan-deploy/scripts/activate-release.sh --check --approve-email-migration
```

Existing receipts cannot be overwritten. A changed approval cannot be substituted
under an existing journal. Default deploy-update.sh still rejects migration changes;
it does not propagate or invent explicit approval.

### 4. Back up, restore-test, migrate and activate under ONE lock

```bash
/opt/bunyan-deploy/scripts/prepare-email-migration.sh --deploy --approve-email-migration
```

This pauses/drains the known timer/service, verifies no orphaned scheduler process,
enters maintenance, cleanly drains worker and web, creates BOTH backups, verifies
and restore-tests them, persists migration intent, applies the single approved
file once, verifies the complete schema/ledger/count delta, recreates only app/
worker/web from pinned images, health-checks, publishes release records durably,
and restores app availability/the SAME timer with email disabled. MySQL is never
recreated. No migration rollback or backup restore over production is invoked.

Optional `--prepare-only --approve-email-migration` deliberately leaves maintenance
and scheduler/worker/web paused for inspection. It releases the lock on exit;
use the combined --deploy path for the normal uninterrupted sequence. Explicit
activation after prepare-only is `activate-release.sh --apply --approve-email-migration`.

### 5. Validate after success

```bash
/opt/bunyan-deploy/scripts/activate-release.sh --check --approve-email-migration
/opt/bunyan-deploy/scripts/health-check.sh
systemctl is-active bunyan-scheduler.timer
```

Independently verify the running app/worker/web IDs and root release records,
the exact migration ledger row/two nullable columns, unchanged prior metadata,
safe host/container access logging, and business/authentication workflows. A
repeat combined command verifies the activated state without another migration,
backup or Compose recreation. Do not dump journal/config contents to a public log.
Do not use a real-email test here; automatic sending remains disabled.

## Failure, interrupted operations and code-only recovery

- Before any migration intent, backup/restore failure stops without DDL. Inspect
  the private journal/archive hashes. To explicitly restore baseline availability:

  ```bash
  /usr/bin/python3 -B /opt/bunyan-deploy/scripts/protected_migration.py abort-before-migration \
    --approval email-outbox-040ba280e6dd
  ```

  This requires exact absent columns/ledger and unchanged baseline schema, retains
  all records/backups and prevents automatic reuse of the consumed approval.
- After `migration_started`, never blindly retry DDL. Exact columns plus one
  correct ledger row can be reconciled read-only to prepared. Both absent, one
  column, wrong definitions, duplicate ledger, or columns without ledger STOP
  for DBA review. Abort-before-migration is forbidden after migration intent.
- A killed backup restore can leave only its NEW isolated restore container.
  Its ID is recorded in the journal when created. Independently inspect that ID
  and `bunyan.backup-restore` label before separately approving cleanup of that
  container/its anonymous volume. Never remove production containers/volumes.
- A surviving named migration container requires manual inspection; no automated
  retry or cleanup conceals an uncertain operation.
- If Compose/health/configuration verification fails, automatic recovery restores
  the approved baseline code, verifies it and updates release records consistently.
  A recovery failure records `recovery_required`, exits nonzero and leaves evidence.
- If the process dies during image/state publication, a repeat verifies actual
  approved images and live schema before repairing records/resuming. It does not
  blindly recreate containers. Mixed/unknown images require explicit recovery.

Explicit protected rollback, even after forward approval or backup freshness expires:

```bash
/opt/bunyan-deploy/scripts/activate-release.sh --check --rollback-email-migration
/opt/bunyan-deploy/scripts/activate-release.sh --apply --rollback-email-migration
# Equivalent explicit wrapper, with NO default release:
/opt/bunyan-deploy/scripts/rollback.sh a640f0e35e6d --apply --approve-email-migration
```

The exact baseline app/web images must remain available. The controller can validate
the database using a one-shot approved image when the active app is unavailable.
Both columns, the migration ledger, encrypted snapshots, timestamps and provider
IDs remain intact. No down(), migrate:rollback, DROP, ledger reset, or production
database restore is permitted. An already rolled-back repeat only verifies state;
forward reactivation requires a new reviewed recovery plan, never a silent retry.

Ordinary rollback now requires an explicit release and the exact recorded prior
immutable image pair, rejects migration-tree differences without this approval,
checks health/email disablement and publishes current/previous records only after
success. It no longer guesses stable-* tags or defaults to ceb2c693faa8. Legacy
mutable records therefore require separate review rather than an unsafe fallback.

## Remaining limits

- Production identity/configuration, available disk, actual image IDs and manual
  attestations are intentionally not invented. The commands capture/validate them.
- Native Linux, real Docker/systemd and the isolated restore path must be rehearsed
  before production use. Windows component tests do not establish those results.
- The original health script's php -v checks CLI PHP, not a standalone FPM ping;
  its HTTP Laravel /up plus metadata probe provide the relevant application check.
- Native root-owned sticky /tmp and /run/lock ancestors are accepted; protected
  leaf files/directories still reject symlinks, hardlinks and untrusted writes.
- Administrative/root/Docker-socket actors are inside the trust boundary. The
  deployment lock cannot prevent a privileged actor deliberately bypassing it.
- Keep keys stable and guard journals/config snapshots/backups. A whole-server
  restore is a separate incident procedure with deduplication reconciliation.
- Verify Cloudflare R2 backups/restore before important real data; enable email
  only after a separately approved controlled real-email test.
