# Saddad public assistant launch handoff

## Hybrid router extension â€” disabled until live verification

Priority is **Gemini â†’ Groq â†’ OpenRouter free â†’ Ollama**. Each request reserves the highest-priority eligible provider with remaining capacity. Simultaneous requests use that same provider up to its configured concurrency; there is no round-robin or speculative parallel fan-out. Every new reservation starts from the top, including after a lower-priority failure when an earlier cooldown has expired. An already running successful request is not cancelled or duplicated when a preferred provider recovers.

One additive migration, `2026_10_26_113102_create_saddad_ai_providers_table.php`, creates four fixed provider-state rows. All four rows are locked in stable order before admission. They contain quota counters, response-derived rate-limit hints, cooldowns and short-lived UUID leases; **no API keys, prompts, Telegram IDs or student data**. All workers must use the same MySQL database. Do not clear/reset these rows during a quota period or rotate credentials to evade limits. Use dedicated project/organization/account credentials: Gemini quotas are project-wide, Groq limits are organization-wide, and OpenRouter free limits are account-wide. Other applications sharing those accounts can consume quota Saddad cannot see until a provider response reports it.

The existing global queue/admission limits remain: three queued/running jobs, six admissions/minute globally, six questions/hour per user, bounded ingress and cached/deduplicated public answers. Provider reservations also enforce a hard global ceiling of three active/uncertain attempts, including manual probes. Three dedicated AI worker replicas enable actual cloud concurrency; ordinary bot workers are unchanged. Ollama keeps its database-cache mutex and server-side single parallel request. Its cooldown never blocks healthy cloud providers.

Provider attempts are sequential within one question, at most once per provider and at most four total. Each cloud HTTP attempt has a five-second timeout; Ollama receives the remaining portion of a **30-second total routing budget**. No HTTP retry, sleep, hidden paid fallback or quota-probing API call occurs. Cached source selection avoids all providers. Missing credentials, invalid/paid model choices, unconfirmed billing safety, exhausted quota, active leases or cooldowns cause a provider to be skipped. If all are busy, the existing Arabic overload response is used; provider failures retain the Arabic failure fallback.

Request and token budgets are reserved before HTTP and never refunded, including rejected/failed calls. Token reservations use a conservative UTF-8 byte bound for the prompt plus output/template overhead rather than optimistic token estimation. Per-minute limits use sliding 60-second reservation histories, avoiding boundary bursts; provider response hints can restrict them further. Gemini's daily window resets at midnight `America/Los_Angeles`, including DST. Groq/OpenRouter daily budgets use sliding 24-hour reservation histories because no common daily reset assumption is safe; histories are bounded by their request ceilings. Ollama's local-only daily safety budget resets at UTC midnight. Configure budgets at or below the actual account's limits; the defaults are conservative local ceilings, not promises about a provider's current free allocation.

Response handling:

- `429`: fall through immediately to the next eligible provider. Honor numeric/HTTP-date `Retry-After`; Gemini protobuf `RetryInfo.retryDelay` and daily `QuotaFailure`; Groq request/day and token/minute duration headers; OpenRouter epoch-second/millisecond resets. ISO timestamps are also accepted by the reset parser. Explicit daily exhaustion overrides a short retry hint.
- Successful Groq quota headers reduce remaining shared capacity, including other in-flight reservations. Out-of-order responses cannot increase a still-active known allowance. OpenRouter successful responses often omit quota headers; local budgets still apply.
- Missing/unparseable 429 reset: 60-second cooldown, with local budgets still enforced. A remaining count without a reset gets a conservative day/request or minute/token reset. No account-status GET is issued automatically.
- `401/402/403/404`: skip that provider for 24 hours and try the next one; never upgrade a model/account or buy credit. Other HTTP/invalid-output failures use a 60-second cooldown. Provider logs include only the fixed provider name.
- Network timeout/worker death: retain an active lease for 180 seconds. Ambiguous calls count toward the global bound until expiry; if three such calls exist, even local fallback is rejected rather than starting a fourth uncertain request. Local ambiguous outcomes also retain the existing Ollama mutex. Quota consumption is not erased when leases expire.

Only the same approved public question/context is sent to each provider. The router projects sources onto `id`, `title`, `text`, `url`; private student/dashboard fields and credentials cannot enter the source payload. All endpoints are fixed, HTTPS for clouds and the existing private Ollama URL locally, with proxies/redirects disabled. All providers only select source IDs; Arabic output is still rendered from approved original text.

### Cloud configuration and cost boundary

Keep `SADDAD_AI_ENABLED=false` while configuring/testing. All cloud providers are also disabled by default. Keys belong in server secrets/environment, never source control, queue payloads or knowledge documents.

```dotenv
SADDAD_AI_ENABLED=false
SADDAD_GEMINI_ENABLED=false
SADDAD_GEMINI_API_KEY=
SADDAD_GEMINI_NONBILLABLE_CONFIRMED=false
SADDAD_GEMINI_PRIORITY=10
SADDAD_GROQ_ENABLED=false
SADDAD_GROQ_API_KEY=
SADDAD_GROQ_NONBILLABLE_CONFIRMED=false
SADDAD_GROQ_PRIORITY=20
SADDAD_OPENROUTER_ENABLED=false
SADDAD_OPENROUTER_API_KEY=
SADDAD_OPENROUTER_MODEL=
SADDAD_OPENROUTER_PRIORITY=30
```

Lower priority numbers run first among clouds; Ollama is always last regardless of priority settings. Gemini is restricted to `gemini-2.5-flash-lite`; Groq to `llama-3.1-8b-instant`. OpenRouter requires an explicitly verified `vendor/model:free` ID; blank, automatic routers, paid IDs and fallback model lists are rejected. OpenRouter requests include `provider.max_price` of zero for prompt/completion/request/image and `allow_fallbacks=false`.

**Gemini and Groq have no per-request â€œfree onlyâ€‌ billing flag.** Their same model IDs can be billed when used with a paid account. The application therefore requires dedicated **non-billable** credentials and explicit `NONBILLABLE_CONFIRMED=true` before either is eligible. Verify Gemini's project has no billing attached and Groq's organization remains on its free plan with no paid spend path. Never set confirmation merely because a model advertises a free tier. OpenRouter should use a dedicated account with no auto-top-up/BYOK paid credentials. The code prevents paid model routing, but cannot guarantee zero charges if an operator changes upstream billing after verification; if non-billable accounts cannot be guaranteed, keep Gemini/Groq disabled and use zero-price OpenRouter/local only. This boundary is explicit, not an application-level claim that local counters control upstream billing.

Optional local ceilings per cloud provider (prefix `SADDAD_GEMINI_`, `SADDAD_GROQ_`, `SADDAD_OPENROUTER_`):

| Setting | Gemini default | Groq default | OpenRouter default |
| --- | --- | --- | --- |
| `CONCURRENCY` | 2 | 2 | 2 |
| `RPM` | 2 | 10 | 10 |
| `RPD` | 20 | 100 | 40 |
| `TPM` | 6000 | 6000 | 6000 |
| `TPD` | 50000 | 10000 | 50000 |

Concurrency is clamped to three globally and one for Ollama. Lower these limits to the provider console's actual allowance and reserve headroom if the account is shared. Do not raise global queue/admission limits simply because cloud capacity exists. Verify any changed/retired model via a reviewed code/configuration change rather than silently substituting another model.

Official references used for integration: [Gemini rate limits and Pacific daily reset](https://ai.google.dev/gemini-api/docs/rate-limits), [Gemini pricing/free-tier distinction](https://ai.google.dev/gemini-api/docs/pricing), [Groq rate-limit header semantics](https://console.groq.com/docs/rate-limits), [Groq OpenAI-compatible API](https://console.groq.com/docs/openai), [OpenRouter quota/reset behavior](https://openrouter.ai/docs/api/reference/limits), [OpenRouter zero maximum price routing](https://openrouter.ai/docs/guides/routing/provider-selection#max-price). Limits/model availability can change; review the dedicated accounts before activation.

### Hybrid release order

Deploy the approved application with AI disabled through the protected Saddad procedure below. It applies both reviewed migrations under the deployment lock and verifies the new tables and existing data. Provider credentials, bounded probes, Compose adoption and AI workers belong to the later activation step after this disabled release passes verification.

### Additional hybrid acceptance checks

- [ ] Verify non-billable Google/Groq account state and the exact OpenRouter `:free` model/zero-price routing before adding keys.
- [ ] Two overlapping public questions use Gemini concurrently; a third uses the next provider only when Gemini's configured capacity is full. Global active reservations never exceed three.
- [ ] Simulate/exhaust a provider's quota in a test environment: 429 causes one bounded fallback, cooldown stops repeated calls, and higher priority resumes after reset while lower providers remain in service.
- [ ] Compare Groq request/day and token/minute reset headers, Gemini Pacific-midnight/DST reset, and a missing-header case against sanitized local state.
- [ ] Disable/unreach each provider in turn; reach local final fallback when capacity allows. Multiple ambiguous timeouts must reject new work rather than exceed the global ceiling.
- [ ] Confirm cloud request bodies contain identical public sources and no student/account/enrollment data. Verify keys are absent from logs, DB state, queued jobs and returned Telegram text.
- [ ] Repeat the original student onboarding, `/home`, invitations, public menus and registration journeys with every AI provider unavailable.
- [ ] Record real Arabic source selection, cold/warm latency, three-worker RAM, Ollama CPU/RAM and actual free-tier behavior. Live cloud/Ollama/Telegram tests were not performed during implementation.

## Implemented behavior

- Visitor menu: about Bunyan, published bootcamps/workshops, current registration windows and official links, Ask Saddad.
- Existing onboarding tokens, `/home`, stage/points information, invitations, group admission and help remain in the existing integration. Visitors do not see the student invitation button.
- `/ask ط³ط¤ط§ظ„` or plain text while AI is enabled asks Saddad. Empty `/ask` explains how to ask without personal data.
- Registration, dates, admission requirements and certificates bypass inference. The response shows authoritative current run dates/status and links to each public page for requirements, learning outcomes and certificate terms; it explicitly declines to confirm unpublished terms. It never treats a date in a knowledge document as current availability.
- Other questions retrieve small excerpts from approved public knowledge and published program descriptions/content. The selected provider chooses relevant source IDs. Laravel renders the original approved Arabic excerpts and their sources. Model-generated prose, URLs and facts are never trusted or displayed. This deliberately extractive release prevents invented promises or deadlines; it is not a general chatbot.
- No student record, enrollment, conversation history or home-dashboard payload enters the prompt. Only the bounded question and public source fields are sent. Obvious personal identifiers, secret/token-shaped strings, prompt-injection phrases and common off-topic questions are rejected first. Users must still be told not to type personal information.
- No AI tools, command execution, SQL generation, URL fetching or attachments from visitors. Cloud access is restricted to the explicitly enabled free configurations described above; local Ollama remains the final fallback.

## Knowledge management workflow

Open **ظ…ط¹ط±ظپط© ط³ط¯ط§ط¯ ط§ظ„ط¹ط§ظ…ط©** in the admin sidebar (`/admin/saddad/knowledge`). Access uses the existing active-admin middleware and `approve-knowledge-base` permission: super admin, program manager, mentor or documentation staff.

1. Copy verified public Arabic text from Bunyan's official materials. Provide its title and an HTTPS source URL on the configured Bunyan host.
2. Paste up to 6000 characters or upload a UTF-8 `.txt`/`.md` excerpt up to 24 KB. For PDFs/office documents, extract and review their text first, then paste/upload the approved text. There is no remote downloader, PDF parser or OCR in this lightweight release.
3. Split large documents into focused questions/topics. Avoid student data and mutable deadlines. Save to review; saving never publishes automatically.
4. Read the text/source, then explicitly approve for public publication. Only approved public items reviewed within 180 days qualify. Student/staff-only, draft, archived, stale, unpublished-program and draft-run knowledge is excluded.
5. Editing immediately removes public approval, increments the version number and requires reapproval. Archive to stop retrieval. Renew review after verifying the source again.

Published catalog content is available automatically. Current run data is read fresh from MySQL; AI answer caching never freezes registration status. Retrieval examines at most the latest 100 qualifying knowledge items and 30 published programs, scores Arabic-normalized terms, and supplies at most three 600-character excerpts. Maintain this small launch corpus; expand indexed retrieval deliberately if it outgrows those limits. The program menu is a bounded summary of up to eight recent runs; the official catalog remains the complete list.

Authenticated JSON clients can use the same session/CSRF protections:

| Action | Route |
| --- | --- |
| Paginated list | `GET /admin/saddad/knowledge` with `Accept: application/json` |
| Create review draft | `POST /admin/saddad/knowledge` |
| Edit and reset approval | `PATCH /admin/saddad/knowledge/{id}` |
| Archive | `DELETE /admin/saddad/knowledge/{id}` |
| Approve/renew review | Existing `POST /admin/knowledge-base/{id}/approve`, `visibility_scope=public_bot_and_web` |

Create/update fields: `question_or_title`, `answer_markdown` (or multipart `document`), `source_reference_url`. The public workflow intentionally does not accept arbitrary publication, ownership or approval fields.

## Resource and failure boundaries

| Protection | Launch setting |
| --- | --- |
| Local inference mutex | Database-cache lock, one Ollama owner, 180 seconds |
| Shared provider admission | Four locked MySQL state rows, at most three active/uncertain attempts globally |
| Ollama parallelism/models | One request, one loaded model |
| Ollama internal waiting queue | One request maximum |
| Laravel AI queue | `database`, queue `saddad-ai`, maximum 3 jobs including reserved work |
| Atomic admission | Singleton MySQL row locked through queue insert on the same DB transaction; enqueue before commit |
| AI admission | 6/minute globally, 6/hour per Telegram identity |
| Ingress for AI text | 30/minute globally, at most 30 pending/processing inbound updates before accepting more AI text |
| Input/context/output | 350 question characters; three bounded public excerpts; 2048 context tokens; 80 output tokens; at most two rendered excerpts |
| HTTP | 2-second connect, 5 seconds per cloud attempt, 30-second route total including local fallback, no redirects/proxies/retries |
| Worker | One attempt, 40-second timeout, 128 MB PHP worker limit |
| Queue wait | 90 seconds; expired work returns Arabic fallback without inference |
| Response cache | Source selection only, 10 minutes, keyed by normalized question and actual public context |
| Duplicate work | Pending-question guard for 150 seconds; per-source execution guard for 24 hours |
| Failure isolation | Provider-specific cooldowns; ambiguous timeout retains its capacity lease, plus the local mutex for Ollama |
| Cache retention | Existing scheduler prunes at most 1000 expired Saddad keys per minute; other application cache entries remain untouched |

The three dedicated AI workers never handle ordinary bot work. They share database capacity reservations; only local inference uses the single-request cache lock. Ollama's own one-request setting remains necessary even if a client dies after sending a request. Do not send ad hoc inference traffic to the container or clear its locks while requests are running.

At inference capacity, accepted requests receive an Arabic overload reply. At the earlier abuse/backlog ceiling, excess AI updates are acknowledged to Telegram and dropped without adding replies or jobs; this intentionally avoids an amplification queue. Ordinary commands continue through the existing bot path. These application bounds supplement host/network protection; they do not constitute protection against unlimited transport-level traffic to the webhook.

The database queue must use the application's default MySQL connection, standard `jobs` table, and `retry_after > 40` (existing default 90). An incompatible queue configuration fails closed. Database cache is selected explicitly for shared locks/quotas even if the application's default cache is different. Keep its connection shared by all app/worker containers. No global `config/queue.php` change is required or included: AI jobs explicitly use `beforeCommit()` to insert inside the admission transaction, and Telegram wakeups explicitly use `afterCommit()`. Unrelated local queue-setting edits remain outside this change.

## Required configuration

Keep existing Telegram settings and scheduler. Add to `.env.production` and Compose interpolation:

```dotenv
SADDAD_AI_ENABLED=false
SADDAD_OLLAMA_URL=http://saddad-ai:11434
SADDAD_OLLAMA_IMAGE=REPLACE_WITH_VERIFIED_PINNED_OLLAMA_IMAGE
SADDAD_OLLAMA_VOLUME=REPLACE_WITH_EXISTING_NAMED_MODEL_VOLUME
BUNYAN_APP_IMAGE=REPLACE_WITH_REVIEWED_NEW_APPLICATION_IMAGE
```

The last three values are installation-specific, not literal image/volume names to copy. Record the actual container image and `/root/.ollama` mount before making changes. Reuse the existing model volume; do not pull models during request handling. For a bind mount rather than a named volume, adapt the overlay's mount to that exact existing path after reviewing it. Do not create an empty replacement and assume the model is available.

`compose.saddad.yaml` merges with the existing Compose project **bunyan** and its `backend` network (Docker name `bunyan_backend`). Its service/alias and volume/network declaration persist across recreation. It publishes **no Ollama ports**. Ollama has a 3 GB memory limit, 2 CPU limit, one model, one parallel request and an internal queue limit of one. Each of the three worker replicas has 256 MB/0.5 CPU limits. Preserve the actual production app/web image override when merging Compose files.

The supplied Ollama version `0.40.11` has not been verified against the running container. Do not silently replace it with another version. Native thinking control was introduced in Ollama's [thinking API announcement](https://ollama.com/blog/thinking); verify actual behavior rather than assuming support from a reported version. `bunyan:saddad-check --probe` performs one real bounded `/api/chat` request with `think=false`, refuses thinking/non-JSON/incomplete output, and uses the same inference lock. A failure blocks activation and needs investigation or a separately reviewed pinned upgrade.

## PR #5: protected production deployment

The ordinary `activate-release.sh` migration guard remains unchanged. The Saddad profile uses the same protected lock, root-only receipt and journal, bound configuration, exact Git and image manifests, trusted database identity, verified database/storage backups, isolated backup restore, maintenance/drain, activation checks and code-only rollback. The email profile and its existing approval ID remain available. Installing changed shared helpers changes their binding hashes; finish any in-progress email approval before installing this update and retain protected copies of prior helper bytes and receipts for recovery.

The approved migration set is exactly:

| File | Committed SHA-256 |
| --- | --- |
| `database/migrations/2026_10_26_105554_create_saddad_ai_gate_table.php` | `e79e49094f5989a2beba91ab943db986f54fdbf3596e1f1b88bf7df52ceb8211` |
| `database/migrations/2026_10_26_113102_create_saddad_ai_providers_table.php` | `2b84940ec810360d916c773c699fbb677d9171e1c2319967b53acbb085bc7c39` |

Both are additive. A partial application halts for manual reconciliation and never retries DDL automatically. Code rollback retains the tables, seed rows, ledger and existing data. Do not run `migrate:rollback`, `migrate:fresh`, remove volumes or prune images. A baseline with either Saddad migration already applied needs a separately reviewed transition; this profile accepts exactly both additions.

### Operator sequence on Ubuntu (not executed here)

Run as root on the reviewed production host **after PR #5 is merged**. Confirm that the existing trusted database-source receipt still matches the actual MySQL service; its independent approval process is in `docker/deploy/README.md` if absent. Keep `SADDAD_AI_ENABLED=false` in `.env.production` and effective app/worker configuration before generating the approval. Configure no provider keys or workers yet. The existing release and storage volumes stay in place. The `build-release.sh` command is the site's existing reviewed builder; capture immutable image IDs after it finishes.

```bash
sudo -i
umask 077
cd /opt/bunyan
test "$(git branch --show-current)" = main
test -z "$(git status --porcelain)"
git fetch origin
git merge --ff-only origin/main
candidate=$(git rev-parse --verify 'HEAD^{commit}')
sha256sum --check <<'HASHES'
e79e49094f5989a2beba91ab943db986f54fdbf3596e1f1b88bf7df52ceb8211  database/migrations/2026_10_26_105554_create_saddad_ai_gate_table.php
2b84940ec810360d916c773c699fbb677d9171e1c2319967b53acbb085bc7c39  database/migrations/2026_10_26_113102_create_saddad_ai_providers_table.php
HASHES
/opt/bunyan-deploy/scripts/build-release.sh
```

Review the final commit, the active release record, the two-file migration diff, the production AI flag and the installed helper changes. Install only the reviewed controller files into the existing root-owned scripts directory. Keep the previous versions in a root-only recovery copy; never change an existing approval receipt or journal to match new code.

```bash
cd /opt/bunyan
install -d -o root -g root -m 0700 /root/bunyan-deploy-before-saddad
cp -a /opt/bunyan-deploy/scripts/deployment_runtime.py /opt/bunyan-deploy/scripts/protected_migration.py /opt/bunyan-deploy/scripts/backup_database.py /root/bunyan-deploy-before-saddad/
install -o root -g root -m 0600 docker/deploy/deployment_runtime.py docker/deploy/protected_migration.py docker/deploy/backup_database.py docker/deploy/saddad_approval.py docker/deploy/saddad_runtime.py docker/deploy/saddad_migration.py docker/deploy/saddad_probe.php /opt/bunyan-deploy/scripts/
install -o root -g root -m 0700 docker/deploy/saddad-backup-db.sh /opt/bunyan-deploy/scripts/saddad-backup-db.sh
baseline_app=$(docker inspect -f '{{.Image}}' bunyan-app-1)
baseline_web=$(docker inspect -f '{{.Image}}' bunyan-web-1)
short=$(git rev-parse --short=12 "$candidate")
candidate_app=$(docker image inspect -f '{{.Id}}' "bunyan-app:release-$short")
candidate_web=$(docker image inspect -f '{{.Id}}' "bunyan-web:release-$short")
/usr/bin/python3 -B /opt/bunyan-deploy/scripts/saddad_migration.py approval-inputs --approval saddad-hybrid-ai-v1 --target "$candidate" --baseline-app "$baseline_app" --baseline-web "$baseline_web" --candidate-app "$candidate_app" --candidate-web "$candidate_web" > /root/saddad-approval.review.json
chmod 0600 /root/saddad-approval.review.json
```

`approval-inputs` emits an **unapproved draft** after checking the clean `main` target, current release, exact Git migration tree, candidate image source, live database identity and disabled AI. An independent authorized operator must inspect the private JSON and supporting evidence, enter their actual `approved_by`, current UTC `approved_at` and `expires_at` (at most 24 hours later), set the matching backup-policy approver, and set each of `capacity_verified`, `recovery_keys_verified`, `backup_policy_reviewed` and `ai_disabled_confirmed` to `true` only when verified. The draft's `REVIEW_REQUIRED` and `false` values are intentional. Do not auto-fill them. There is no email local-backup exception in this Saddad approval; fresh database and storage backups plus isolated restore are mandatory.

Once the human-approved JSON is saved, install and use that exact receipt. `baseline` below is the full 40-character value read from the reviewed JSON, matching the protected current release; never use a guessed or PR-head value.

```bash
baseline=$(git rev-parse --verify "$(sed -n 's/^RELEASE=//p' /opt/bunyan-deploy/releases/current.env)^{commit}")
/usr/bin/python3 -B /opt/bunyan-deploy/scripts/saddad_migration.py install-approval --approval saddad-hybrid-ai-v1 --file /root/saddad-approval.review.json --target "$candidate" --confirm "$baseline:$candidate"
/usr/bin/python3 -B /opt/bunyan-deploy/scripts/saddad_migration.py check --approval saddad-hybrid-ai-v1
/usr/bin/python3 -B /opt/bunyan-deploy/scripts/saddad_migration.py deploy --approval saddad-hybrid-ai-v1
/usr/bin/python3 -B /opt/bunyan-deploy/scripts/saddad_migration.py check --approval saddad-hybrid-ai-v1
/opt/bunyan-deploy/scripts/health-check.sh
docker exec --user www-data --workdir /var/www/html bunyan-app-1 php artisan migrate:status --no-interaction
docker exec --user www-data --workdir /var/www/html bunyan-app-1 php artisan config:show saddad.ai_enabled
```

`check` and `deploy` revalidate the receipt, release/image provenance, current database and disabled AI. The controller's private probe verifies both table definitions, five seed rows, two ledger additions and preservation of existing tables and rows. Both migrations must show `Ran`; effective `saddad.ai_enabled` must be `false`. Do not start `saddad-worker` or probe cloud providers as part of this deployment. Existing bot commands and learner journeys should then be checked using the Telegram acceptance list below.

If deployment stops **before** `migration_started`, inspect the private journal and run `abort-before-migration` after resolving its stated condition. If `migration_started` is recorded, never delete the journal or rerun migrations blindly; reconcile the actual tables and ledger first. If candidate activation fails after a verified schema change, the controller attempts a code-only rollback. For an explicit code rollback, run:

```bash
/usr/bin/python3 -B /opt/bunyan-deploy/scripts/saddad_migration.py rollback --approval saddad-hybrid-ai-v1
/usr/bin/python3 -B /opt/bunyan-deploy/scripts/saddad_migration.py check-rollback --approval saddad-hybrid-ai-v1
```

Rollback keeps both new tables and all existing data and volumes. An expired forward approval cannot prevent exact code recovery. The stopped standalone Ollama container and its model volume are not touched by this disabled application release.

## Later AI activation (separate from the disabled production release)

Once the disabled release is verified, use the provider configuration and test-account acceptance checks in this guide. Keep `SADDAD_AI_ENABLED=false` while configuring dedicated nonbillable accounts and running explicit, bounded provider probes. Cloud configuration flags may then be enabled individually for those probes; they do not authorize public AI activation. No provider is verified by the mocked tests.

Adopting the existing standalone Ollama container into Compose is a separate reviewed service change, unnecessary for installing the two tables or the disabled application. Before adoption, record its immutable image, model mount, private network and port bindings. Reuse that exact existing external volume or reviewed bind mount; retain the stopped original container for recovery. Do not create a replacement model volume, remove volumes, pull an unreviewed image, publish 11434, or start AI workers during the disabled release. Use the persistent `compose.saddad.yaml` overlay only after reviewing the merged configuration against the actual installation.

After provider probes and Telegram acceptance pass, approve public activation, refresh effective app/worker configuration through the normal release process, and start the three bounded Saddad workers using the reviewed image and overlay. Recheck the one-at-a-time Ollama limit, private endpoint and absence of published ports. For recovery, disable the master flag, stop only Saddad workers through the approved service workflow, and retain both additive tables and all existing volumes. Ordinary Telegram workers continue independently.

## Automated verification and remaining live checks

Tests use the guarded disposable MySQL database `bunyan_audit_disposable_testing` and mocked HTTP. They cover the public/student bot paths, time boundaries, unpublished content exclusion, public knowledge scope/review expiry, document ingestion, publication/edit/archive/authorization, queue bounds, duplicate/cache behavior, two-worker lock exclusion, per-user/global quotas, overload, stale jobs, HTTP errors, malformed/unknown source responses, timeouts, cooldown and readiness behavior. New router tests cover simultaneous priority reservations, real competing MySQL connections, provider rollover/recovery, daily/token quotas, header formats/missing headers, source projection, cost guards and scoped probes. No live cloud or paid API request is used.

Run:

```bash
php artisan test --compact tests/Feature/SaddadAiRouterTest.php tests/Feature/SaddadProviderConcurrencyTest.php tests/Feature/SaddadPublicAssistantTest.php tests/Feature/SaddadTelegramIntegrationTest.php tests/Feature/BootcampStreakBuddyAndBotTest.php tests/Feature/StaffAuthorizationAndEligibilityTest.php tests/Feature/AdminDashboardAndFormVersioningTest.php
php vendor/bin/pint --dirty --format agent
git diff --check
```

Actual results and any unverified live/UI items are recorded in the final handoff. Mocked model responses do not establish real Arabic source-selection quality, actual 10-second latency, memory use or compatibility of the installed Ollama. No production deployment, live Telegram message or real Ollama call was made during implementation.

Original local-only verification passed **85 tests / 623 assertions**. The hybrid extension's final results are recorded below. Docker is not installed in this execution environment, so a real Compose merge/container start was not verified. The extension does not change the existing Arabic web/Telegram interfaces. Original HTTP tests rendered the knowledge page and exercised its workflows. A local browser previously reached the login form, but the disposable shared database subsequently showed missing tables and conflicting migration state. A separate browser database could not be created because the local MySQL user lacked permission. Full authenticated visual/responsive QA remains **not verified**. The temporary server was stopped; the fixed test account was no longer present when cleanup checked it. No changes were made to database permissions.

**Hybrid final verification:** all seven affected suites passed **122 tests / 763 assertions** using mocked provider HTTP and the guarded disposable MySQL database. The contention test uses a genuinely separate MySQL connection and verifies provider row-lock exclusion before admitting the next worker. Targeted Pint formatting passed, `git diff --check` passed, and the Compose YAML parsed with three AI replicas and no Ollama host port. No production configuration/deployment or live cloud/Ollama/Telegram request was made. No dependencies or unrelated application files were changed for the hybrid extension. Keep all AI/cloud enable flags false until the live account/billing/model/latency/acceptance checks pass.

**GitHub preparation verification:** after rebasing onto `origin/main` (`b2dfac7`), the same seven suites plus `AdmissionNotificationWorkflowTest` passed **146 tests / 927 assertions**, with the original database queue `after_commit=false` default. The existing protected-deployment suite passed **27 tests**. A read-only check of actual Git migration manifests confirmed exactly two added migrations, no edits to historical migrations, and rejection by the current email-only protected validator. `config/queue.php`, unrelated Resend edits, `New Text Document.txt` and `SADDAD_TELEGRAM_BOT_AUDIT.md` are excluded from the Saddad commit.

**Protected Saddad deployment verification:** the 12 focused Saddad deployment tests and 27 original email controller tests pass. The complete deployment suite passes **68 tests on Windows**, with eight Linux-only native tests skipped. The four focused Saddad Laravel suites pass **100 tests / 560 assertions**. The generated review patch matches the helper sources, the new PHP probe lints, and all deployment shell files pass Bash syntax checking. Native Linux locking/fsync and real MySQL/Docker rehearsal remain CI/operator checks; these local results do not claim a live deployment. No approval receipt was produced or installed here.

`UI_UX_BRIEF.md` also flags apparently experimental published records (`65115ط°ط°`, `292+2+`) for content-owner review. This implementation preserves publication decisions and does not silently delete or hide those records. Review the actual public catalog before launch; it is authoritative input to Saddad.

## Real Telegram acceptance checklist (test bot and disposable learner first)

- [ ] Unlinked visitor: `/start`, `/about`, all public buttons and `/help` read naturally in Arabic; no student invitation button or private details appear.
- [ ] `/programs`: compare open/closed/future/expired runs with MySQL and official pages; hide draft runs and unpublished programs; follow each displayed registration link.
- [ ] Ask about deadlines, requirements and certificates: receive current published dates and official detail links, with no invented claims.
- [ ] Ask a documented learning/outcomes question: receive short acknowledgment followed by the correct Arabic approved excerpt and source. Record cold/warm response time and host/container RAM.
- [ ] Ask an undocumented question and obvious off-topic/injection/personal-data questions: receive the appropriate Arabic refusal/unknown response; confirm no inference request for rejected input.
- [ ] Ask the same normalized question from two accounts while pending: only one job/inference. Ask again after completion: cache hit. Edit/unpublish/archive its source: stale answer is no longer used.
- [ ] From four accounts ask four distinct supported questions quickly: at most three admitted jobs including running work; fourth gets overload. Verify one inference at a time and sixth/minute, sixth/hour boundaries.
- [ ] Burst more than 30 AI updates across accounts: inbound work stays bounded; excess updates are dropped as documented. `/home`, `/programs`, `/invite`, onboarding and application links remain usable.
- [ ] Stop Ollama in the test environment: Arabic fallback and cooldown, no retry storm. Restore it and verify recovery after cooldown. Exercise an actual timeout and expired queue wait.
- [ ] Stop/restart the AI worker: bounded queued requests, stale-request fallback; no AI work on the ordinary queue. Restart/recreate Ollama using Compose: network alias/model volume remain available and 11434 remains unpublished.
- [ ] Accepted learner: original single-use onboarding link, replay/expired/invalid link handling, `/home` enrollment/stage/points, authorized `/invite`, group join admission and denial for another account all still work.
- [ ] Confirm HTTP request logs contain no student names, email, enrollment/stage data, invite URLs or tokens in prompts. Keep verbose Ollama request logging disabled.
- [ ] Admin knowledge page at desktop/tablet/mobile: keyboard navigation, labels, empty state, validation, file upload, edit/reset approval, publish/archive, permission denial and success messages. Verify no student/staff-only text appears in public answers.
