# Laravel to Go migration

This is a resumable engineering plan. Update the [checkpoint log](go-migration-log.md) after every verified step or blocker. Start each session by reading AGENTS.md, the latest log entry and git status. Keep the existing Laravel app, migrations and URLs authoritative during the pilot. Use only synthetic fixtures in the isolated Compose test profile. No operator rollout is part of the pilot.

**Continue with the [Go transition plan](go-transition-plan.md).** All HTTP routes are registered in the test profile. The 12g and 13j follow-ups are tracked under P08 and P09. Before any change of owner, resolve ambiguous payouts, establish the Cpay authentication protocol and verify replay protection for incoming game receipts under [P09](go-transition-plan.md). See the latest [journal entry](go-migration-log.md) for reproduction commands and remaining gaps.

See the [checkpoint log and deferred issues](go-migration-log.md#deferred-issues) and [route inventory](go-route-inventory.md). The project owner skipped the Laravel versus Go load comparison on 2026-12-15.

## Checkpoints

| ID | Deliverable | Evidence required to close |
| --- | --- | --- |
| 00 | Record the Laravel baseline and test inventory | Full guarded suite passes, revision and counts saved |
| 01 | PHP contract runner and isolated Go service | Laravel, Go and comparison modes on languages. Missing Go fails closed. Standard suite stays intact |
| 02 | Game list and detail | Existing PublicGamesTest passes against both implementations, including images, search, pagination and unknown slug. Add edge cases |
| 03 | Categories and publishers | Both list, detail and filtered game routes pass. Verify forward and backward cursors, hidden games and missing relations |
| 04 | Home and lobby settings | HomeTest passes with per-category SQL limits, settings and deterministic ordering on synthetic catalogs |
| 05 | Contract CI and pilot decision | CI workflow added and checks passed locally. Load comparison skipped by request. Proceed to 06 using contract tests |
| 06 | Remaining public reads and routing | Cover availability, bootstrap, banners, bonuses, footer and auth configuration. Exercise browser and Nuxt SSR routing, maintenance, CORS and a route-level rollback locally |
| 07 | Contract runner for writes | Independent disposable DB pairs per target, deterministic fixtures, mock providers, no outbound payment calls. Assert committed state, queued work and audit history. Never mirror live writes |
| 08 | Identity, tracking and player reads | Validate existing Sanctum tokens, OTP, OAuth, ownership, admin roles, geo and rate limits. Include denial tests and responsible gambling controls |
| 09 | Admin and catalog management | Move CRUD in groups with role checks, validation, encrypted settings, media and provider sync contracts. Preserve Laravel ownership of financial writes |
| 10 | Background jobs, rules and realtime | Verify queue handoff, retry and deduplication, after-commit delivery, ranks, scheduler, private channel access and Echo compatibility. Drain legacy workers before ownership changes |
| 11 | Ledger and dependent workflows | One transactional owner for each complete operation. Verify integer precision, wallet locks, uniqueness, concurrency, cash and bonus separation, audit and reconciliation |
| 12 | Payments, withdrawals and bonuses | Replay Cpay inbox, late confirmations, uncertain payouts and refunds against simulators. Reconcile before any retry. Verify bonus and rule outcomes |
| 13 | Gaming | Game launch, Slotegrator signatures, FX rounding, duplicate/out-of-order callbacks, rollback and projections. Simulate failures between both DB commits |
| 14 | Release and recovery rehearsal | Adapt signed image manifest, installation, probes, migrations, update locks, draining and backups. Test both Nuxt clients and recovery on disposable installations |
| 15 | Retire PHP runtime | Inventory all routes, workers, scheduled tasks, CLI and schema ownership. Require passing compatibility checks and a separately authorized rollout. Retain independent PHP tests |

## Current status

The test services register **222 of 222 method and path pairs**. The [generated inventory](go-route-inventory.md) records 95 read registrations and 127 in the write pilot. These counts describe the isolated pilot. Laravel still owns all production requests.

| Area | Verified locally | Open work |
| --- | --- | --- |
| 00–07 | Public reads, browser and SSR routing, rollback, CI configuration and isolated demo writes | No operator traffic or remote CI run. The owner skipped load comparison |
| 08 | Protected reads, tracking, token handoff, denial cases, player email and phone login, signed-in email verification, admin login, demo signup, OTP, revocation and simulated OAuth | Live OAuth transport, shared challenge and throttle storage, provider delivery and responsible gambling controls |
| 09 | Admin CRUD, wallet provisioning, catalog, ranks, settings, histories, rules, bonus definitions, currency mappings, simulated FX and provider requests, media and catalog cleanup | External storage, encrypted settings, real sync workers and shared limits |
| 10 | PHP database queue handoff, after-commit behavior, rule evaluation, tag outcomes, rank awards, replay, partial failure and private channel authorization | Unsupported rules, bonus outcomes, Redis workers, scheduler, presence and realtime delivery |
| 11 | Synthetic confirmed ledger postings in both wallet types, locks, retries, audit, concurrency and rollback | Complete posting lifecycle, reconciliation and downstream delivery |
| 12 | Bonus issue, queue and cancellation, deposit requests, address creation, withdrawal requests and decisions, Cpay inbox and settlement fixtures | Verify provider authentication, worker delivery and uncertain payouts before retry or refund |
| 13 | Player and admin bet reads, simulated public and signed-in launch, signed game callbacks, rollback, projection and partial commit recovery | Verify incoming retries, delayed rollbacks and live merchant behavior. P09 excludes historical review |
| 14 | Browser rollback, maintenance, restore of both synthetic databases, simulated update status and commands | Signed artifacts, dual-client update, upgrade and rollback on a disposable installation |
| 15 | Runtime route and middleware inventory and review of PHP workers, commands and schema duties | Production transfer and PHP retirement remain blocked |

See [deferred issues](go-migration-log.md#deferred-issues) for the diagnostic commands and decisions required before any affected handoff.

## Final route groups in the pilot

| Checkpoint | Pairs | Evidence and limits |
| --- | ---: | --- |
| 08o | 3 | OAuth redirect, callback and exchange use single-use synthetic provider profiles. Verify transport, challenge storage, rate limits and provider identity guarantees before handoff |
| 12c–12f | 8 | Two bonus commands, deposit address, deposit request, withdrawal creation, approval and rejection, and the Cpay webhook. Approved requests remain in a test queue |
| 13g–13i | 2 | Signed-in game launch and the Slotegrator webhook. Both use a local merchant fixture |

## OAuth comparison at 08o

Use [OAuthWriteTest](../apps/api/tests/Contracts/OAuthWriteTest.php) and [PlayerOAuthTest](../apps/api/tests/Feature/PlayerOAuthTest.php) with the existing isolated write runner. Keep PHP in charge of the generated provider configuration, compare redirections without following them and use only synthetic provider responses. Exclude state, credentials, exchange codes and bearer tokens from persisted comparison artifacts.

| Phase | PHP reference and Go checks |
| --- | --- |
| Redirect | Match configured active Google and Facebook providers, callback origin, intent, registration consent and geo checks. Retain the country and terms from the start. Verify 600-second state expiry. |
| Callback | Require the matching provider and single-use state before profile lookup. Replay, missing code and failed token or profile requests must leave no new player. Compare only verified redirect parameters. |
| Link | Use the unique provider and provider user ID pair in social_accounts. Test an existing player link, stale role, conflicting email and competing first registrations. Compare wallet order, selected currency, terms and auth events. |
| Exchange | Expire after 300 seconds. Recheck player role. Verify one issuance under concurrent submissions, failed persistence, PHP Sanctum acceptance and revocation. |

## Responsibility during the pilot

- The Go comparison server uses read-only connections to both synthetic databases. It handles all 18 public GETs, 14 player GETs and 63 protected admin GETs. Its authentication check does not update Sanctum usage metadata. Keep Laravel in charge of the real token lifecycle.
- The write pilot covers two player GETs that change rank progress, the admin sender GET that initializes settings, five Slotegrator GETs, the simulated update agent GET and two OAuth GETs. PHP issues tokens for read tests. The write pilot can issue synthetic tokens on its own database. PHP Sanctum checks their owner, protected access and revocation. The separate email verification fixture requires an existing token. Use a single owner for each challenge from issuance to consumption.
- Private channel comparison uses a public test vector and never connects to a socket server. Keep presence, money, live provider callbacks, encrypted settings and production workers on their existing paths. Track handoff conditions in the [journal](go-migration-log.md#deferred-issues).
- No production traffic, private keys or real provider credentials are needed. Do not treat passing examples as proof that all validation combinations, roles, delivery guarantees and failure modes are equivalent.

## Working rules

- For each slice, first run existing PHP assertions, add missing cases, implement the handler and run the same assertions against Go. Preserve behavior unless an intentional change has a separate test and decision record.
- For read-only routes, compare both responses on one committed fixture set. Check HTTP status, JSON type, ordered lists, absent versus null fields and pagination links. Do not ignore unexpected fields. Do not use shared fixtures for writes.
- Keep checks reproducible through scripts/test-safe.sh. Never point a test at a development or operator host. Record only sanitized counts, failing test names and commands. Keep credentials and payloads out of the log.
- Revert a read pilot by routing back to Laravel. Before a write cutover, pause new work, drain in-flight jobs, reconcile provider and database state and check schema compatibility. A reverse proxy switch cannot undo payouts or DB migrations.
- Each checkpoint ends with a log entry, exact reproduction commands, limitations and the next unfinished item. Do not mark planned or partially checked work as complete.

## Reproduce the read pilot

Follow the repository setup instructions for the test profile. The CI setup installs Composer dependencies inside api-test and provides an empty ignored apps/api/.env.testing. Never copy a development environment into that file. Use the default test database names for external comparisons. The test service has no host port.

Run these sequentially from the repository root. The first run may download the Go image and modules.

```bash
./scripts/test-safe.sh --target=laravel
./scripts/test-safe.sh --target=go
./scripts/test-safe.sh --target=both
./scripts/test-safe.sh --target=both --filter=PublicGamesTest
./scripts/test-safe.sh
docker compose -f docker-compose.yml -f docker-compose.override.yml --profile test run --rm --no-deps api-go-test sh -ec 'test -z "$(gofmt -l .)" && go test -mod=readonly ./... && go vet -mod=readonly ./...'
```

The target flag must come first. The laravel, go and both targets select the catalog-contract group, including protected reads. The routing and writes targets run separate suites. The default command runs the complete PHP suite. Never run these concurrently. The comparison mode reads the same committed synthetic rows twice and rebuilds the two disposable schemas before each case. Its duration includes fixture setup and migrations, so it is unsuitable as a latency measurement.

To add a read scenario, extend `Tests\CatalogTestCase`, put the PHPUnit group attribute for `catalog-contract` on the concrete class and use relative URLs with getJson. Explicitly allowlist protected paths in ReadContracts. For mixed PHP test classes, apply the group only to the selected methods and use contractRead for the migrated requests. Keep existing assertions. The [adapter](../apps/api/tests/Traits/ReadContracts.php) sends each selected GET to the test-only Go service. In comparison mode it also invokes the original Laravel kernel and compares each response. This scope excludes side effects and external calls.

| Public route suffix under /api/public | PHP test |
| --- | --- |
| languages | PublicLanguageTest |
| games, games/{slug} | PublicGamesTest |
| categories, categories/{slug}, categories/{slug}/games | PublicCategoryTest |
| publishers, publishers/{slug}, publishers/{slug}/games | PublicPublisherTest |
| home | HomeTest |
| countries, countries/supported, country-access | CountryBlockingTest |
| footer, auth/config | PublicSettingsTest |
| banners, bootstrap | PublicBannerTest, PublicBootstrapTest |
| bonuses | PublicBonusTest |

| Protected reads under /api | PHP test |
| --- | --- |
| player/currencies, wallets, balance, statement and admin/me | ProtectedReadsTest |
| player/wallets after OTP and OAuth registration | PlayerAuthTest, PlayerOAuthTest |
| player/payments, transactions, deposit and withdrawal request lists and details | PlayerPaymentsTest, PlayerTransactionTest |
| player/bonuses and wallet payment options | PlayerBonusTest, PlayerPaymentOptionTest |
| player/bets and bet detail with provider transactions | PlayerBetReadTest |
| admin/countries, languages and currencies, lists and details | AdminReferenceReadTest |
| admin/categories, publishers and games, lists and details | AdminCatalogReadTest |
| admin/ranks, list and detail | AdminRankReadTest |
| admin/settings/general, security, withdrawals and footer | AdminSettingsReadTest |
| admin/providers, list and detail with masked config | AdminProviderReadTest |
| admin/banners, banner-placements and attached banners | AdminBannerReadTest |
| admin/tags, user-tags, player tags, rules, rule-tag-outcomes and rule-executions | AdminRuleReadTest |
| admin/events and event types | AdminEventsTest |
| admin/players, wallets, ledger entries and player bonuses | AdminPlayersTagsFilterTest, AdminPlayerWalletLedgerTest, PlayerBonusTest |
| admin/transactions and withdrawal-requests, lists and details | AdminTransactionsTest, AdminWithdrawalRequestsTest |
| admin/bets and bet detail across both databases | PlayerBetReadTest |
| admin/bonuses, list and detail | AdminBonusTest |
| admin/currency-routes and providers/cpay/currencies | AdminCpayRouteTest, AdminCpayCurrencyTest |
| admin/providers local GamingDBX and Slotegrator catalogs and sync histories | AdminSyncHistoryTest |
| admin/settings/exchange-rates from the local cache | AdminExchangeRateSettingsTest |

Run `./scripts/test-safe.sh --target=routing` to build the Nuxt and Chromium test image and check SSR, CORS preflight, restricted-country rendering, per-route rollback and maintenance. The test router has no host port and stops at the end. Only a blocked country response normalizes its per-request incident identifier after validating the format. No other JSON fields are skipped. Private response differences are reported by digest.

## Reproduce the write pilot

Run `./scripts/test-safe.sh --target=writes` from the repository root. The wrapper creates two isolated Compose projects, each with a main and a Slotegrator test database, an internal network and a local provider simulator. It runs the same PHP scenarios against Laravel and the test-only Go command in turn. It compares field digests, including failed session state, provider retry counts, linked incidents, events and queue and broadcast intents. No real merchant account is required. Never point either target at a real provider or a shared database.

To repeat a subset on both targets, use a single PHPUnit filter such as `./scripts/test-safe.sh --target=writes --filter='Admin(Bonus|CurrencyRoute)WriteTest'`. An empty selection fails the run.


| Writes and stateful GETs | PHP comparison |
| --- | --- |
| broadcasting/auth private channels only, JSON and form inputs | BroadcastWriteTest |
| public/sessions and player/sessions with a local simulator | SessionWriteTest |
| player/oauth redirect, callback and exchange | OAuthWriteTest |
| Bonus issuance and cancellation, deposit address, payment requests, withdrawal decisions and hooks/cpay | FinancialWriteTest |
| hooks/slotegrator signed forms, nonces, balance, bet, win, refund, rollback and interrupted projection | SlotHookWriteTest |
| internal/frontend-tracking/bootstrap | TrackingWriteTest |
| player/me and player/ranks/me | ProfileWriteTest |
| player/email-verification request and verify with a simulated mailbox | PlayerEmailWriteTest |
| player/auth start, resend and verify for email and phone | PlayerPasswordlessWriteTest |
| admin login, demo registration, verification and resend | AdminAuthWriteTest |
| admin/countries create, update and delete | AdminCountryWriteTest |
| admin/languages create, update, switch default and delete | AdminLanguageWriteTest |
| admin/currencies and wallet provisioning | AdminCurrencyWriteTest |
| player/wallets/{wallet}/select | WalletSelectionWriteTest |
| admin/categories, publishers and games, relations and primary image selection | AdminCategoryWriteTest, AdminPublisherWriteTest, AdminGameWriteTest |
| admin/ranks with player XP preservation | AdminRankWriteTest |
| admin/settings/general and security with audit and delivery intents | AdminSettingsWriteTest |
| admin/settings/email-sender read, initialize and update without sending mail | AdminMailSenderWriteTest |
| admin/banner-placements, attachment, schedules and reorder | AdminPlacementWriteTest |
| admin/banners create, edit, activate, deactivate and soft delete | AdminBannerWriteTest |
| admin/settings/footer sections and links, localized targets and reorder | AdminFooterWriteTest |
| admin/tags and manual player assignments | AdminTagWriteTest |
| admin/rules with nested conditions and restore | AdminRuleWriteTest |
| admin/bonuses definitions, deactivation and restore | AdminBonusWriteTest |
| admin/currency-routes local currency mappings | AdminCurrencyRouteWriteTest |
| admin/providers metadata and local dummy or tracking configuration | AdminProviderWriteTest |
| admin/providers Slotegrator starts and cancellations plus GamingDBX cancellation | AdminSyncWriteTest |
| Manual exchange rate refresh | AdminRatesWriteTest |
| Slotegrator limits, lists, validation status and start | AdminSlotToolsWriteTest |
| Cpay currency refresh and route cache | AdminCpayRefreshWriteTest |
| GamingDBX manifest and catalog sync start | AdminGamingDbxWriteTest |
| Scoped catalog cleanup with fake storage | AdminCatalogClearWriteTest |
| Media presign and completion with fake storage | AdminMediaWriteTest |
| Update agent status and simulated commands | AdminUpdateWriteTest |
| admin/settings/withdrawals threshold and manual approval flag only | AdminThresholdWriteTest |
| Test-only projection of an existing Slotegrator transaction, XP and recovery | BetProjectionWriteTest |
| Test-only import of closed Laravel bets, timeout closures, delayed delivery and replay | LegacyProjectionWriteTest |
| Test-only delivery of a committed event ID to the rules engine | RuleDeliveryWriteTest |
| Test-only ledger fixture ID, no payment API | LedgerWriteTest |

The Go pilot returns 409 on changes to currency precision after wallet creation. Laravel does not have this guard. Decide how to handle existing balances before switching owners. Go provisions wallets inside the currency transaction while Laravel provisions after it. Provider reads project only known scalar configuration fields. Unknown extensions are omitted. Only manual dummy and tracking configuration are exercised for provider writes. Changes to unsupported providers return 409. No payout execution, credential updates or external file writes are enabled.

Run `./scripts/test-safe.sh --target=writes --filter='Player(Passwordless|Email)WriteTest|AdminAuthWriteTest'` to repeat the identity comparison. The write pilot requires the disposable tables created by the PHP contracts. It keeps challenges separate from Laravel's cache and verifies simulated delivery using a sealed mailbox. The tests cover single use, rollback and concurrency. Keep the same implementation for the whole flow. Do not share these fixtures or route live login traffic to the pilot.

PHP owns the generated encrypted GamingDBX credential. Go checks its binding and uses a short-lived simulator ticket. Media, prices, mail and updates are local fixtures. The Go test command uses golang.org/x/crypto for bcrypt checks and the sealed test mailbox. It has no access to the private mailbox key, real storage or an installer.

The Slotegrator connection defaults to read-only. Sync commands, the signed webhook and the projection adapter opt into writes. The projection uses a test-only source link on the main connection. On failure after the first commit, retry the same transaction ID to repair the secondary pointer. Stop on a 409 and reconcile the records. Never replay a payment or modify balances to repair a projection.

Cpay receipts commit before processing. A signed fixture token binds a ciphertext digest to a synthetic merchant key. The Laravel parser alone cannot establish the production verification policy. The game callback keeps a request and result with the main posting and writes the secondary status and projection intent in a second database. Retry an interrupted write using the same signed payload and a fresh nonce. A conflicting amount or owner must never trigger a second posting. The tables named contract_* exist only in the disposable schemas.

Each case runs on fresh schemas and checks committed state. The runner compares normalized digests, including failed attempts. It stops both projects on exit. The test delivery tables represent pending work. They do not establish that a worker or browser received it.

## Recovery and inventory checks

Run these sequentially from the repository root. The test wrapper checks both connections before preparing new fixtures. The recovery test streams two logical dumps to a networkless, disposable PostgreSQL container. No dump is written to the workspace. It checks ledger continuity, audit events, a closed bet, its provider pointer and the single XP award after restoration. Writers must be stopped during the snapshots. This does not test a rolling production migration.

```bash
./scripts/test-safe.sh --target=recovery
./scripts/test-safe.sh --target=inventory | diff -u docs/go-route-inventory.md -
```

Regenerate the [route report](go-route-inventory.md) after adding a verified route. Inspect changes before accepting an updated baseline. HEAD is implicit and PUT and PATCH are counted individually. The report lists registrations, including handlers with partial support. The Laravel middleware column is generated from route and group declarations. Check controller authorization, global middleware, rate limiting and callback verification separately. Keep the behavioral contracts as the acceptance criterion.

```bash
./scripts/test-safe.sh --target=inventory > docs/go-route-inventory.md
```
