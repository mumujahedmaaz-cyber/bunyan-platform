# Saddad deployment stopped before a journal

No production diagnosis or deployment was performed locally. The reported release
`1aa6db5cc388` is not sufficient to select baseline versus candidate: use the full
SHAs in the existing approval and protected current release record.

## Failure path and remaining candidates

`saddad_migration.main()` validates root/arguments, protected directories, the
deployment lock, approval and journal, then creates/validates the persistent
`/opt/bunyan-deploy/state/saddad-hybrid-ai-configuration` directory. `deploy()` calls
`ProtectedDeployment.prepare()` for a new journal. Its exact order is:

1. `validate()`: approval/expiry, bound files, configuration snapshot, effective
   Compose configuration, Git/image manifests/source, scheduler definition,
   current release, candidate/live probes, encryption keys and historical ledger.
2. Baseline release and container identities; absent Saddad schema; maintenance off.
3. Active scheduler, then `initial_preflight()`: direct execution of `preflight.sh`
   followed by another live maintenance probe.
4. Atomic, fsynced journal write of `quiescing`.
5. Only then: stop/drain scheduler, Docker process inspection, maintenance mode,
   drain worker/web, backups and restore verification, migration intent and DDL.

`check` shares most of step 1 and the initial release/schema/container checks,
but uses a fresh temporary configuration directory. It does not require an active
timer or maintenance off, execute initial preflight, or write a journal.

Consequently, likely differences before journal creation are stale snapshot bytes
(`configuration_snapshot_changed`), unsafe snapshot directory/file ownership,
permissions or symlinks, missing/unreadable files, snapshot creation failure,
maintenance/timer changes, direct preflight execution failure (executable bit,
interpreter, CRLF, timeout or different root environment), and a failed journal
write (space, inodes, read-only mount, permissions, exclusive-create collision or
fsync failure). Approval expiry, lock contention or any shared validation can also
change between check and deploy. A successful separate MySQL backup does not test
these paths, storage backup or isolated restore.

The reported `docker top ... -eo args` failure is a separate confirmed compatibility
defect: Docker needs the PID column. The fix is `-eo pid,args`, retaining the
existing scheduler/sender regex and failure behavior. In this code it cannot cause
a no-journal failure: it executes after durable `quiescing` and timer stop.
If the installed code has different ordering, first reconcile installed helper
versions. Do not infer a production root cause solely from this patch.

## Read-only Ubuntu diagnostic, before changing helpers

Run this one command on the production host. It imports the installed helpers;
does not invoke `main`, `deploy`, `prepare`, snapshot creation, container creation,
maintenance, backups or migrations; and prints no configuration/probe/process
contents. It takes the existing lock without creating a lock file. The installed,
reviewed `preflight.sh` must retain its read-only checks (Git, Compose config,
container inspection and HTTP health); this diagnostic executes it directly,
exactly as deployment does. It uses the existing read-only live database probe.

```bash
sudo /usr/bin/python3 -B - <<'PY'
import fcntl, os, sys
from pathlib import Path
sys.path.insert(0, '/opt/bunyan-deploy/scripts')
from approval_validation import Denied, Journal, decode, digest, require, secure_directory, secure_read
from deployment_runtime import APP, DEPLOY, LOCK, STATE
from saddad_approval import state, validate_approval
from saddad_runtime import APPROVAL_FILE, JOURNAL_FILE, SADDAD_BINDINGS, SaddadRuntime
stage = 'existing lock'
try:
    fd = os.open(LOCK, os.O_RDONLY | os.O_NOFOLLOW)
    fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
    stage = 'approval'
    approval = validate_approval(decode(secure_read(APPROVAL_FILE)), SADDAD_BINDINGS)
    stage = 'journal'
    require(Journal(JOURNAL_FILE, approval).phase == 'new', 'existing_journal_requires_review')
    config = STATE / 'saddad-hybrid-ai-configuration'
    runtime = SaddadRuntime(approval, config)
    stage = 'bindings'
    runtime.bind_files()
    stage = 'persistent configuration directory'
    secure_directory(config if config.exists() or config.is_symlink() else STATE)
    complete = True
    for name, source in {'compose.yaml': APP / 'compose.yaml',
                         '.env.production': APP / '.env.production',
                         '.env.mysql': APP / '.env.mysql',
                         'compose.release.yaml': DEPLOY / 'compose.release.yaml'}.items():
        stage = 'snapshot ' + name
        target = config / name
        if not (target.exists() or target.is_symlink()):
            complete = False
            print(stage + ': absent (would be created; not written here)')
            continue
        require(digest(secure_read(target)) == approval['bindings'][str(source)],
                'configuration_snapshot_changed')
        print(stage + ': matches')
    if complete:
        stage = 'effective persistent Compose configuration'
        runtime.configuration()
    stage = 'baseline release and containers'
    require(runtime.current()['release'] == approval['baseline'], 'preparation_requires_baseline_release')
    runtime.containers('baseline')
    stage = 'active scheduler'
    require(runtime.scheduler() is True, 'existing_scheduler_must_initially_be_active')
    stage = 'direct preflight and live maintenance probe'
    runtime.initial_preflight()
    stage = 'live Saddad schema'
    require(state(runtime.probe(running=True)) == 'absent', 'initial_state_not_clean')
    stage = 'journal filesystem capacity'
    secure_directory(STATE)
    fs = os.statvfs(STATE)
    print('state free bytes:', fs.f_bavail * fs.f_frsize, 'free inodes:', fs.f_favail)
    print('Read-only checks passed; journal write/fsync and transient failures remain unproven.')
except Denied as error:
    print(stage + ': ' + str(error))
    sys.exit(1)
except Exception as error:
    print(stage + ': ' + type(error).__name__ +
          (' errno=' + str(error.errno) if isinstance(error, OSError) else ''))
    sys.exit(1)
PY
```

A printed failure is evidence of the current blocker at that stage, not proof of
the historical exception. If everything passes, do not claim a root cause: this
read-only command cannot prove write/fsync success or reconstruct a past transient
failure. Candidate image/source checks remain covered by the existing `check`;
rerunning those would create temporary inspection/probe containers and is not part
of this read-only command. Do not print raw Docker inspection, environment files,
Compose config, probe JSON, trace locals or process arguments into shared logs.

## Shortest safe production repair and approval renewal

Keep email outbox and Saddad AI disabled. Do not run `abort-before-migration` for a
missing journal: that operation requires preparation evidence.

1. Run the diagnostic above against the unchanged installation. Resolve its actual
   finding. If it proves a stale snapshot and **no journal exists**, an authorized
   operator may move that exact configuration directory to a new root-private
   evidence location under the deployment lock; never edit its contents to match
   hashes. Preserve it for comparison. A fresh snapshot will be created on the
   next authorized deployment. Do not move snapshots if any preparation journal
   exists. Correct a permission/capacity problem only at its identified path; never
   recursively chmod deployment state or the checkout.
2. Stage a reviewed checkout of this fix outside `/opt/bunyan`, verify its full
   commit and tests, and retain the production checkout at the already-approved
   clean candidate. This helper-only fix does not require rebuilding application
   images or changing environment files, database records or scheduler units.
3. Under `/run/lock/bunyan-deploy.lock`, confirm no Saddad preparation journal and
   inspect any email deployment journal/approval: `deployment_runtime.py` is shared
   and changing it invalidates old email approval bindings too. Preserve the exact
   old helper pair with any approval/recovery evidence. If an email transition is
   unfinished, reconcile it before replacing the shared helper.
4. Back up the two installed helpers and the installed Saddad approval byte for
   byte in a unique root-only evidence directory. Install only the reviewed
   `deployment_runtime.py` and `saddad_migration.py`, root-owned mode 0600, using
   staged files and atomic replacement under the lock. Do not apply the generated
   full integration patch to an already-installed deployment.
5. **Do not edit the installed approval, its hashes, timestamps or attestations.**
   There is no automatic renewal or overwrite command. With no journal and an
   unchanged baseline/schema, the authorized approver must explicitly retire the
   old approval by moving it intact to the evidence directory under the same lock.
   This is a reviewed revocation/reapproval operation, not a hash repair. Keep the
   independent database-source receipt unchanged. Preserve/archive the persistent
   configuration snapshot too if stale; never discard evidence to bypass a guard.
6. Generate a new `approval-inputs` draft with the **same independently verified**
   full candidate SHA and four immutable image IDs, following `SADDAD_AI_LAUNCH.md`.
   Review the new helper bindings and all attestations independently; enter the
   real approver and fresh permitted approval/expiry times. Do not copy old
   attestations blindly. Install the separately reviewed draft through
   `install-approval --file ... --target FULL_CANDIDATE --confirm FULL_BASELINE:FULL_CANDIDATE`.
   If any prerequisite fails, stop; no deployment is authorized by merely replacing
   helpers. On interrupted renewal, retain the lock while reconciling the helper
   pair and approval; never run a mixed installation.
7. Only after renewed approval, run the operator-controlled commands below. The
   deployment creates its own fresh database/storage backups and restore proof.
   A prior standalone MySQL dump does not replace these gates.

```bash
sudo /usr/bin/python3 -B /opt/bunyan-deploy/scripts/saddad_migration.py check --approval saddad-hybrid-ai-v1
# Only if check passes and the operator is ready to deploy:
sudo /usr/bin/python3 -B /opt/bunyan-deploy/scripts/saddad_migration.py deploy --approval saddad-hybrid-ai-v1
sudo /usr/bin/python3 -B /opt/bunyan-deploy/scripts/saddad_migration.py check --approval saddad-hybrid-ai-v1
sudo /opt/bunyan-deploy/scripts/health-check.sh
```

Then verify the journal is `activated`, both Saddad migrations are `Ran`, maintenance
is off, timer active, app/worker/web healthy and AI remains disabled, using the
existing launch acceptance procedure. Preserve the email flag and existing
Telegram configuration. Do not start new AI services or enable sending as part of
this repair. Future Saddad failures now report fixed guard labels or exception
type/source location/errno without raw exception text; an `external_command_failed`
label still requires inspecting the failing infrastructure safely.
