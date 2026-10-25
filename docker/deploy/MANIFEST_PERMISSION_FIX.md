# Updating already-installed manifest helpers

This is an operator-reviewed helper update, not a deployment. Keep
`EMAIL_OUTBOX_ENABLED=false`. Do not migrate, activate a release, regenerate an
installed authorization, or alter existing images as part of this procedure.

## Cause and compatibility scope

Approval generation previously hashed Docker metadata while validation hashed Git
metadata. Git represents ordinary files as 100644; Docker COPY preserves build
context permissions, including 0664. Equal bytes therefore produced different
manifest hashes. The precise production checkout umask has not been inspected.

Git manifests are now canonical. Images are checked independently for exact paths
and SHA-256 bytes, immutable identities, and application source. Only the historical
baseline `a640f0e35e6d54e7af2a5b79a373c30bd8b8acd1` and existing candidate
`e283958cdd3605473f990af16171fa753cfd2c56` may contain 0664 in place of Git 0644.
This list is a permission compatibility rule, not candidate selection or approval.
Future releases require exact modes. Dockerfile normalizes migration files to 0644
and directories to 0755. Do not rebuild or retag the historical images.

Existing valid Git-based approvals remain valid in format; buggy Docker-based
manifest approvals are still rejected. Helper hashes also bind authorizations:
never edit a receipt to make new helpers appear approved.

## Preconditions

The operator reports only an independent database identity record and a draft;
there is no installed release approval or preparation journal. Verify this on the
server before changing helpers. If either exists, stop and review its bound helper
hashes and recovery state separately. Do not remove it to satisfy these checks.

Transfer a reviewed checkout of this fix to a private directory outside
`/opt/bunyan`. Verify its full commit SHA against the successful CI run. The
production checkout must remain clean main at the existing candidate e283958cdd36.
No environment files, database records, scheduler units or wrappers need updating.

## Minimal update commands

Run in one root Bash session. Replace the two explicit placeholders first; this
document deliberately does not embed a self-referential fix commit SHA.

```bash
set -Eeuo pipefail
umask 077
review=/root/REVIEWED_FIX_CHECKOUT
fix=REVIEWED_FULL_FIX_COMMIT_SHA
test "$(git -C "$review" rev-parse HEAD)" = "$fix"
test -z "$(git -C "$review" status --porcelain)"
exec 9>/run/lock/bunyan-deploy.lock
flock -n 9
scripts=/opt/bunyan-deploy/scripts
identity=/opt/bunyan-deploy/approvals/email-outbox-database-source.json
for record in /opt/bunyan-deploy/approvals/email-outbox-snapshot-v2.json \
              /opt/bunyan-deploy/state/email-outbox-preparation.json; do
    test ! -e "$record" && test ! -L "$record"
done
test "$(git -C /opt/bunyan rev-parse HEAD)" = e283958cdd3605473f990af16171fa753cfd2c56
test "$(git -C /opt/bunyan branch --show-current)" = main
test -z "$(git -C /opt/bunyan status --porcelain)"
source "$scripts/email-migration-approval.sh"
email_runtime_disabled
identity_hash=$(sha256sum "$identity")
snapshot=$(mktemp -d /opt/bunyan-deploy/helper-before-manifest-fix.XXXXXX)
helpers=(approval_validation.py deployment_runtime.py protected_migration.py)
for name in "${helpers[@]}"; do
    test -f "$scripts/$name" && test ! -L "$scripts/$name"
    expected=$(git -C /opt/bunyan show "e283958cdd3605473f990af16171fa753cfd2c56:docker/deploy/$name" | sha256sum)
    actual=$(sha256sum < "$scripts/$name")
    test "${expected%% *}" = "${actual%% *}"
    install -o root -g root -m 0600 "$scripts/$name" "$snapshot/$name"
    git -C "$review" show "$fix:docker/deploy/$name" > "$snapshot/$name.new"
done
# All old files verified and replacement bytes staged before any replacement.
for name in "${helpers[@]}"; do
    install -o root -g root -m 0600 "$snapshot/$name.new" "$scripts/.$name.new"
    mv -T "$scripts/.$name.new" "$scripts/$name"
done
sync -f "$scripts"
test "$(sha256sum "$identity")" = "$identity_hash"
email_runtime_disabled
printf 'Original helpers retained at %s\n' "$snapshot"
```

If interrupted during replacement, keep deployment stopped. Reacquire the same
lock and either finish installing all three reviewed files or restore all three
from the printed snapshot with install mode 0600 and sync. Do not run a mixture.
The lock blocks deployment/backup wrappers, not arbitrary root commands; operators
must not invoke helpers or modify receipts concurrently outside that lock.

Under the same lock, verify image contents without generating approval:

```bash
/usr/bin/python3 -B - <<'PY'
import sys
sys.path.insert(0, "/opt/bunyan-deploy/scripts")
from approval_validation import BASELINE, validate_image_manifest
from deployment_runtime import UbuntuRuntime, run
r = UbuntuRuntime({}, "/unused")
candidate = r.resolve_target("e283958cdd3605473f990af16171fa753cfd2c56")
hashes = r.approval_manifest_hashes(candidate)
for release, reference in ((BASELINE, "bunyan-app:release-a640f0e35e6d"),
                           (candidate, "bunyan-app:release-e283958cdd36")):
    image = run(["docker", "image", "inspect", "-f", "{{.Id}}", reference]).decode().strip()
    # Compare this identity with the independently reviewed immutable release ID.
    print(release, image)
    manifest = r.git_manifest(release)
    validate_image_manifest(r.image_manifest(image), manifest, release)
    r.verify_image_source(image, release)
    print("Verified migration files:", len(manifest))
print("Canonical Git manifest hashes:", hashes)
PY
```

Confirm the printed immutable IDs against the recorded baseline/running container
and reviewed candidate image IDs; tags alone are not approval. Expected file
counts are 40 and 41. A failure must be investigated, not bypassed. These commands
create only stopped temporary inspection containers and do not run application
code, migrations or emails. If baseline uses a different existing tag, use its
independently recorded immutable ID instead; never retag to manufacture a match.

Release FD 9 by exiting the session after validation. Archive the old draft as
unapproved evidence. Later, generate a fresh draft with the existing README
`approval-inputs` procedure against the actual selected production candidate and
review all bindings, immutable image IDs and local-backup exception anew. Preserve
the independent database identity record. No receipt is generated by this update.

The regenerated root integration patch is for a fresh installation against its
original script fixtures. Do not reapply it wholesale to already-patched scripts.
Future application builds should include the Dockerfile normalization through the
ordinary reviewed release process. Local backups, restore rehearsal, explicit
approval, scheduler draining and code-only rollback requirements remain unchanged.
