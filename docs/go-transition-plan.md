# Go API transition plan

2026-12-16 · **P01–P12 decisions recorded · Local standalone and switch checks passed · Release verification open**

The [pilot inventory](go-route-inventory.md) covers 222 HTTP method and path pairs, with 95 read registrations and 127 registrations in the write pilot. Some GETs change state. Laravel owns live traffic. The [first plan](go-migration.md) and [journal](go-migration-log.md) retain the test evidence and known differences. The requested load comparison stays excluded.

**Implementation status** — The [runtime guide](go-runtime.md) describes the single Go image, isolated installation, recovery and local switch. The [journal](go-migration-log.md) separates verified tests from unresolved work. All 222 normalized route pairs are registered. The managed release remains on Laravel.

## P01 · Agreed architecture B · Full Go

**Decision** — Go owns the complete production backend. The target release must install, run, upgrade and recover without PHP. Keep Laravel and the PHP tests in the isolated reference environment for contract comparisons.

| Responsibility | Target owner | Acceptance evidence |
| --- | --- | --- |
| HTTP API and authentication | Go | Both clients pass the agreed API and access checks |
| Jobs, rules, scheduler and operational commands | Go | Go jobs survive retries and schedules run once |
| WebSocket and private channels | Go | Both clients authorize, reconnect and receive events without Reverb |
| Database and settings migrations | Go | Initialize both empty databases and record Go schema versions |
| Installation, updates and recovery | Go release tooling | Operator workflows succeed with no PHP image, interpreter or Artisan command |

**Scope** — P12 is mandatory. P03 defines the service layout, P10 covers clean installations and P11 defines automatic first launch. Existing Laravel installations remain untouched.

## P02 · Agreed policy B · API compatibility and documented fixes

**Decision** — Keep the existing URLs, HTTP methods, request formats, status codes and JSON shapes for supported client flows. Preserve the player and admin clients and the two-database PostgreSQL architecture. P10 provisions new databases. Correct demonstrated defects and security issues in Go. Record and test every deliberate change to observable behavior.

**Verification** — Use the PHP contract suite to compare responses, authorization, committed data, ledger entries, events and queued work. For a deliberate difference, record the Laravel behavior, the Go expectation, the reason, the client impact and a regression test in the [journal](go-migration-log.md). Keep shared assertions for unaffected behavior. Verify both clients can handle new errors.

**Example** — An identical withdrawal retry returns the original result. Reusing the same key with a different destination returns HTTP 409 in Go and must leave the original request and ledger intact. See [FinancialWriteTest](../apps/api/tests/Contracts/FinancialWriteTest.php).

**Remaining evidence** — Review each [route group](go-route-inventory.md) for positive and denial cases. Track reserved payment keys, currency precision changes and late payout outcomes individually. The policy decision leaves the resolution of specific outstanding financial and access issues open. An unresolved issue blocks acceptance of the affected operation.

## P03 · Agreed architecture B · Modular monolith

**Decision** — Ship one Docker image containing one Go binary named `casino`. Keep one codebase with modules for authentication, players, administration, catalog, games, payments, ledger, bonuses, rules, providers, realtime and shared infrastructure. Retain PostgreSQL and Redis. Scale the API, workers and WebSocket processes independently using the same release image.

| Command | Responsibility |
| --- | --- |
| `casino api` | Serve reads and commands in one HTTP process. Use separate PostgreSQL pools and roles for reads and writes. Choose the pool by actual side effects, including stateful GETs. |
| `casino worker` | Consume queued jobs and handle retries. |
| `casino scheduler` | Run scheduled commands and preserve overlap locks. |
| `casino websocket` | Serve realtime connections, authorize subscriptions and deliver events. |
| `casino migrate` | Run schema and settings migrations as an explicit one-off operation. |

**Implementation scope** — Reuse tested Go logic. Keep simulator endpoints, fixtures and test database guards in the pilot. Identify replacements for dependencies such as `contract_deliveries` and `contract_game_receipts`. Define per-process configuration, permissions, request IDs, redacted logs, readiness, timeouts, graceful shutdown and per-route error metrics.

**Acceptance** — Demonstrate the HTTP process in a disposable installation without fixture tables or test endpoints. Verify that missing configuration prevents startup and that read credentials cannot write. Verify worker, scheduler and WebSocket behavior at P06 and migration behavior at P10. P12 validates all five commands from the same image.

## P04 · Agreed strategy C · Switch both clients between complete backends locally

**Decision** — Run Laravel and the standalone Go API side by side in an isolated environment. Use one nginx configuration switch to route the entire player and admin API to the selected backend, including Nuxt server-side requests. Keep client code, URLs and hostnames unchanged. Laravel remains the reference. Production traffic stays untouched.

**Isolation** — Give each backend its own main and Slotegrator test databases seeded with equivalent synthetic fixtures. Isolate queues, caches and provider simulators. Send each request to one backend only. Disable automatic fallback and retries across backends. Run the same scenarios independently and compare results through the PHP contracts. Use separate test sessions for each backend. Verify forced reauthentication separately at P05.

**Rehearsal** — Run the two clients against Laravel, drain in-flight requests, switch to Go and repeat. Check route ownership, Nuxt SSR, browser CORS, error responses, cache headers, availability and country restrictions. Include authenticated reads and representative writes for both clients. Switch back to Laravel and verify that the original fixture state is intact. A routing reversal leaves each backend's committed writes in its own databases.

**Acceptance** — Both clients complete the agreed scenarios in each mode without client changes, mixed routing or duplicate writes. Redacted logs and independent database checks identify the executing backend. Record missing dependencies against P05–P09. P11 covers first launch and recovery for a new Go installation.

## P05 · Agreed policy C · Require fresh login for both roles

**Decision** — Require fresh login for every player and administrator. A clean Go installation starts with its own accounts and authentication state. It accepts no Laravel sessions, Sanctum tokens, pending OTPs or OAuth codes from another installation. Preserve the client-facing token format and login API.

**Implementation proposal** — Use PostgreSQL for users and token records, Redis for short-lived login challenges and shared throttles, and Go for issuance, validation, usage tracking, role checks and revocation. Keep throttling in force across instances and close authenticated WebSocket connections on revocation. Verify trusted proxy handling, country blocks, self-exclusion and deposit limits. Validate provider flows with approved sandbox fixtures.

**Acceptance** — Rehearse on isolated data. Confirm both roles receive HTTP 401 with old tokens, both clients return to login, old challenges fail, and new logins work. Exercise concurrent exchange, token expiry, role changes, logout and private channel reauthorization across instances. Rehearse rollback and restore with stale sessions present. Verify that restoring the Go installation does not revive revoked credentials. Leave Laravel sessions on separate installations untouched.

## P06 · Agreed architecture B · PostgreSQL outbox and Redis Streams

**Decision** — Keep durable work in PostgreSQL. Deliver jobs to Go workers through Redis Streams. Use PostgreSQL and Redis dedicated to the Go installation and the `casino worker` command from P03.

**Proposed delivery and recovery**

1. Commit each business change and its outbox record in the same PostgreSQL transaction on the originating database. Assign a stable event ID and a versioned payload. Track consumers separately when one event has several effects.
2. Publish committed records to Redis Streams. Retain enough PostgreSQL state to republish incomplete work after a Redis outage or stream loss. Publication alone does not establish completion.
3. Use consumer groups and expect redelivery. For database effects, commit the effect and its deduplication record together before acknowledging the message. Recover abandoned deliveries, bound retries with backoff and retain failed jobs for review.
4. Isolate financial work from ordinary jobs. Apply P08.1 to withdrawal submission results. Redelivery of a job must never resubmit a terminal withdrawal. A worker crash is a separate recovery case from an exhausted provider request.
5. Preserve scheduler locks, rule execution and private broadcasts. Expose backlog age, failures and retry counts to authorized administrators without exposing payloads.

**Isolation** — Create dedicated queues and consumer groups for the new installation. Leave all Laravel queues, pending jobs and consumers on their original installation.

**Acceptance** — Test rollback, Redis downtime and loss, duplicate delivery, crashes before and after commit, worker failure before acknowledgement and a lost provider response. Verify one business effect per operation, no work from rolled-back changes, no missing Go jobs and no duplicate payout. Exercise scheduler overlap protection and private channel authorization and delivery through the Go WebSocket service.

## P07 · Agreed sequence B · PostgreSQL operations first, then external integrations

**Decision** — Complete the internal database work across all seven groups before connecting the external services. Use the same client contracts in both phases. P05 governs access, P06 governs job delivery, P08 covers money and bonuses, and P09 covers game settlement.

| Group | Phase 1 · PostgreSQL and internal logic | Phase 2 · External integrations |
| --- | --- | --- |
| 07.1 Catalog | Games, categories, publishers, provider records, tags and ordering | Verify the catalog against imported records from 07.4 |
| 07.2 Players | Profiles, preferences, wallet ownership and selection | Verify flows that depend on identity and notification services |
| 07.3 Media | Metadata, object ownership, upload state and primary image selection | Connect storage, signed uploads, completion checks and orphan cleanup |
| 07.4 Provider sync | Import synthetic pages, track progress, cancellation and repeat imports | Connect GamingDBX and Slotegrator catalog feeds separately |
| 07.5 Settings | Validate settings, permissions and encrypted values with synthetic keys | Check configuration binding, key rotation and update commands in isolation |
| 07.6 Delivery | Record notification intents, deduplication keys and delivery state | Connect email, SMS and notification transports individually |
| 07.7 Automation | Rule evaluation, ranks, XP and achievement records | Verify queued effects and realtime notifications through the P06 workers |

**Phase 1 acceptance** — Compare PHP and Go responses, permissions, committed state and outbox records on isolated fixtures. Exercise player and admin flows with external calls disabled. Keep simulated effects distinguishable from delivered work. Record every failing scenario and its next action in the journal.

**Phase 2 acceptance** — Replace one simulated transport at a time in an approved test environment. Test success, denial, timeout, retry, cancellation where supported and recovery after interruption. Check both clients against committed results and verify that retries do not duplicate uploads, notifications, sync runs or awards. Keep any unverified integration open.

## P08 · Settle ledger, bonus and payment rules

### P08.1 · Agreed withdrawal failure and refund policy

**Decision** — Preserve the existing withdrawal states. No new status or scheduled provider polling. Apply the following rules to a debited withdrawal that has no final settlement.

| Outcome | Local result | Ledger effect |
| --- | --- | --- |
| No response after the client's configured attempts | `failed` | Immediately refund once |
| Provider rejects the withdrawal | `failed` | Immediately refund once |
| Provider accepts the request for processing | `processing` | Retain the debit |
| Provider confirms settlement | `confirmed` | Retain the debit |

**Implementation requirements** — Serialize decisions on the withdrawal row. The worker and webhook share one stable refund key per withdrawal. Check for an existing refund before posting any credit. Commit failure, ledger refund and audit together. A repeated failure, repeated job or late failure after confirmation must never issue an additional credit. Verify concurrent execution and both delivery orders on synthetic data.

**Residual risk** — A lost response can coexist with external settlement. A shared key prevents duplicate local refunds but cannot prevent an external payout and a local refund. The [12b diagnostic](../apps/api/tests/Contracts/WithdrawalOutcomeTest.php) injects a lost response and late receipts. It does not establish how Cpay behaves. Preserve conflicting receipts for audit and keep late confirmation after a refund in the [journal](go-migration-log.md#deferred-issues). No automatic compensating debit is authorized.

### P08.2 · Agreed policy B · One approval threshold in the default currency

**Decision** — Keep one withdrawal approval threshold in the casino's default currency. When manual approval is enabled, compare each new withdrawal against that threshold at request creation. Amounts at or above the threshold require manual approval. Smaller amounts qualify for automatic approval under this rule. Preserve the existing disabled setting.

- For the same currency, compare minor units directly. No exchange rate is needed.
- For different currencies, convert the requested amount to the default currency for the approval decision only. If no usable rate is available, require manual approval. Keep the debit, payout and any refund in the original wallet currency and amount.
- Pin the rate and approval decision at creation. Reuse the saved decision on an idempotent retry even if rates or settings have changed. Keep the recorded decision through restarts.

**Implementation proposal** — Use exact decimal or rational arithmetic with both currency precisions. Store the currency pair, quote timestamp, rate, threshold, equivalent amount and reason for the decision in server-controlled [withdrawal metadata](../apps/api/app/Models/WithdrawalRequest.php). Record the missing-rate reason when applicable. Preserve these fields through subsequent status changes.

**Acceptance** — Test below, equal and above the threshold, differing precisions, same-currency requests with no quote, missing or invalid rates, disabled manual approval and retries after a quote change. Document the intentional difference from the [Laravel comparison](../apps/api/app/Services/Withdrawals/WithdrawalService.php) and verify that the ledger amount is unchanged.

### P08.3 · Agreed policy · Latest available rate without an age limit

**Decision** — For a withdrawal in a different currency, use the latest available rate for the approval comparison at request creation. A quote remains eligible regardless of its age. If no usable rate exists, P08.2 requires manual approval when the threshold check is enabled. Keep the original rate and decision on retries. The wallet and payout amounts remain in the requested currency.

**Compatibility** — Follow the [Laravel lookup](../apps/api/app/Services/ExchangeRateService.php) for direct and inverse pairs. Select the most recent direct quote at or before creation, using the highest record ID to break timestamp ties. Use the inverse pair when no direct quote exists. Keep the existing [hourly schedule](../apps/api/routes/console.php) unchanged. No expiry setting is required.

**Acceptance** — Test an older quote after a missed sync, newer quotes for unrelated pairs, direct and inverse rates, no quote, and a retry after the next sync. Verify that age alone never triggers manual approval.

**Remaining P08 work** — Verify Cpay authentication and key rotation independently of the synthetic token. Rehearse durable inbox processing, bonus queues, address reuse, approval and the actual worker handoff in isolation. Reconcile requests, payments, ledger entries, balances, refunds and audit records. Demonstrate worker crash recovery and document conflicting outcomes. No direct balance corrections.

## P09 · Prevent duplicate bets and XP on new deliveries

**Decision** — Leave existing bets, ranks and XP unchanged. Exclude retrospective duplicate searches, discrepancy reports, corrections and XP recalculation from the transition. No historical cleanup is required for release.

**Implementation scope** — For incoming events, record authenticated receipts and their source links. Protect each ledger effect, bet projection and XP award against redelivery. A delayed or retried event may reference a previously processed Go transaction. Check its specific reference before acting and hold ambiguous cases without creating a new bet or award. Keep in-flight jobs covered by P06.

**Acceptance** — On disposable fixtures, verify that a retry after either database commit completes missing work without duplicating a posting, bet or award. Cover delayed refunds, rollbacks, different currencies, conflicting amounts and a retry referencing an already completed bet. Confirm that existing records stay unchanged on replay.

## P10 · Agreed option A · Clean Go installations only

**Decision** — Support a fresh installation on empty main and Slotegrator databases with isolated Redis state. Exclude in-place Laravel upgrades and imports of users, balances, settings, catalog, sessions, queues and transaction history. Leave existing Laravel installations and their traffic untouched. P04 remains an isolated comparison exercise. Future Go release updates are a separate concern.

**Proposed installation checks** — Verify the signed release, validate the target databases, run `casino migrate`, initialize required reference data and settings, provision the first administrator and start the Go processes with both clients. Stop on an unrelated populated database. Never truncate, overwrite or silently reuse existing data.

**Acceptance** — Rehearse on disposable infrastructure without PHP. Verify bootstrap, fresh login, permissions, a synthetic transaction, queued work and a restart without duplicate seed records. Restore a backup of this Go installation into a separate test environment and verify both databases. Document how to resume an interrupted installation safely.

## P11 · Agreed option A · Automatic opening after a successful installation

**Decision** — Open the player site automatically when the P10 clean installation succeeds. No administrator activation, manual maintenance toggle or separate configuration checklist is required for first launch. Existing access controls and provider availability rules still apply.

**Acceptance** — On a disposable installation, verify that the player client can reach the public API immediately after setup without an admin action. Test interrupted setup and failed startup checks. An incomplete installation must stay closed until setup succeeds. A later restart must respect an operator's explicit maintenance setting.

**Recovery** — Rehearse how to stop new operations while preserving in-flight work and incoming settlements. After writes begin, preserve both databases, reconcile in-flight operations and verify recovery before reopening. Never route a new Go installation to an unrelated Laravel database. The first-launch policy applies to an installed release. Publication and deployment remain separate decisions.

## P12 · Agreed option C · Continuous integration and release checks

**Decision** — Run fast checks on every pull request. Run the full suite as well when infrastructure changes and before every release. Keep the PHP reference runner in CI, isolated from the Go candidate and its runtime images.

| Trigger | Planned checks |
| --- | --- |
| Every pull request | Go formatting, unit tests and vet, route inventory comparison, focused PHP compatibility tests and relevant client tests |
| Infrastructure changes | All fast checks plus the complete acceptance suite below. Include image builds, Compose, proxy and worker configuration, database migrations, installation, backup and recovery scripts and changes to the workflows that run these checks |
| Every release candidate | Run the complete suite against the candidate images before publication, regardless of earlier pull request results. Record the revision, image digests and results. A failed or missing required check blocks publication |

**Full acceptance suite**

1. Run the guarded PHP reference suite and compare reads, writes, validation, authorization and committed effects. Check the [route inventory](go-route-inventory.md) for all 222 current pairs and verify behavior independently of registration.
2. Install the candidate on empty, isolated PostgreSQL databases with dedicated Redis state. Run Go migrations and verify automatic first launch. Inspect the runtime images, commands, health checks and recovery scripts for PHP dependencies. Keep PHP, Laravel and Reverb out of the installation.
3. Exercise the player and admin clients, browser and SSR routing, access controls, private WebSocket channels, Go workers, [scheduled and console duties](../apps/api/routes/console.php) and all five P03 commands.
4. Verify synthetic payments, game callbacks, duplicate delivery, interrupted work and recovery. Restart services, restore both databases in isolation and check balances, audit records, pending jobs and XP. Keep the load comparison excluded.

**Current evidence** — The [contract workflow](../.github/workflows/catalog-contracts.yml) now runs fast checks on each pull request and adds the full suite for infrastructure changes and release calls. The [release workflow](../.github/workflows/publish-release.yml) requires this workflow before publication. Hosted CI and signed Go release verification remain open. Local verification is recorded in the [journal](go-migration-log.md).

## Decision record

| Step | Discussion | Decision | Evidence or next action |
| --- | --- | --- | --- |
| P01 | Agreed 2026-12-16 | B · Full Go backend, PHP retained for reference tests | Mandatory P12 verification before release |
| P02 | Agreed 2026-12-16 | B · Preserve API compatibility and fix demonstrated defects | Document and test intentional differences per route |
| P03 | Agreed 2026-12-16 | B · Modular monolith, one image and five command modes | Separate read and write pools within the API process |
| P04 | Agreed 2026-12-16 | C · Parallel local backends, both clients switch together through nginx | Demonstrate isolation, full API routing and reversal |
| P05 | Agreed 2026-12-16 | C · Fresh login for all players and administrators | Test revocation, challenge restart and rollback for both roles |
| P06 | Agreed 2026-12-16 | B · PostgreSQL outbox, Redis Streams and Go workers | Rehearse recovery, deduplication and queue isolation |
| P07 | Agreed 2026-12-16 | B · Complete internal PostgreSQL operations before connecting external services | Verify both phases across seven groups |
| P08.1 | Agreed 2026-12-16 | No response or rejection leads to failure and one immediate refund. No extra status or polling | Verify one refund across worker and webhook |
| P08.2 | Agreed 2026-12-16 | B · One default-currency threshold with conversion at creation | Preserve the decision on retry and require manual approval when a needed rate is unavailable |
| P08.3 | Agreed 2026-12-16 | Latest available rate without expiry | Verify missed sync and missing quote separately |
| P09 | Agreed 2026-12-16 | Preserve existing history and exclude retrospective review | Verify replay protection for incoming events |
| P10 | Agreed 2026-12-16 | A · Clean Go installation only | Test empty databases, startup and recovery without a Laravel import |
| P11 | Agreed 2026-12-16 | A · Open automatically after a successful clean installation | Verify first launch, interrupted setup and maintenance on restart |
| P12 | Agreed 2026-12-16 | C · Fast checks on every pull request, full suite for infrastructure changes and before each release | Verify the candidate installation, restart and restore without PHP |

Add a row for each subsequent decision. Link the relevant journal entry when implementation begins. Use the existing [guarded test commands](go-migration.md#reproduce-the-write-pilot) and record results per group. Keep secrets, live payloads and personal data out of both documents.
