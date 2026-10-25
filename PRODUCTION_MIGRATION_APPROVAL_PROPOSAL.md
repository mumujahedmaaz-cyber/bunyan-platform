# Protected email migration deployment: implementation for review

Status: implemented locally, **not installed or executed on production**. No
production deployment, production migration, secret change, or real email is authorized.

The complete operator procedure, installation commands, approval format, failure
reconciliation and code rollback are in [docker/deploy/README.md](docker/deploy/README.md).
The applicable patch against the supplied server scripts is
[PRODUCTION_EMAIL_MIGRATION_INTEGRATION.patch](PRODUCTION_EMAIL_MIGRATION_INTEGRATION.patch).
Its added helpers are maintained in `docker/deploy`; regenerate and check it with
`python3 -B tests/deployment/regenerate_patch.py --check`.

## Approval boundary

- Baseline: `a640f0e35e6d54e7af2a5b79a373c30bd8b8acd1`.
- Candidate: the final full SHA resolved from the actual clean deployment target,
  explicitly confirmed after the final merge/release exists.
- Sole allowed addition: `database/migrations/2026_10_25_002949_add_provider_request_snapshot_to_notification_deliveries_table.php`.
- Migration SHA-256: `85ea510df4562487ca22511395b4dfa060e7a40068c9099d76318a3ea08c96fc`.

Approval binds both complete migration manifests, these full Git identities,
immutable old/new app and web image IDs, actual image contents, protected server
scripts/configuration hashes, scheduler unit hashes, database identity and the
immutable MySQL restore image. A separate root-protected independent source approval
binds schema name, MySQL server UUID, exact container and image. Each backup
persists that verified source and trust-receipt hash. Missing or mismatched
source/backup receipts fail before DDL. Version-1 approvals are rejected.
All other migration changes still fail the
original guard. The operator must explicitly install the reviewed approval and
select the protected operation; ordinary activation does not acquire an exception.

One controller owns the existing deployment flock across quiescence, fresh
backups, isolated restore verification, migration and activation. It never calls
another locking deployment wrapper. Its private fsynced journal records intent
before irreversible work. Reconciliation inspects schema and migration ledger;
an interrupted or ambiguous DDL operation is never blindly rerun.

## Explicit temporary backup exception

The operator approved **local backups only for this one early pre-production
migration**. The approval requires the named, expiring
`email-outbox-snapshot-v2-local-only` exception and an additional explicit
`--approve-local-backup-exception` installation flag. Verified fresh database
and storage archives remain mandatory. The database archive must restore into
a new isolated MySQL container with no network, published ports, production
credentials or existing volumes; all table counts and migration records must
match the quiesced baseline. No NFS/CIFS or Cloudflare R2 integration is added.

These backups do not protect against loss or compromise of the server or disk.
**Verified Cloudflare R2 backups are a prerequisite before important real user
data is stored.** This exception cannot be reused for another migration/release.

## Recovery and validation limits

Code rollback retains the additive columns, migration ledger and encrypted
deduplication evidence. It validates actual release identities and images and
publishes release state only after health checks. `EMAIL_OUTBOX_ENABLED=false`
is required for deployment and rollback, including effective cached settings.
There is no automatic database rollback or backup restore.

The exact supplied scripts, Compose override and scheduler definitions are
fixtures. Native Linux flock/filesystem/process integration tests are separate
from controller tests with container/database doubles. Docker/MySQL/systemd
rehearsal and verification of the actual Ubuntu files, images, capacity and
permissions remain mandatory before installation/deployment. A Windows test
pass is not evidence that those checks passed.

The pre-existing `config/queue.php` after-commit change is outside this deployment
package and is left untouched; review it separately for a future application
commit. No mail sending should be enabled until a controlled real-email test
passes under separate authorization.
