# Go migration checkpoint log

[Current guide](go-runtime.md) · [Archived reference](https://github.com/TsadaLabs/casino/tree/archive/laravel-reference)

## RC5 · Go login sessions

- Replaced the Sanctum token format with 32 random bytes encoded as base64url and a unique SHA-256 digest in `access_tokens`. Expiry is absolute at 12 hours for admins and seven days for players. Password changes revoke all sessions for the affected user.
- Added six HTTP routes for logout, listing and revoking sessions, bringing the inventory to 228. The admin Security page and player Account page support ending one or all other sessions.
- The isolated tests rebuilt the original RC2 schema with an old session, migrated twice and verified that the account and ID sequence survived while old credentials did not. The full Go suite passed, including denial of a pending WebSocket grant after logout and a paired database restore. Both Nuxt suites passed (12 admin and 8 player tests). The local Chromium run verified remote revocation, both logout flows and rejection of the old credentials.
- Publishing RC5 leaves existing installations unchanged. Before upgrading, read [session migration and recovery](go-runtime.md#session-migration-and-recovery). Previously issued sessions will end.

## RC4 dashboard channels

- Added the owner-only `set_channel` action to the admin API and host socket. The host persists Stable or Preview, clears any prepared plan and checks releases again. Scheduled work blocks channel changes. The unattended timer stays stable-only.
- Tested semantic ordering across pages, signature rejection, access control, invalid channels, plan invalidation and persistence. The local Go suite, operator verification and 11 admin tests passed. Chromium exercised both channel transitions with a simulated host response and verified the disabled updater on a clean installation.

## RC3 provider defaults

- Added `main_007.sql` without changing previous migration checksums. The release browser test checks all eight disabled providers in the admin panel. Fresh database checks cover nine disabled route templates and zero credentials.
- Replayed an upgrade on an isolated copy with a customized CPAY provider, a one-way route and a conflicting non-payment slug. A second migration run preserved the configuration and counts. The full runtime, paired restore, operator and local release browser checks passed.

## RC1 to RC2 deployment checkpoint

- Migrated a manual RC1 installation to the host operator. Kept the Compose project, external database network and trusted player address using a locally built operator. Verified all six running application containers against the signed RC2 manifest.
- Checked both database backup catalogs, HTTP health and the WebSocket handshake. Enabled the dashboard agent for the designated admin. Its stable release check returned `current`. Future release candidates still require an explicit version. Unattended updates remain off.

## Go-only branch checkpoint

- Saved the pre-removal code, PHP tests and installer at `archive/laravel-reference`, commit `1c01e94`. Removed the backend, PHP-specific test infrastructure, Python installer and old publisher from the default tree. Earlier journal entries below describe historical commands.
- The [route suite](../apps/api-go/acceptance/contracts_test.go) checks the 222 method/path contracts, anonymous and invalid credentials and role separation. The [regressions](../apps/api-go/acceptance/regressions_test.go) exercise catalog updates, authentication, currency guards, bonuses, media, provider settings and callback rejection. Functional coverage is grouped by behavior. A one-to-one mapping for all historical PHPUnit methods and datasets has not been established.
- The isolated posting checks cover concurrent replay, ownership, insufficient funds, aborted recording, sandbox deposits and audit delivery counts. Rule checks cover invalid conditions, inactive tags, bonus delivery and replay. The recovery rehearsal verifies both databases, synthetic balances, game settlement, XP, stream recovery, credentials and a fresh login.
- The signed Go operator validates the original RC1 signature and template, rejects substitutions, protects the upgrade order and records pending deployments. Host command failures and scheduling are tested using simulated command execution. A second signed Go release is needed for a live upgrade rehearsal.
- On the designated installation, the previous stack, old data and old backups were removed by request. The independent edge retains its TLS volumes. The running Go release remained unchanged. HTTP and WebSocket probes passed after cleanup. No release publication or deployment belongs to this checkpoint.

- Retired the Echo dependency from both Nuxt clients. Go now counts authenticated players using expiring Redis scores and exposes aggregate presence to verified administrators. Chromium received a private event after login. The 10 admin and 7 player client tests passed.
- Added [catalog and ownership tests](../apps/api-go/acceptance/catalog_test.go) for active visibility, search, bidirectional cursors, bootstrap cache separation, tags and wallet access. The reference returns 403 for another player's payment options and 404 for that player's balance and statement. The test for currency removal distinguishes an unused currency from one with provisioned wallets.
- Run `./scripts/test-safe.sh`, `./scripts/test-operator.sh` and `./scripts/test-go-release.sh` for current checks. The archived reference has 457 test methods across feature, unit and migration contract files. Route counts and authorization cases do not establish equivalence to every one of these scenarios. Retain the archive for follow-up coverage review.

## Historical checkpoints

## 2026-12-15 · 00 complete

- Starting revision c1eaef0 on main. The tree was clean. Static inventory found 213 API routes and 343 PHP test methods. About 286 appear to use HTTP helpers, including helpers inside tests. This is a candidate count, not verified coverage.
- Followed the CI convention of an empty ignored apps/api/.env.testing. Ran `./scripts/test-safe.sh` from the repository root. **343 tests passed, 2,394 assertions**.
- The PHP kernel receives getJson calls in process. RefreshAllDatabases normally wraps both connections in transactions, so a separate Go process cannot see those fixtures.
- Next step is 01. Use committed synthetic fixtures for read-only comparisons. Keep the ordinary PHP transaction behavior by default.

## 2026-12-15 · 01 runner verified on languages

- Added the Go test service to the development override. It has no published port, only accepts the isolated main test DB and requests read-only PostgreSQL sessions. No release or proxy changes.
- From the repository root run `./scripts/test-safe.sh --target=laravel`, `./scripts/test-safe.sh --target=go` or `./scripts/test-safe.sh --target=both`. Use the target as the first argument. Run modes sequentially since they share disposable databases. Without a target the original PHP suite still runs.
- The two language tests passed in all three modes with 7, 9 and 13 assertions respectively. The first attempt exposed that PHPUnit did not inherit the group attribute. The empty suite returned a failure. Mark each concrete class explicitly.
- Comparison mode uses the Laravel kernel and a real HTTP call to Go per GET. The same assertions then run on the Go response. Fixtures are committed and schemas refreshed before each external test. There is no Laravel fallback when Go fails.
- Next step is 02. Re-run the full suite after registering catalog cases.

## 2026-12-15 · 02 original cases passed

- `./scripts/test-safe.sh --target=both --filter=PublicGamesTest` passed the 5 original cases with 69 assertions. Identical JSON for slug detail including image variants, a missing game, search by game or publisher and two cursor pages.
- Added extra cases for hidden games, invalid input and backwards pagination. Test these with 03 since the hidden-game scenario also visits categories and publishers.

## 2026-12-15 · 02 and 03 complete for the pilot

- `./scripts/test-safe.sh --target=both` passed **19 tests, 302 assertions** across 9 routes. The runner compared status and decoded JSON including values, types, key presence, ordered arrays, cursor bytes and links.
- Extra scenarios cover inactive games across all three listings, page bounds and search validation, a backwards cursor, publisher metadata and a missing publisher. Go uses Laravel's qualified cursor key for category games.
- Next step is 04. Read only the public settings keys and apply the game limit inside each category query.

## 2026-12-15 · 04 home cases passed

- `./scripts/test-safe.sh --target=both --filter=HomeTest` passed **2 tests, 271 assertions**. The second fixture changes lobby settings, checks per-category limits, excludes inactive games and checks the publisher limit.
- The Go home query limits the games in each category inside PostgreSQL. Only explicitly named settings enter the response. Performance has not been measured.
- Next step is 05. Add repeatable CI checks and run all modes. No routes are switched.

## 2026-12-15 · 05 local suite and CI definition

- Added another image test and a backward category cursor check. First combined run passed 22 selected tests on Laravel (476 assertions), Go (513) and both (587). Full Laravel run passed **351 tests, 2,446 assertions**. Pint passed for all six PHP files. Go tests and vet passed.
- Added [catalog-contracts.yml](../.github/workflows/catalog-contracts.yml) for pull requests and manual runs. No workflow was dispatched. CI needs a clean-run check on GitHub.
- Hardened the test adapter after this run. Intercept the common request method so future write helpers cannot silently run on PHP during a Go-only test. Compare the Content-Type as well. Recheck all three targets and the full suite.

### Adapter recheck

Switching to the shared Laravel call method exposed a request framing issue. The synthetic GET includes a Content-Length for an encoded empty array. Forwarding it without a body delayed the Go run and HomeTest failed. Stopped the stalled test container. The corrected adapter explicitly sends only the expected Host and Accept headers. The default Laravel path retains its original arguments.

### Verified read contracts after the framing fix

| Guarded command | Tests passed | Assertions |
| --- | ---: | ---: |
| `./scripts/test-safe.sh --target=laravel` | 22 | 476 |
| `./scripts/test-safe.sh --target=go` | 22 | 513 |
| `./scripts/test-safe.sh --target=both` | 22 | 624 |

The 37 public GET requests across 10 routes matched on status, Content-Type and canonical JSON. The Go-only run completed in 10.68 seconds and comparison in 10.83 seconds including schema refreshes. Go formatting, unit tests, vet and Pint for six PHP files passed locally.

Final `./scripts/test-safe.sh` run passed **351 tests, 2,446 assertions**. All three test containers were stopped without deleting volumes. The wrapper starts them again as needed. Code and notes are in the working tree. No commits, tags, live routing changes or deployments were made.

## 2026-12-15 · 05 closed with load comparison skipped

The project owner requested skipping the Laravel versus Go load comparison. No benchmark was run. Keep the existing PHP contract checks and CI workflow. A remote CI run is still unverified.

### Resume at 06

1. Read the [plan](go-migration.md) and check `git status --short`. Run `./scripts/test-safe.sh --target=both` to re-establish the local contract baseline.
2. Cover the remaining public GET routes in small groups. Start with countries and supported countries, then country access, auth configuration, footer, banners, bonuses and bootstrap. Compare each response with Laravel and record the results here.
3. Exercise browser and Nuxt SSR routing, maintenance, CORS and route rollback locally. Keep session creation for the isolated write tests in 07.

Open limitations include HTTP-only test URLs, no SSR/proxy checks, no coverage yet for malformed structured query parameters or every ordering tie, and no committed-state comparison for writes. External tests intentionally rebuild both schemas on each case. The Go database session requests read-only behavior using the test role. A deployment would need its own restricted role.

## 2026-12-15 · 06 started

Rechecked the 22 existing comparison cases with 624 assertions. The public country-access endpoint generates a different incident ID on every refusal. The runner validates its prefix and shape before normalizing this field only for blocked responses. A second request must receive a distinct ID. Protected player requests remain in the full Laravel suite.

### 06a · availability, settings, footer and bonus listings

Seven targeted cases passed with 149 assertions. The first run exposed a JSON number mismatch for whole percentages. PostgreSQL trim_scale preserves fractional decimal terms and matches Laravel's integer rendering without binary floating-point conversions. New cases cover deleted bonuses, locale fallback, disabled countries that remain restricted, and registration settings.

### 06b · banners and bootstrap

Seven comparison tests passed with 125 assertions. Covered scheduled and inactive entries, guest and authenticated audiences, locale fallback, per-placement limits, one-minute cache reuse, payment route ordering and exclusion of private provider settings. Cache entries are isolated by the synthetic providers table identity, locale and audience. All 18 public GET routes now have Go handlers in the test profile.

## 2026-12-15 · 06 complete in the test profile

- `./scripts/test-safe.sh --target=both` passed **36 cases, 898 assertions**. All 18 public GET routes are included. Go formatting, tests and vet passed.
- `./scripts/test-safe.sh --target=routing` built the current Nuxt client inside the browser test image. SSR rendered the game and restricted-country message. Chromium fetched the games through a separate origin with a preflight. Rolling back just the games route left home on Go. Both routes returned 503 and Retry-After under the draining and closed markers and recovered after reopening.
- The router is a test-only PHP entry point behind the real Laravel maintenance and CORS middleware. No operator routing, production nginx or live player requests changed. No load comparison was performed.
- Next step is 07. Run a demo launch through two independent Compose projects. Compare committed session state, provider calls, audit events and queued delivery intents with no external network access.

## 2026-12-15 · 07 initial Laravel reference

- Created separate internal Compose networks and PostgreSQL pairs for the two write targets. The provider simulator validates synthetic form signatures and records the public launch form. Only hashes of normalized results leave the target container.
- Laravel passed six reference cases with 65 assertions. A missing active game link leaves a pending session with no event after the 422 response. Preserve this observable behavior in the comparison and flag it for review before a live rollout.
- The initial Go image build ran while its simulator client and completion transaction were still being added. Rebuild and compare the completed pilot.

### 07a · differences found by the comparison

Fixed PostgreSQL parameter inference in the completion update by typing the status explicitly. Both implementations then passed the six individual scenarios, but their rejection audit digests differed. The Laravel event embeds the incident UUID in event_details as well as the incident column. Added the missing nested ID in Go and require identical IDs across the response, event column and nested details before replacing generated UUIDs for comparison.

## 2026-12-15 · 07 write runner verified

`./scripts/test-safe.sh --target=writes` passed **6 cases, 67 assertions per backend**. All 42 normalized field digests matched, including session status, outbound simulator forms, incident-linked audit and queue/broadcast intents. Cases cover success, contract refusal after three calls, real session rejection, disabled currency, unavailable currency and missing active provider link. Test projects stop on exit.

This is a demo-session contract pilot with synthetic form verification and a fixed simulator URL. No real provider, queue or broadcast delivery was exercised. The test-only delivery table records intended work. A production outbox, consumption, replay, full input validation and provider failure classification remain separate tasks. The write command is deliberately absent from release images. Next is 08, starting with bearer tokens, denial tests and wallet reads.

## 2026-12-15 · 08a protected reads

Four protected-read comparisons passed with 108 assertions. They cover missing, expired and revoked Sanctum bearer tokens, country restrictions, verified admin role checks, currencies, wallet ownership and statements with synthetic LedgerService postings. The read pilot deliberately leaves token usage metadata to Laravel. GET /player/me and GET /player/ranks/me create or update rank progress, so they belong on the separate write runner.

### 08b · profile and ranks

The write runner passed 7 cases with 86 assertions per backend, including lazy rank creation, advancement and a repeat profile read. Verified rank assignment timestamps against each persisted row before comparing generated values. Tested Sanctum last_used_at on these routes. The normalized response and state digests matched.

### 08c · internal frontend tracking

`./scripts/test-safe.sh --target=writes` passed 14 cases per backend with 142 assertions for Laravel and 149 for Go. The extra assertions verify the synthetic Go guard fixture. All result digests matched. The seven original PHP tracking scenarios also check authorization, invalid UUIDs, first-session attribution, repeated calls, mismatched visitor rollback and nullable fields. The comparison covers status, JSON, visitors, frontend sessions and audit fields. It excludes generated timestamps and does not check tracking delivery jobs. Go tests and vet passed.

Next verify the handoff from PHP-issued OTP and OAuth logins to protected reads. Keep one owner for challenge state, throttling and token issuance throughout the pilot.

### 08d · login handoff

`./scripts/test-safe.sh --target=both --filter='PlayerAuthTest|PlayerOAuthTest|ProtectedReadsTest'` passed 6 cases and 183 assertions. The Laravel kernel registers a player with a notification fake or mocked OAuth provider. Both implementations accept the resulting token for the player's own wallet, then reject it after revocation. These tests exercise PHP issuance and Go consumption. The Go pilot must not independently exchange the same state or challenge. Single-use verification, rate limiting, terms and provider callbacks remain in PHP.

### 08e · financial history reads

`./scripts/test-safe.sh --target=laravel --filter='PlayerPaymentsTest|PlayerTransactionTest'` passed 2 tests and 66 assertions. The same filter with `--target=both` passed 166 assertions. Covered transactions, payments and list/detail for deposit and withdrawal requests, including ownership, filters and bidirectional keyset pagination. No financial operation was executed by Go. Amounts use decimal text converted to JSON numbers without floating point.

The PHP payments controller adds next_cursor twice and produces an array of two identical values. Request controllers omit the nested transaction amount during eager loading, and the resource returns zero. The withdrawal projection also omits provider_transaction_id on the payment. These are legacy response details, not authoritative amounts. Preserve compatibility in the pilot and address any intentional API changes separately. The player projection excludes private provider fields and metadata.

### 08f · player bonuses and payment options

`./scripts/test-safe.sh --target=both --filter='PlayerBonusTest|PlayerPaymentOptionTest'` passed 5 tests with 82 assertions, following a 42-assertion Laravel reference run. Includes active, offered and pending bonuses, wallet ownership, bonus wallet rejection and filtering of visible deposit and withdrawal channels. Issuance and cancellation still belong to PHP.

### 08g · bets and provider history

`./scripts/test-safe.sh --target=both --filter='PlayerBetReadTest|PlayerPaymentsTest|PlayerTransactionTest'` passed 3 tests with 227 assertions. The new bet case passed 21 assertions in Laravel alone. Checked six-place amounts, identical timestamps, filters, missing and foreign bet IDs, nested transaction limits and payload exclusion. Go uses a second read-only connection to the isolated Slotegrator database only after ownership verification. The secondary query also verifies the player identifier. A mismatched provider row must never be shown. Cross-database snapshot consistency is not guaranteed.

All 16 authenticated player GET patterns now have a pilot handler, including profile and rank reads on the write runner. The two OAuth redirect and callback GETs remain with PHP. Static review found footer links for self-exclusion and deposit limits but no corresponding enforcement in the inspected PHP routes or services. Do not infer enforcement from the links. Confirm the authoritative controls before any live play or payment migration. OTP and OAuth use separate cache reads and deletes, including the framework's Cache::pull implementation. Do not split consumers between runtimes. Atomic single-use consumption and shared rate limits remain gates for transferring issuance.

### 08h · identity checks and handoff to 09

`./scripts/test-safe.sh --filter='PlayerAuthTest|PlayerOAuthTest|AdminAuthTest'` passed 32 tests and 217 assertions. New Laravel guard cases cover sequential OTP reuse and route throttling across different identifiers including Retry-After. The PHP provider mocks and per-identifier throttling tests remain in the suite. This closes the isolated read slice only. The authentication migration and enforcement review above remain open while work proceeds on independent admin resources.

## 2026-12-15 · 09a admin reference reads

`./scripts/test-safe.sh --target=both --filter=AdminReferenceReadTest` passed 148 assertions after a 44-assertion Laravel reference run. Six list and detail routes for countries, currencies and languages cover authentication, role denial, disabled records, missing IDs, distinct page size limits and bidirectional composite cursors. No live admin traffic changed. Next compare country writes in the two disposable projects.

### 09b · admin country mutations

`./scripts/test-safe.sh --target=writes` passed 15 scenarios on each backend with 164 Laravel and 171 Go assertions. All digests match after create, patch, put, delete and rejected requests, including missing and revoked credentials, a player role, duplicate code, invalid phone and missing rows. This runs only on synthetic countries. Country writes in the pilot require a verified admin. Laravel checks verification at login and on admin/me while the country route middleware checks the admin role. Review that distinction before rollout. The other new admin endpoints are read-only.

## 2026-12-15 · consolidated local checks through 09b

| Command | Result |
| --- | --- |
| `./scripts/test-safe.sh --target=laravel` | 51 tests, 878 assertions |
| `./scripts/test-safe.sh --target=go` | 51 tests, 1,041 assertions |
| `./scripts/test-safe.sh --target=both` | 51 tests, 1,538 assertions |
| `./scripts/test-safe.sh --target=writes` | 15 cases per target, all compared digests equal |
| `./scripts/test-safe.sh --target=routing` | Nuxt SSR, geo, CORS, Chromium, rollback, draining, closed and reopened passed |
| `./scripts/test-safe.sh` | 365 tests, 2,689 assertions |
| Go tests, vet, Pint and git diff --check | Passed locally |

The counts overlap. PHP registration, verification and provider mocks also run in the Go handoff scenarios. No remote CI, load test, operator installation or production routing was performed.

## 2026-12-15 · 12 blocker discovered during dependency review

Run `./scripts/test-safe.sh tests/Contracts/WithdrawalOutcomeTest.php` on its own. This is a characterization of the existing Laravel behavior, excluded from the Go compatibility suite. It passed 11 assertions and **reproduced an unsafe refund**. In the simulated scenario a provider accepts one instruction and the client loses the response. The test uses a local client double, a synchronous job and the normal ledger. It asserts zero outbound HTTP requests.

The synthetic wallet history was 500 → 380 → 500 minor units. The request and payment became failed, and the refund event was recorded. Retrying the job did not submit a second request or create another ledger entry. That does not resolve the original external outcome. No real provider status, settlement or financial loss was observed.

[WithdrawalExecutionService](../apps/api/app/Services/WithdrawalExecutionService.php) catches exceptions from both submission and persistence of the result, then calls markFailedAndRefund. [CpayWithdrawalHandler](../apps/api/app/Services/PaymentProviders/CpayWithdrawalHandler.php) can lose the result after sending. [CpayWebhookService](../apps/api/app/Services/CpayWebhookService.php) permits a late confirmation of a failed payment. The initial review of the late callback was static. See the later 27-assertion diagnostic below for the synthetic replay.

Do not port the automatic refund on ambiguous outcomes. Proposed acceptance criteria for a separately reviewed change to the authoritative workflow follow.

1. Distinguish errors before submission, confirmed refusal, provider processing, confirmed success and an unknown outcome after submission. Keep the debit reserved when the outcome is unknown. Record an incident and reconcile by the original idempotency key and available provider references.
2. Prevent automatic resubmission or reversal while reconciliation is open. Handle definitive negative outcomes once via LedgerService. A late confirmation must leave exactly one debit and no refund. Escalate previously refunded confirmations for manual reconciliation without an automatic second debit.
3. Test lost responses, a local commit failure after acceptance, duplicate and out-of-order receipts, refusal and worker restart. Reconcile payment, request, transaction, ledger balances and audit events before moving ownership.
4. The legacy behavior is unchanged. No data repair or change to the provider contract is authorized by this pilot.

Resume independent work at **09c** with admin language mutations, default-language invariants and denial tests. Keep 08 authentication and responsible gambling review open. Payment execution is blocked on the outcome policy above.

### 09c · admin language reference

The Laravel write reference passed 16 tests and 187 assertions. The new cases check first-language promotion, validation, duplicate codes and locales, refusal to disable, unset or delete the current default, switching the default and clearing the native name. The Go test command serializes table writes inside a transaction so two empty-table insertions cannot both become default. The current reference suite exercises sequential operations.

`./scripts/test-safe.sh --target=writes` passed **16 tests per backend, 187 Laravel and 194 Go assertions**. All compared response and state digests matched, including rejected changes. Go tests and vet passed. The last read-suite, full Laravel and routing results above still apply. The 09c changes affect only the separate write command and contract tests.

### Resume at 09d

- The next independent admin resource is currency management. Inspect [AdminCurrencyController](../apps/api/app/Http/Controllers/Api/Admin/AdminCurrencyController.php) and [WalletProvisioningService](../apps/api/app/Services/WalletProvisioningService.php) together. Creation and enablement provision funds wallets for players. Verify selected wallets, repeated provisioning, disabled currencies, protected defaults and deletion when wallets exist on independent test schemas. Exercise precision changes only with an explicit compatibility policy for existing balances.
- Do not use the refund observation as a compatibility target. The decision on changing the existing Laravel payout policy is outstanding. OTP and OAuth issuance remain in Laravel. No release, live service, operator configuration or application data was changed.

## 2026-12-15 · 09d currency and wallet reference

The Laravel side passed 18 cases and 243 assertions on independent write fixtures. Added coverage for enabled and disabled currencies, provisioning, selected wallet preservation, default protection, repeat updates, authorization and deletion. A LedgerService deposit is the only source of the non-zero balance. Compare related wallets by user, currency and type to avoid relying on sequence gaps. Precision changes are exercised on an unused currency only. Also check player wallet selection, foreign and bonus wallet denial, missing wallets and repeated selection.

### 09d · verified

`./scripts/test-safe.sh --target=writes` passed 18 cases per backend, 243 Laravel and 250 Go assertions. All compared digests matched. Both implementations preserved the original funded wallet, the second player's selection, the absence of admin wallets and the single ledger posting. The Go pilot provisions within the currency transaction and uses the schema default on new wallets. PHP provisions after its currency transaction. Partial failure boundaries therefore need review before cutover. The pilot refuses to change precision once any wallet exists (409). This deliberate restriction is not a Laravel compatibility claim. Existing balances are never rescaled.

### 09e · admin catalog reads

`./scripts/test-safe.sh --target=both --filter=AdminCatalogReadTest` passed 152 assertions after 48 assertions on the PHP reference. Six new list and detail routes cover active and inactive games, full category and currency relations, variant images, counts, filters, search by game ID, category and publisher, pagination and denials. Resource projections are shared by the read and write test commands. Public visibility filters remain separate.

### 09e · catalog edits and image references verified

`./scripts/test-safe.sh --target=writes` passed 21 scenarios per backend with 297 Laravel and 304 Go assertions. All compared fields matched, including category pivots, game currencies, image records and variants. Exercised duplicate and invalid relations, partial updates, ownership of the primary image, removal of an image selection, disabling games without images and cleanup on game deletion. A game can retain variants while no primary is selected. External uploads and provider synchronization are outside these tests. The publisher deletion case uses an empty publisher. Deletion of a populated publisher and media cleanup require separate coverage before a rollout.

### 09f · ranks verified

`./scripts/test-safe.sh --target=both --filter=AdminRankReadTest` passed 40 assertions after a 12-assertion Laravel run. `./scripts/test-safe.sh --target=writes` passed 22 cases, 315 Laravel and 325 Go assertions. All compared fields matched, including XP preservation after rank deletion, role denial, avatars and tied thresholds. Generated timestamps were compared to each backend's saved rank before normalization. The extra three Go-only assertions verify that changing precision on a funded wallet returns 409 and preserves precision and balance.

### 09g · settings verified

`./scripts/test-safe.sh --target=both --filter=AdminSettingsReadTest` passed 41 assertions after 13 on Laravel. Reads cover general, security and withdrawal settings, including missing currency and conversion at six decimal places. `./scripts/test-safe.sh --target=writes` passed 23 cases per backend, 333 Laravel and 343 Go assertions. Branding and registration settings matched, including validation, actor and previous values in audit records, queued rule work and broadcast intent. The pilot has no withdrawal settings writer. Delivery and settings cache invalidation across processes remain unverified.

### 09h · provider reads verified

`./scripts/test-safe.sh --target=both --filter=AdminProviderReadTest` passed 62 assertions after 22 against Laravel. Checked authentication, role, the seeded catalog provider, cursor pagination, null versus empty config, OAuth, email, gaming and payment key masks and the presence flag before and after storing a synthetic encrypted credential. The Go SQL projection accepts only known scalar fields and checks credential existence without selecting its value. Unknown config extensions are omitted, so audit existing config shapes before any rollout. Provider edits, rotation and synchronization remain in Laravel.

### 09i · banner and placement reads

`./scripts/test-safe.sh --target=both --filter=AdminBannerReadTest` passed 111 assertions after 35 on Laravel. Five routes cover localized titles, bonus references, soft deletion, schedules, draft and inactive items, filters and both directions of integer and placement-key pagination. The first comparison identified different ordering of nested placements in detail. Laravel specifies sort order then ID on the list only. Go orders detail links by ID to match the observed fixture. Explicitly agree a stable order for existing installations before cutover.

### 09i · placement mutations verified

`./scripts/test-safe.sh --target=writes` passed 24 cases per backend, 381 Laravel and 391 Go assertions. All compared digests matched. Tested duplicate keys and links, role denial, clearing max_items, default order, invalid schedule, partial and duplicate reorder rejection, exact reorder, detach, repeat detach and cascade on deletion. The Go transaction locks the parent and checks full membership before updating positions. The scenarios cover sequential requests. Concurrent reorders and mixed PHP and Go ownership are not verified.

### 09i · banner writes verified

`./scripts/test-safe.sh --target=writes` passed **25 tests per backend, 415 Laravel and 425 Go assertions**, with identical response and committed-state digests. The first run failed on creation because the driver does not infer a column type before binding in Exec mode. Explicit JSON encoding of localized maps and metadata fixed the 500. Verified external link validation, transitions between link types, existing bonus references, activation, deactivation, soft deletion, retained placement membership and refusal to reactivate a deleted banner. Go rejects duplicate normalized locale names and accepts date-only, SQL timestamp and RFC3339 schedules. Other PHP date formats, multiple simultaneous validation errors and input order collisions are not compatibility claims.

### 09j · admin footer reads

The Laravel settings reference passed 2 tests and 23 assertions, including empty and populated footers. The consolidated read runs passed 57 tests in each mode with 1,018 Laravel, 1,260 Go and 1,966 comparison assertions. The admin footer includes inactive sections and links, untranslated locale maps, empty sections and explicit order. The public read still localizes only active content. The standalone Go run also checks that unknown provider config fields, unexpected nested values and inline GamingDBX keys do not reach the response. Added that mode to CI.

### 09j · footer writes verified

`./scripts/test-safe.sh --target=writes` passed **26 scenarios per backend, 436 Laravel and 446 Go assertions**. All compared fields matched, including localized labels, normalization of email and internal links, URL rejection, ordering, rejection of links belonging to another section, removal and cascade behavior. Go serializes edits to both footer tables in a transaction. The pilot has no shared cache or external delivery. PHP and Go URL and email parsing may differ outside tested examples.

## 2026-12-15 · 12 blocker confirmed after late settlement

`./scripts/test-safe.sh tests/Contracts/WithdrawalOutcomeTest.php` now passes **27 diagnostic assertions**. The late synthetic receipt was matched to the simulated withdrawal, using the existing PHP webhook test fixture. It was submitted twice. Both deliveries returned 200. One inbox record was processed and one confirmation event was recorded, in addition to the prior refund event. The request, payment and transaction became confirmed. The ledger retained the funding, debit and refund. The resulting wallet balance was 500 minor units instead of 380 for a settled withdrawal of 120. There were no outgoing HTTP requests. This checks a matching synthetic receipt only. No real provider behavior or operator loss has been established.

Do not turn this diagnostic into a Go parity requirement. The proposed reconciliation criteria in the original blocker entry remain unresolved. Keep ambiguous payouts and previously refunded settlements out of automatic retries, reversals or recovery debits in the migration design. The existing PHP runtime is unchanged.

## 2026-12-15 · consolidated local checks through 09j

| Command | Result |
| --- | --- |
| `./scripts/test-safe.sh --target=laravel` | 57 tests, 1,018 assertions |
| `./scripts/test-safe.sh --target=go` | 57 tests, 1,260 assertions |
| `./scripts/test-safe.sh --target=both` | 57 tests, 1,966 assertions |
| `./scripts/test-safe.sh --target=both --filter=AdminSettingsReadTest` | 2 tests, 63 assertions after sharing the footer projection between commands |
| `./scripts/test-safe.sh --target=writes` | 26 tests per backend, 436 and 446 assertions. All compared fields matched |
| `./scripts/test-safe.sh --target=routing` | Nuxt SSR, country block, Chromium CORS, rollback, drain, close and reopen passed |
| `./scripts/test-safe.sh` | 371 tests, 2,829 assertions, repeated after extracting the shared Cpay fixture |
| `./scripts/test-safe.sh tests/Contracts/WithdrawalOutcomeTest.php` | 27 diagnostic assertions. Reproduced the financial blocker |

Go formatting, uncached unit tests and vet passed. Pint passed on 51 PHP files. Shell syntax and git diff checks passed. The load comparison was skipped. No remote CI or operator deployment was run.

### Resume at 09k

- Review admin tags, soft deletion, recovery of existing codes and links to user tags and rule outcomes before enabling edits. Keep rules and live event delivery under Laravel ownership.
- Pending admin work includes media upload and cleanup, provider configuration and synchronization, reporting, financial workflows, and authorization on management actions. The pilot has no production routing.
- The separate 12 decision is required before porting payout execution. Decide how the authoritative service should hold uncertain submissions and route previously refunded confirmations for reconciliation. Do not repair balances or change provider behavior as part of the migration pilot.

## 2026-12-15 · 09k rule and tag reads

`./scripts/test-safe.sh --target=laravel --filter=AdminRuleReadTest` passed 69 assertions. The same test with `--target=both` passed 221 assertions across tags, player tags, assignment history, rule tag outcomes, rules, rule details and execution history. Cases include active and removed records, deleted relations, admin authorization, tied timestamps, reverse cursors and search. The write reference reached 27 tests and 482 assertions with tag restoration and assignment history.

### 09l · event reads

The existing AdminEventsTest now runs through the read adapter with real synthetic Sanctum tokens. Added tied timestamp pagination, reverse cursors, incident search and a non-existing user filter. `./scripts/test-safe.sh --target=both --filter=AdminEventsTest` passed 6 tests and 152 assertions after 108 on Laravel. Regenerate the 47-name snapshot when the PHP registry changes using the command below after starting the test profile. The comparison includes custom types from the database.

```bash
docker compose -f docker-compose.yml -f docker-compose.override.yml --profile test exec -T api-test php -r 'require "vendor/autoload.php"; echo implode(PHP_EOL, App\Support\Events\EventType::all()), PHP_EOL;' > apps/api-go/event_types.txt
```

### 09k and 09m · tag and rule mutations verified

`./scripts/test-safe.sh --target=writes` passed **28 scenarios per implementation, 514 Laravel and 524 Go assertions**. The first tag comparison caught a sequence gap on reassignment. PostgreSQL consumed an ID on a duplicate insert before ON CONFLICT. Checking the active row before insertion under the tag lock preserves the ID and the unique index still guards retries. Kept strict ID comparisons. Verified manual assignment and removal, source IDs, restoration, both deletion guards, all six rule node types, invalid nested conditions, default resets on PUT, soft-deleted code uniqueness, execution history and repeated restore. The validator targets unified conditions with ordered arrays. Depth above 64 and unusual numeric coercions are outside this pilot. No production worker was changed.

Next test actual after-commit delivery and retries on a disposable database queue. Keep direct bonus issuance out of the Go worker.

### 10a · database queue handoff

`./scripts/test-safe.sh --target=writes` passed **29 tests per backend, 556 PHP and 575 Go assertions** with matching results. The actual Laravel database queue receives ProcessRecordedEventJob after commit. A rolled back transaction produced no job. The test worker pops the Laravel job and forwards only the committed event ID to the isolated, admin-authenticated Go command. Verified all six unified node types, assignment, cooldown, removal, no-op removal, duplicate delivery, missing event and the resulting execution context and source references. PostgreSQL transactions and locks on candidate rules serialize the pilot. Unsupported rules, inactive target tags and direct bonus issuance require Laravel. Go rolls back the batch on such errors, unlike the per-rule Laravel failure handling. The pilot uses exact rational sums. No mixed production consumers, Redis transport, legacy condition formats, debug skip mode or live realtime delivery are certified.

### 09n · player management reads

`./scripts/test-safe.sh --target=both --filter='AdminPlayersTagsFilterTest|AdminPlayerWalletLedgerTest|PlayerBonusTest'` passed 11 tests and 138 assertions after 62 on Laravel. Covered player list, details, country and tag filters, wallets, ownership failures, ledger pagination and user bonuses. Replaced handcrafted balances in the ledger case with two LedgerService calls. The admin wallet resource uses the viewer's selected wallet, even when the player has selected that wallet.

### 09o · transaction and withdrawal reporting

`./scripts/test-safe.sh --target=both --filter='AdminTransactionsTest|AdminWithdrawalRequestsTest'` passed 8 tests and 131 assertions after 63 on PHP. Only GETs are registered. The Laravel approval, rejection, submission and refund paths are unchanged. Shared database codecs use json.Number so nested amounts survive beyond 2^53. The PHP contract checks 9,007,199,254,740,993 minor units on both a transaction and its nested ledger entry. Withdrawal amounts use decimal PostgreSQL arithmetic. Both list actions retain the duplicate cursor keys produced by Laravel's recursive pagination metadata merge.

### 11a · isolated ledger postings

`./scripts/test-safe.sh --target=writes` passed **30 tests per backend, 572 Laravel and 614 Go assertions** with matching digests. The only Go entry point is the isolated admin-authenticated fixture runner. It takes an ID referring to a PHPUnit-only table. The service validates wallet type, owner, currency and posting constraints under a wallet row lock. Tested replay, rejection, cash and bonus separation, audit details and delivery records. A late constraint error rolled back the Go posting. Four competing requests with two idempotency keys produced a single debit, one replay and two insufficient-funds responses. No provider or production wallet was used.

Scope is confirmed fixture postings. Delivery records are test evidence, not a production outbox. Before any ownership change verify all posting states, replay across concurrent workers and recovery, legacy rows, downstream notifications, balance reconciliation and the unresolved withdrawal case in 12. Laravel remains the only production writer.

### 13a · provider history across two databases

`./scripts/test-safe.sh --target=both --filter=PlayerBetReadTest` passed **2 tests and 149 assertions**. Both admin routes use the admin guard and a dedicated projection. The player detail still filters by player ID in each database. Tested tied timestamps, amount bounds, player and provider filters, restricted access, absent records, paging and absence of raw provider payloads. Real launch, callbacks, accounting, FX and recovery between two commits remain with Laravel.

### 10b · replay after partial failure

The shared tag mutation now records both manual and rule ownership. The final rerun of `./scripts/test-safe.sh --target=writes` passed **30 tests each, 572 Laravel and 631 Go assertions**, with matching digests. The additional Go assertions cover anonymous and non-admin access denial, a later bonus rule aborting a batch with an earlier tag mutation, four concurrent deliveries after disabling the unsupported rule and subsequent consumption of the original job. Only one execution and one active assignment survived. This tests a disposable database queue. Redis retries, dead letters, scheduler and real broadcasts remain open.

### 09p · bonus definitions

`./scripts/test-safe.sh --target=both --filter=AdminBonusTest` passed 75 assertions after 27 on Laravel. Compared all policy options, null and fractional fields, nested currency, metadata, filters, both paging directions and soft-deleted results. No bonus issuance, settlement or balance changes.

### 09q · currency mapping and stored Cpay currencies

`./scripts/test-safe.sh --target=both --filter=AdminCpay` passed **2 tests and 84 assertions** after 32 on Laravel. Verified absent provider, empty cache, decimal text, provider and currency filters, active and inactive routes, ordering by provider, currency, network and ID, forward and backward cursors, and restricted provider fields. No external refresh, route mutation or payment was attempted.

### 15a · registration inventory and remaining PHP responsibilities

`./scripts/test-safe.sh --target=inventory` lists the actual Go handlers and compares them with the bootstrapped Laravel router. The [saved report](go-route-inventory.md) has **222 method and path pairs**. This expands PUT and PATCH separately, unlike the original 213 route definitions. **82 read and 67 write-pilot registrations, 73 Laravel only.** The write pilot includes two stateful GETs. Route counts do not measure feature completeness. CI compares the regenerated list to the committed report, fails on duplicates across pilots or unmatched Go routes and still runs independent behavioral checks.

Keep these non-HTTP workloads in Laravel until their own tests and cutovers pass.

- The [worker definitions](../docker/api/supervisord-worker.conf) consume slotegrator-transactions, rules and default, plus a separate slotegrator-images worker. The [job classes](../apps/api/app/Jobs) cover rule processing, withdrawals, bet projection, GamingDBX sync, Slotegrator validation, games, tags, images, catalog linking and finalization. Drain each queue and check retries and failures before replacing its consumer.
- [Console definitions](../apps/api/routes/console.php) include hourly exchange-rates:sync and gamingdbx:sync. Preserve the latter's overlap lock. Keep admin:create, the inspire command and [updates:probe](../apps/api/app/Console/Commands/ProbeUpdate.php) in the PHP runtime. Registration alone does not establish that a scheduler runs.
- Keep Reverb, private channel authorization, Sanctum, settings migrations and migrations for both PostgreSQL connections in PHP. Check token usage, running jobs, schema versions and active clients before draining any service. No PHP service may be removed on the strength of the route count.

### 14a · local two-database recovery

`./scripts/test-safe.sh --target=recovery` passed twice in a row after separating the destination into its own networkless Compose service. The test creates a synthetic cash credit above 2^53 and a debit via LedgerService, plus a bet with a related provider record. Both SQL dumps stream directly into a separate temporary PostgreSQL cluster. Checked the ledger chain, wallet, audit count and cross-database bet identifiers and amount. No dump is saved to the host. Alpine reports missing system locales, so this check does not verify collation parity. Sequential snapshots require quiesced writers. This does not cover recovery under concurrent writes, operator backups, signing or a real upgrade.

`./scripts/test-safe.sh --target=routing` passed Nuxt SSR, blocked country, browser search and preflight, games rollback, draining, closed and reopened. `./scripts/test-safe.sh --target=inventory | diff -u docs/go-route-inventory.md -` matched. Full checks through 09q passed 83 read tests on each target (1384, 1747 and 2816 assertions), 375 PHP tests (3004 assertions), Go tests, vet and Pint. CI now includes both recovery and inventory. Remote CI has not run.

### 09r · local provider catalogs and sync history

`./scripts/test-safe.sh --target=both --filter=AdminSyncHistoryTest` passed **2 tests and 250 assertions** after 82 on Laravel. Twelve protected routes cover GamingDBX studios, games and catalog runs plus Slotegrator games, tags and three kinds of sync run. Verified pagination including Laravel's merged metadata, missing records, mismatched provider and resource, progress, omission of cursor values, active and inactive rows, and a game linked across the databases. Lookup of linked game names uses one query per page. Provider sync, cancel, validation and remote calls remain in PHP. Only migrated schemas with both provider tables were tested. Inspect the content of diagnostic fields such as last_error and meta for redaction before any handoff beyond synthetic data.

### 12a · read-only reconciliation diagnostic

`./scripts/test-safe.sh tests/Contracts/WithdrawalOutcomeTest.php` passed **33 assertions** and still reproduced the blocker. The [test-only SQL](../apps/api/tests/Contracts/withdrawal-refunds.sql) correlates the known provider-failure, webhook-failure and rejection keys with credited ledger entries scoped to the same user, wallet and currency. In the lost-response scenario it identified one refund before the confirmation and one confirmed withdrawal with that same refund after both webhook deliveries. This query does not inspect provider state, prove that all historical references are present, authorize an adjustment or resolve the incident. Only the single provider-failure refund path and repeated confirmation were exercised. Keep the result out of the acceptance gate.

### 09s · stored exchange rates

`./scripts/test-safe.sh --target=both --filter=AdminExchangeRateSettingsTest` passed 25 assertions after 17 on Laravel. Checked the empty response, exactly 12 decimals, inverse pairs and out-of-order imports. The largest inserted ID wins within a pair while the response timestamp remains the maximum across the whole table. Sync from the external price feed remains a Laravel command.

### 09t · sender configuration

`./scripts/test-safe.sh --target=writes` passed **31 tests per backend, 592 Laravel and 651 Go assertions**, with matching digests. Both sender endpoints use the write pilot. GET can populate missing defaults, so the read service would be an unsafe placement. The test removes only the synthetic settings group and verifies denied requests, initialization, validation failures, mixed case and whitespace normalization, plus addressing, display name reset and persisted values. Go unit tests check fallback selection. Mail delivery is faked. No mail transport, credentials or runtime worker updates are included.

The regenerated inventory lists 95 read registrations and 69 in the write command. Three of the latter use GET. The remaining 58 pairs include 8 GETs involving live provider lookups, update state or OAuth. Keep those GETs in Laravel until their dependencies and side effects can be simulated.

### 12b · two late receipt outcomes

**Financial blocker.** The standalone command `./scripts/test-safe.sh tests/Contracts/WithdrawalOutcomeTest.php` reproduced both scenarios with **2 tests and 66 diagnostic assertions**. This supersedes the earlier single-case diagnostic. Both use a synthetic wallet, one simulated submission, a lost response and one retried job. The initial credit, debit and first refund leave the wallet at 500 → 380 → 500 minor units before the webhook. Each receipt was delivered twice. The inbox processed one record per scenario. Repeating the identical webhook did not cause an additional credit.

| Late result | Expected balance for that result | Observed balance | Diagnostic |
| --- | ---: | ---: | --- |
| Confirmed | 380 | 500 | confirmed_with_refund |
| Failed | 500 | 620 | multiple_refunds |

The submission failure and webhook failure handlers use different idempotency keys. Each credit passes its own replay check. The second credit occurs on the first failure webhook, before its replay. Inspect [WithdrawalExecutionService](../apps/api/app/Services/WithdrawalExecutionService.php) and [CpayWebhookService](../apps/api/app/Services/CpayWebhookService.php). The [read-only report](../apps/api/tests/Contracts/withdrawal-refunds.sql) matched the original refund and the two credits in their respective tests. No real provider status, payment history or loss was assessed.

Before transferring this workflow, establish which evidence makes the external result final and how an unknown outcome is reconciled. Treat response loss as unresolved in the proposed design. Block automatic resubmission and refund until the outcome is known. Make all refund paths share one durable decision per withdrawal under a lock, including detection of credits made with older keys. Recheck under competing job, rejection and callback deliveries. Require exactly one net debit on confirmation, a zero net change after a definitive failure and a separate review path for historical conflicts. Do not automatically reverse existing credits. No production policy or handler was changed.

## 2026-12-15 · consolidated checks through 09t, 10b, 11a, 12b, 13a, 14a and 15a

| Check | Local result |
| --- | --- |
| ./scripts/test-safe.sh --target=laravel | 86 passed, 1483 assertions |
| ./scripts/test-safe.sh --target=go | 86 passed, 1890 assertions |
| ./scripts/test-safe.sh --target=both | 86 passed, 3091 assertions |
| ./scripts/test-safe.sh --target=writes | 31 per implementation, 592 and 651 assertions, digests matched |
| ./scripts/test-safe.sh | 377 passed, 3091 assertions |
| ./scripts/test-safe.sh --target=routing | Nuxt SSR, Chromium, CORS, geo, rollback and maintenance passed |
| ./scripts/test-safe.sh --target=recovery | Both restored databases passed consistency checks twice |
| ./scripts/test-safe.sh --target=inventory | Matched the saved report, 164 pilot registrations and 58 Laravel only |
| Go formatting, uncached unit tests and vet | Passed |
| Pint, shell syntax and git diff --check | Passed, 69 PHP files checked with Pint |
| Standalone withdrawal diagnostic | Both inconsistent outcomes reproduced, migration blocked |

The suites overlap. No benchmark, external provider, live user, production deployment, release signing or remote CI run was involved. The local test services were stopped. Changes remain in the working tree. Resume independent work at **09u** with admin bonus definitions. Keep payout execution blocked pending the reconciliation decision in 12b.

## 2026-12-15 · 09u and 09v · bonus definitions and currency routes

`./scripts/test-safe.sh --target=writes --filter='Admin(Bonus|CurrencyRoute|Rule)WriteTest'` passed 3 scenarios with 125 Go assertions and matching digests. The wrapper now supports a single optional PHPUnit filter on both isolated targets and still fails for an empty selection. An initial difference in nested currency data came from random factory names. Fixed the fixtures without relaxing comparison.

Five bonus definition mutations share row locks and soft-delete handling with rules. Verified access checks, multiple validation errors, explicit null versus omission, no-deposit defaults, free spin counts, decimal text, large minor amounts, restoration and code uniqueness. Neither player bonuses nor ledger entries were created. Three currency mapping mutations validate provider references, stored Cpay currencies and direction, preserve the provider on PUT, and compare the stored route and returned relations. No payments were created. Unusual numeric coercions, duplicate mapping conflicts, deletion with downstream references and production configuration changes are outside these tests.

### 09w · run creation and cancellation

`./scripts/test-safe.sh --target=writes --filter=AdminSyncWriteTest` passed **128 Laravel and 133 Go assertions** with equivalent responses, run state and delivery intents. The pilot supports three Slotegrator starts and four scoped cancellations, including GamingDBX. The main and Slotegrator runs stay in their respective databases. Only sync commands opt into read-write Slotegrator transactions. Test-only job rows and the run share a commit. An induced write failure left no run. Four concurrent Go starts created one run and three conflicts. The advisory lock only serializes participating clients. There was no real provider call or worker dispatch. GamingDBX start remains in Laravel because its encrypted credential must be validated before acceptance.

### 09x · threshold settings only

`./scripts/test-safe.sh --target=writes --filter=AdminThresholdWriteTest` passed **24 assertions per implementation**. Checked missing currency, the selected default, precision 0, 2 and 6, rejected inputs and exact persisted minor units. Go uses integer parsing and returns a validation error on overflow. These cases changed two synthetic settings only. No withdrawal was created, executed, approved or refunded. The 12b blocker remains open.

### 13b and 10c · projection, ranks and replay

`./scripts/test-safe.sh tests/Contracts/BetReplayTest.php` reproduced a Laravel defect in seven assertions. Redelivering the same finished transaction created a second bet and moved its source pointer. Lifetime XP went from 5 to 10. No ledger entries were created. The coordinator searches for a recent open bet even when the source already points to a closed one. Do not treat this diagnostic as a parity requirement. Keep worker handoff blocked pending a replay policy and reconciliation of existing links.

`./scripts/test-safe.sh --target=writes --filter=BetProjectionWriteTest` matched both digests. The first run with recovery checks passed 37 Go assertions. Compared the synchronous Laravel job with the test-only Go adapter on missing and unrelated records, open replay, cumulative wagers, silver promotion, win, rollback, failure, pending and processed refund, final flag and timeout. The test reads the linked bet explicitly on the main connection. Following the source model's relationship attempted to query bets on Slotegrator.

Go commits a synthetic source link, bet and rank award together on the main connection before repairing the Slotegrator pointer. A constraint forced failure of that second write. Four concurrent deliveries repaired the link, leaving three bets, three XP entries and 1017 lifetime XP. The synthetic link table only exists in the contract fixture. This is a retry protocol, not a distributed transaction. No worker, callback or wallet was moved. XP uses decimal arithmetic and needs boundary checks against PHP floating point rounding before handoff.

### 09y · local provider configuration

`./scripts/test-safe.sh --target=writes --filter=AdminProviderWriteTest` matched digests with 27 Laravel and 32 Go assertions. Verified creation, PUT, PATCH and removal for synthetic provider metadata, manual dummy settings and a tracking tag. Compared provider defaults, omitted and cleared fields, duplicate slugs, invalid inputs, access denials and missing IDs. Go declines unsupported sections and refuses to change or delete credential-backed providers. Read and write resources share the same masked SQL projection. No credential was stored, no provider was called and deletion with dependent records remains unverified.

### 13c · conflict checks and first commit failure

The full write suite passed **37 cases per implementation**, 876 assertions on Laravel and 982 on Go. All compared digests matched. A rejected rank entry rolled back the main bet, source link and XP and left the provider pointer empty. A conflicting existing pointer, a different player on the same session and an inconsistent member during recalculation all returned 409 without a new bet or award. Neither failure case wrote a ledger entry.

### 10d · private channel authorization

`./scripts/test-safe.sh --target=writes --filter=BroadcastWriteTest` matched both digests. The Go run passed 82 assertions. Compared the dashboard, per-role and per-user private channels for the same socket, roles, owner and non-owner. HTTP JSON and URL-encoded form requests used a public test vector for local signing. Checked denials, token revocation and invalid channel names. No Reverb service, application key or live socket was used.

The Laravel presence callbacks include email in member information for a channel shared by players and administrators. Actual delivery was not tested. Go declines presence subscriptions until a minimal data contract and client compatibility are verified. No existing subscription was changed.

### 14b · closed bet and rank recovery

`./scripts/test-safe.sh --target=recovery` passed five PHP assertions and the independent database restore checks. A synthetic finished transaction went through the Laravel projection job. The restored schemas must contain one matching closed bet, provider pointer, currency, wager, award and cumulative XP, in addition to the ledger and audit chain from 14a. The disposable PostgreSQL image warned about unavailable system locales. Locale-sensitive ordering was not evaluated.

### 13d · legacy closed bets

`./scripts/test-safe.sh --target=writes --filter=LegacyProjectionWriteTest` matched both digests. The Go run passed 17 assertions. Two synthetic finished bets were projected by Laravel before importing their existing associations into the test-only link table. Missing links, multiple sources, changed amounts, an orphan and a conflict with imported pointers were refused. Repeating the import and replaying both source IDs through Go left two bets, two entries, seven lifetime XP and no ledger entries. The reference skips unsafe Laravel redelivery. No current bet or XP was adjusted.

The PHP rehearsal runs in a quiescent isolated fixture and validates all records before inserting any links. It deliberately covers one finished wager per bet without a game or session. A grouped wager is unsupported by this rehearsal even if it is valid. Discarding the fixture discards the synthetic import. No production schema or backfill command was introduced.

### 15b · route and middleware inventory

`./scripts/test-safe.sh --target=inventory | diff -u docs/go-route-inventory.md -` matched the regenerated report. Laravel declares Sanctum, admin, geo, internal tracking or throttle middleware on selected routes. CI can now detect changes to these declarations. The report does not verify middleware equivalence or controller checks. The remaining 37 method and path pairs fall into 12 identity, 13 admin integration, 8 payment and bonus, 2 gaming and 2 update operations. Partial implementations such as broadcasting and provider configuration still require independent verification.

### 13e · grouped legacy sources

`./scripts/test-safe.sh --target=writes --filter=LegacyProjectionWriteTest` passed both cases with 35 Go assertions and matching digests. The rehearsal now groups sources by the existing bet pointer and validates session, owner, currency, game mapping, final flag, wager, payout, award and cumulative XP before inserting links. A pending refund, an incorrect refund amount and a different session owner prevented import. After resolution, reverse-order Go replay of four imported rows preserved one closed bet with 700 minor units wagered, 135 paid out and seven XP. No ledger entries were created.

This extends the single-wager fixture in 13d. The importer is a test helper for quiescent synthetic snapshots, with all lifetime XP attributable to the tested bets. It rejects unsupported groups. In particular, it does not migrate open bets, timeouts, rollback histories, other XP sources or in-flight workers. Current production schema, queues, callbacks and operator balances are unchanged.

## 2026-12-15 · local verification through 09y, 10d, 13e, 14b and 15b

| Command or check | Verified outcome |
| --- | --- |
| `./scripts/test-safe.sh --target=laravel` | 86 passed, 1483 assertions |
| `./scripts/test-safe.sh --target=go` | 86 passed, 1890 assertions |
| `./scripts/test-safe.sh --target=both` | 86 passed, 3091 assertions |
| `./scripts/test-safe.sh --target=writes` | 40 per implementation, 983 Laravel and 1099 Go assertions, independent digests matched |
| `./scripts/test-safe.sh` | 377 passed, 3091 assertions |
| `./scripts/test-safe.sh --target=routing` | Nuxt SSR, geo, Chromium CORS, rollback, draining and maintenance passed |
| `./scripts/test-safe.sh --target=recovery` | Verified restored ledger, audit, closed bet, source linkage and XP twice |
| `./scripts/test-safe.sh --target=inventory` | Matched the saved report with middleware. 95 read, 90 write pilot and 37 Laravel only |
| Go formatting, uncached unit tests and vet | Passed |
| Pint, shell syntax and git diff --check | Passed, 78 PHP files checked with Pint |

The suites overlap. `./scripts/test-safe.sh tests/Contracts/BetReplayTest.php tests/Contracts/WithdrawalOutcomeTest.php` reproduced all three unsafe outcomes in 73 assertions. Do not copy those results into parity tests. Resolve uncertain withdrawals, bet replay and presence privacy before any affected handoff. No external provider calls, benchmark, remote CI, production configuration, migration or deployment were performed. Local test containers were stopped. Changes remain in the working tree.

**Resume at 13f.** Check historical timeout closures and delayed delivery in the disposable legacy projection rehearsal. The live financial and gaming workers remain under Laravel ownership.

## 2026-12-16 · 13f · historical timeouts and delayed delivery

`./scripts/test-safe.sh --target=writes --filter='(BetProjection|LegacyProjection)WriteTest'` matched both digests across four cases with 107 Go assertions. For a timeout the importer compares the source timestamps with the original closure, requires strictly more than 600 seconds of inactivity and checks that there is no final flag. The same source can be replayed after a newer open bet exists. Go checks the existing closed bet and award without mutating them, and can still repair the secondary pointer. A changed amount and an unlinked delivery older than the active bet returned 409. No new ledger entry was produced.

Deferred for reconciliation. The available timestamp is the source row creation time. A late new transaction with no reliable association cannot be assigned solely by arrival time. The fixture does not establish a production policy for out-of-order deliveries, missing source identifiers or existing duplicate awards.

### 09z · manual exchange-rate sync

`./scripts/test-safe.sh --target=writes --filter=AdminRatesWriteTest` matched both digests with 32 Laravel and 34 Go assertions. Verified enabled currency selection, no call with one currency, longest valid quote, repeated pairs, decimal text to 12 places, repeated imports, retry on 503 and history retention. The read and write pilots share the latest-rate SQL. The local simulator accepts only a fixed price path. Go rolls back the full batch on a rejected row. No price conversion or live scheduled job was changed.

Deferred. Laravel inserts in batches of 1000 with no outer transaction. The synthetic Go adapter writes the full response atomically. Partial Laravel batch failure, provider data outside database precision, live scheduling and failure telemetry remain unverified.

### 09aa · provider tools and validation

`./scripts/test-safe.sh --target=writes --filter='Admin(Sync|SlotTools|Rates)WriteTest|SessionWriteTest'` matched 10 cases and 310 Go assertions. Verified signed limits and freespin limits, simulator retries and failures, the two unconditional empty lists returned by Laravel, and validation status and start. Recent successful real-session fixtures qualified. Old, failed and demo fixtures did not. Four concurrent Go requests returned the same run and queued one local job. Validation status returns the latest eligible session even if an earlier active job references another session.

Deferred. The two empty lists are current Laravel behavior. No jackpot or voucher integration was inferred. The simulator handles lists, common numeric and string fields and an isolated key. Non-list payloads, real worker execution and live validation remain outside the pilot. Only the test environment reads synthetic session data.

### 09ab · Cpay currency refresh

`./scripts/test-safe.sh --target=writes --filter=AdminCpayRefreshWriteTest` matched both digests with 26 Laravel and 31 Go assertions. Worked through the isolated simulator with a generated fixture credential. Verified denial cases, missing configuration, two pages, a second-page failure with retry, stale removal, retention of a valid pinned ID, an ambiguous network, aliases, metadata override, decimal values and repeated refresh. A forced route update failure rolled back the PostgreSQL 17 merge. No deposit, withdrawal or ledger change was made.

Deferred. Laravel's empty-ID branch deletes the entire cache and clears affected mappings. The pilot refuses incomplete, empty, inconsistent or duplicate-ID snapshots and accepts a bounded number of pages. Reconcile this difference and confirm provider completeness guarantees before any cutover. The behavior of simultaneous refreshes and interactions with existing payment requests is unverified.

### 09ac · GamingDBX manifest and catalog sync

`./scripts/test-safe.sh --target=writes --filter=AdminGamingDbxWriteTest` matched both digests, 61 Laravel and 66 Go assertions. Verified manifest counts, cursor redaction, disabled and unconfigured states, rotation, full and incremental starts, missing committed cursor, conflict and delivery intents. Four concurrent Go starts produced one acceptance and three conflicts.

The PHP fixture reads back its generated encrypted credential with Eloquent and binds a digest to the simulator. The test service checks the binding in SQL and uses a short-lived local manifest ticket. Neither the original key nor the encrypted field is loaded by Go. Rotation invalidates the binding. This is a test adapter, not a production credential service. Real manifest calls, worker behavior, retry limits and encrypted credential ownership remain deferred.

### 09ad · media and catalog cleanup

`./scripts/test-safe.sh --target=writes --filter='Admin(Media|CatalogClear)WriteTest'` matched 112 Laravel and 116 Go assertions. Verified accepted confirmation, access controls, dependent records, scoped cleanup, a simulated foreign key failure, an empty repeat, fake upload URLs, response headers, all scopes, size, expiry, MIME, token ownership, repeated completion and per-user shared throttling across the two upload actions. Only fake objects were used. All 13 previously unregistered admin operations under checkpoint 09 now have local registrations.

Deferred. Laravel deletes the games prefix after committing the database transaction. A storage failure can leave orphaned files. The Go fixture table shares the transaction and cannot reproduce an external storage outage. Upload tickets are opaque, local and incompatible with Laravel encryption. Keep the same owner from presign through completion. Production signing, object store failure recovery and shared middleware remain open.

### 14c · update status and command boundary

`./scripts/test-safe.sh --target=writes --filter='Admin(Update|Media)WriteTest'` matched 192 assertions on each side. Checked offline, demo and ready states, stable version ordering, minimum supported version, role and plan visibility, owner confirmation, rejected and accepted bcrypt passwords, whitelisted commands and separate throttle buckets. Added golang.org/x/crypto for bcrypt. Module verification passed. The mock records status, check, prepare, install and cancel intents without connecting to any updater or retaining the password.

Deferred. The pilot has no installer or signing access. Agent communication errors, actual artifact signatures, draining, shared request locks, non-stable version policy and rollback need a separate disposable installation. Production authorization stays in Laravel.

### 08i · signed-in player email verification

`./scripts/test-safe.sh --target=writes --filter='PlayerEmailWriteTest|ProfileWriteTest'` matched three cases with 702 Laravel and 707 Go assertions. Verified existing token and player binding, malformed and incorrect codes, cooldown, expiry, attempt and resend limits, a verified profile with rank, and single consumption. Four simultaneous Go submissions produced one success. Rejecting a delivery intent rolled back verification and left the challenge usable. Token counts stayed unchanged.

Initial comparison exposed two missing mailer events. Go now records the fallback and send against one incident. The test checks the incident references and compares each delivery with its committed event position because a rolled-back insert still consumes a PostgreSQL sequence value. A missing event reference fails the comparison.

The isolated Go fixture uses bcrypt, a locked challenge row per player and a sealed simulated mailbox. The private key exists only in the PHP test process. No real email or login token is sent. The Go pilot checks player role explicitly and supports the fallback array mailer and fixed test limits only. Laravel cache interoperability, configurable limits, simultaneous use across implementations, live delivery failure and account changes during a challenge remain deferred.

## Deferred issues

Keep these items open when working on unrelated checkpoints. Reproduce them only with disposable records. A successful diagnostic reproduces the observation and does not establish correct behavior.

| Checkpoint | Observation and follow-up |
| --- | --- |
| 08o, 13g | Provider login, profile and game launch use local fixtures. Verify the provider transport, multi-instance state consumption, throttling, geo restrictions and denial behavior before changing ownership. |
| 12c–12f | Verify the actual Cpay signature and key lifecycle. The synthetic HS256 body binding is a test convention. Check receipt conflicts, provider retries, the outbound job and post-commit delivery against the actual queue. Reconcile any dispatched payout before a manual action. |
| 13h–13i | Use durable schema migrations and a worker recovery process before replacing the test receipt and projection tables. Reconcile historical, missing or conflicting sources and pending rollback items. Extend FX checks to inverse pairs, stale quotes and partial reversals. |
| 12b | A missing payout response followed by confirmation preserved the refund. A late failure credited a second refund. Define an uncertain state and reconcile provider receipts against the [posted refunds](../apps/api/tests/Contracts/withdrawal-refunds.sql) before retry or release. |
| 13b, 13f | PHP replay duplicated a finished bet and XP in a test. P09 excludes retrospective review. Check incoming retries against their source and hold ambiguous delayed transactions until their original group is known. |
| 08, 10d | Locate the enforcement points for self-exclusion and deposit limits. Remove member email exposure from shared presence before enabling it in the pilot. |
| 08i–08m | Verify configured limits, role and contact changes, proxy address handling, bcrypt length and version policies, demo mode and real delivery failures. Choose one atomic store per challenge and throttle before sharing across instances. |
| 08n | Verify atomic provider state and exchange consumption, email verification guarantees and existing social account reconciliation before OAuth handoff. |
| 09 | Reconcile existing wallet precision, empty Cpay snapshots and concurrent refreshes. Test partial FX batches, encrypted settings ownership, sync workers and orphaned object recovery. |
| 14 | Check locale-sensitive ordering on matching PostgreSQL images. Verify signed installation, update locks and rollback in an isolated installation. |

```bash
./scripts/test-safe.sh tests/Contracts/BetReplayTest.php tests/Contracts/WithdrawalOutcomeTest.php
```

## 2026-12-16 · 08j · passwordless reference cases

The full Laravel regression passed all 382 tests and 3,166 assertions. Added five PHP cases to [PlayerAuthTest](../apps/api/tests/Feature/PlayerAuthTest.php). The test suite checks expired challenges at resend and verify, the correct code after the attempt limit, renewal past the original expiry, blocked countries after issue and rejection of an admin identity through player registration. Denials check for unexpected account, wallet, token or verification changes. An existing limiter case now alternates identifier case and whitespace. The invalid-code case always differs from the generated code.

These are PHP reference cases. The Go account email verification at 08i requires an existing player token. The unauthenticated start, resend and verify operations are still exclusively in Laravel. PHP reads the challenge and removes it in separate cache operations before the account transaction. Sequential replay coverage cannot prove atomic consumption by multiple instances. Test simultaneous valid submissions, failed account persistence and delivery failures separately.

## 2026-12-16 · regression through 08j, 09ad, 13f and 14c

| Local check | Result |
| --- | --- |
| Write comparison | 53 cases per implementation. 2,067 Laravel and 2,225 Go assertions. Independent digests matched |
| Read contracts | 86 cases in each mode. 1,483 Laravel, 1,890 Go and 3,091 paired assertions |
| Full PHP suite | 382 tests, 3,166 assertions |
| Routing | 12 PHP assertions. Nuxt SSR, geo restriction, Chromium CORS preflight, games rollback, draining, closure and reopening passed |
| Recovery | 5 PHP assertions. Restored both databases and checked ledger, audit, closed bet, source link and XP |
| Inventory | Fresh output matched the saved report. 95 read and 107 write pilot registrations, 20 Laravel only |
| Local checks | Go formatting, module verification, uncached tests and vet passed. Pint passed for 88 files. Shell syntax and git diff --check passed |

The suites overlap. Coverage grew by 17 registrations from 185 to 202 of 222. This measures method and path registration only. No live traffic, real provider calls, remote CI, deployment or load comparison.

**Resume at 08k.** Build the passwordless player email challenge comparison in isolated write fixtures using the PHP reference in 08j. Retain the single-owner requirement through verification. Keep the [deferred issues](#deferred-issues) open.

## 2026-12-16 · 08k · passwordless email challenge

`./scripts/test-safe.sh --target=writes --filter=PlayerPasswordlessWriteTest` matched seven scenarios with 1,445 Laravel and 1,457 Go assertions. Added start, resend and verify routes in the isolated Go command. Covered terms, case and whitespace normalization, masking, renewal, expiry, attempt and resend caps, guest and identifier quotas, country checks after issue, unknown login and admin rejection. PHP Sanctum resolved the Go-issued token, accepted the protected profile request and rejected access after revocation. Registration selected the default enabled currency and provisioned funds wallets with schema defaults. A returning player kept the same identity.

Four simultaneous Go verifications produced one token and one registration. Rejecting the mailbox insert rolled back the send. Rejecting token creation rolled back the account, wallets, progress and events, keeping the challenge valid for a retry. The account and challenge use separate locks. The test mailbox retains only sealed envelopes. No live mail, shared cache or actual credentials were used.

The first run revealed an ambiguous timestamp parameter on returning users. Explicit typing fixed it. The shared IP limiter now preserves the current count on rejected requests even when switching between the two route limits. A regression case interleaves verify and resend up to the higher threshold.

Deferred. The Go transaction groups consumption, account, audit and session creation. PHP removes its cache entry before the account transaction. Reconcile failure handling, shared throttle storage, custom limits, trusted proxy boundaries, non-default token prefixes, unusual email syntax and live delivery before ownership changes. The test fixtures are not a production schema.

### 08l · simulated phone challenges

`./scripts/test-safe.sh --target=writes --filter='Player(Passwordless|Email)WriteTest'` matched 11 cases with 2,324 Go assertions. Verified Nigerian national, local and international forms, masking, invalid prefixes, phone-only registration, subsequent login and unchanged wallets. A settings change left the existing challenge on the original channel. Failed initial delivery issued no challenge. A failed resend preserved the previous code. The comparison uses a PHP SmsSender fake and sealed Go fixtures. No SMS gateway is connected. Live message text and external delivery guarantees remain deferred.

### 08m · administrator identity and demo registration

`./scripts/test-safe.sh --target=writes --filter='AdminAuthWriteTest|PlayerEmailWriteTest'` matched seven cases with 1,718 Laravel and 1,737 Go assertions. Added four admin operations in the write pilot. The synthetic profile starts with demo registration disabled. Clients cannot enable it. Checked credentials, role, unverified status, registration, duplicate rejection, expiry, cooldown, resend and attempt caps, code replay, token revocation, audit and delivery intents. No wallets or player rank were created.

The first cross-runtime check rejected the Go bcrypt marker. The fixture now uses the PHP bcrypt marker on new hashes. PHP authenticated a Go-created admin and Go authenticated a PHP-created admin. A player-purpose code was refused by the admin verifier. A forced token insert failure rolled back verification. Four parallel verifications issued one token.

Deferred. Laravel demo registration stores the submitted email while verification lowercases it. Establish a case and collision policy before transferring accounts. Go rejects passwords above bcrypt's 72-byte input limit. Confirm compatibility with any other configured algorithms, password policies, live delivery, protected demo configuration and rate limits. Keep these endpoints on the internal test network.

### 08n · OAuth reference cases

The full PHP suite passed 387 tests and 3,304 assertions. Added five Laravel tests with simulated Google and Facebook responses and blocked stray HTTP requests. Verified mismatched provider, state expiration at 601 seconds, missing authorization code, replay after rejection and success, token endpoint failure, missing token, missing profile ID and missing email. The Facebook fixture exercises nested avatar data, normalized email and a 301-second exchange expiry. A role change blocked exchange and the code remained consumed after the role changed back. No live OAuth requests were made.

Deferred. The PHP service records a successful callback before issuing the final session. The cache reads and deletes need a separate concurrent check. Confirm the provider's guarantees about verified email and the treatment of callbacks containing a provider error before transferring ownership. Preserve the existing unique social link and reconcile accounts before real data movement. These five tests are PHP references. The three OAuth routes remain in Laravel.

## 2026-12-16 · regression through 08n

| Local check | Result |
| --- | --- |
| `--target=writes` | 67 cases per backend, 4,707 Laravel and 4,906 Go assertions. Independent response and state digests matched |
| `--target=laravel`, `go`, `both` | 86 cases in each mode with 1,483, 1,890 and 3,091 assertions respectively |
| Full PHP suite | 387 tests and 3,304 assertions |
| Routing and recovery | 12 routing assertions, Nuxt SSR, country block, Chromium CORS, rollback, draining, closure and reopening passed. Five recovery assertions and both database restores passed with ledger, audit, closed bet, source link and XP checks |
| Inventory | Freshly generated output matched the saved report. 95 read and 114 write pilot registrations, 13 Laravel only |
| Local checks | Go formatting, module verification, uncached unit tests and vet passed. Pint passed for 91 PHP files. Shell syntax and git diff --check passed |

The suites overlap. Seven more method and path pairs are registered in the pilot. Real provider integrations, traffic, remote CI, load comparison and deployment were outside this run. Local test containers were stopped. Changes remain in the working tree.

**Resume at 08o.** See the [OAuth comparison plan](go-migration.md#oauth-comparison-to-implement-at-08o) and [deferred issues](#deferred-issues). The remaining 13 registrations comprise three OAuth, eight payment and bonus, and two game operations.

## 2026-12-16 · 08o and 13g · OAuth and signed-in launch

`./scripts/test-safe.sh --target=writes --filter=OAuthWriteTest` matched three cases and 86 assertions per backend. Tested both provider redirects, callback binding, registration, returning login, replay, expiry, role change, PHP token lookup and four simultaneous Go exchanges yielding one session. Go uses one-time synthetic provider profiles keyed by the digest of the fixture code. State and exchange receipts are stored as digests. Live provider token and profile transport remains deferred.

`./scripts/test-safe.sh --target=writes --filter=SessionWriteTest` matched ten cases and 119 Go assertions. Added signed-in demo and real-mode launch with a test merchant, funds wallet requirement and failed provider response. Verified signed simulator calls, audit details, deliveries and session outcomes. No live play.

## 2026-12-16 · 12c–12e · Bonus, payment and address commands

`./scripts/test-safe.sh --target=writes --filter=FinancialWriteTest` matched three cases and 98 assertions per backend. Compared bonus activation, queue advancement, offered cancellation, ownership, deposit replay, precision errors, withdrawal approval, rejection, refund and insufficient funds. The address lookup uses paged local Cpay currency and wallet responses and reuses the saved address. The Go test queue holds approved withdrawals locally. No payout worker is enabled.

Deferred at 12d. Laravel's queue fake observes an extra pair of attempted dispatches on insufficient funds even though the transaction rolls back. The contract checks these separately and compares committed deliveries by order. Verify real after-commit behavior before enabling workers. Keep ambiguous or already dispatched payouts out of automatic refund paths.

## 2026-12-16 · 12f and 13h · Provider receipts

`./scripts/test-safe.sh --target=writes --filter='FinancialWriteTest|SlotHookWriteTest'` matched 6 cases on both sides, 174 Laravel and 181 Go assertions. Verified Cpay initial detection, confirmation, duplicate and unmatched receipts, expired tokens, withdrawal success and failure, refund events and dispatch intents. The Go fixture requires an authenticated HS256 token bound to the encrypted body. The PHP reference accepts a different trust model. Verify the actual provider protocol before any handoff. A dispatched withdrawal requires an exact external order, amount, currency and pending debit. Ambiguous settlements require reconciliation.

The signed Slotegrator form tests cover timestamp, nonce, invalid signature, balance, bet, win, refund, rollback, replay, precision and insufficient funds. A forced projection failure after the main commit followed by a retry preserved one debit and one projection intent. The main receipt and secondary projection queue are test-only tables. The PHP queue fake also observes attempted ledger delivery on rejected bets. Assert that pair separately and compare committed events by position. No real merchant request, worker or funds were used.

## 2026-12-16 · 13i · Currency conversion and early refunds

`./scripts/test-safe.sh --target=writes --filter=SlotHookWriteTest` matched all four scenarios, 67 Laravel and 72 Go assertions. Verified replay after the main database commit, pending refund resolution on bet arrival and the original stake rate through a subsequent quote change. The Go path rounds exact rational amounts to minor units, restores the original posted amount on reversal and returns the balance using the current quote.

`./scripts/test-safe.sh --target=inventory` found 222 method and path pairs. Both pilot registries combined cover 95 reads and 127 stateful operations with zero Laravel-only pairs. This measures registration. Keep Laravel as production owner.

## 2026-12-16 · 15c · All HTTP registrations and local regression

The final 13 registrations comprise three OAuth operations, two bonus commands, five address and payment operations, signed-in game launch and two webhooks. See [the complete inventory](go-route-inventory.md) and [the comparison matrix](go-migration.md#reproduce-the-write-pilot).

| Local command | Result |
| --- | --- |
| `./scripts/test-safe.sh --target=writes` | 82 cases per backend, 5,044 Laravel and 5,250 Go assertions. Independent digests matched before the additional payment guards below |
| `./scripts/test-safe.sh --target=laravel` | 86 cases, 1,483 assertions |
| `./scripts/test-safe.sh --target=go` | 86 cases, 1,890 assertions |
| `./scripts/test-safe.sh --target=both` | 86 cases, 3,091 assertions |
| `./scripts/test-safe.sh` | 387 PHP cases, 3,304 assertions |
| `./scripts/test-safe.sh --target=routing` | 12 PHP assertions, Nuxt SSR, Chromium, CORS preflight, geo denial, rollback and maintenance transitions passed |
| `./scripts/test-safe.sh --target=recovery` | 5 assertions and restore of both disposable databases passed. Verified ledger, audit, closed bet, source link and XP |
| `./scripts/test-safe.sh --target=inventory \| diff -u docs/go-route-inventory.md -` | Output matched the saved 222 pairs |
| Local static and unit checks | Go formatting, module verification, uncached unit tests and vet passed. Pint passed for 94 PHP files. Shell syntax and git diff --check passed |

The suites overlap. No load comparison, external providers, production credentials, remote CI, release or change of traffic ownership was involved.

### Final payment guard checks

After the broad regression, reran `./scripts/test-safe.sh --target=writes --filter=FinancialWriteTest`. All 4 cases matched with 132 Laravel and 146 Go assertions. Go additionally rejects changed withdrawal destinations on retry, reserved refund and provider keys, wrong signing keys and altered ciphertext. A late failure after confirmation is retained for reconciliation without changing the confirmed request or posting a refund. Wallet address requests require an owned funds wallet. Request IP, user agent and provider attribution come from the request and resolved route. These stricter safeguards need a compatibility decision before a switch.

**Resume at 12g and 13j.** Start with [deferred issues](#deferred-issues), especially uncertain payouts, provider verification and missing or conflicting game reversals. Prepare durable replacements for the test tables and an explicit recovery worker before transferring ownership. The pilot has no unregistered HTTP paths. The working tree contains the code, tests, plan and inventory. Test containers were stopped.

## 2026-12-16 · Transition planning

The [new transition plan](go-transition-plan.md) is a draft for step-by-step discussion. Start with P01 and decide whether the end state includes retiring PHP workers, scheduling and migrations. Technical follow-ups 12g and 13j remain open under P08 and P09. No implementation or production switch was authorized by this planning step.

## 2026-12-16 · P01 agreed · Full Go

The owner selected **B** in the [transition plan](go-transition-plan.md). Go will own the HTTP API, jobs, scheduler, WebSocket service, migrations and operational commands. Installation, updates and recovery must work without PHP. Keep Laravel and its test suite as an isolated reference. P12 is mandatory before release. The service layout and release method remain open. No runtime change was made.

**Next discussion P02** — Agree on API compatibility and the treatment of known differences, including withdrawal retries with a changed destination.

## 2026-12-16 · P02 agreed · API compatibility and documented fixes

The owner selected **B** in the [transition plan](go-transition-plan.md). Preserve the API, both clients and existing PostgreSQL databases. Keep PHP comparisons and document and test intentional corrections. The decision establishes the policy. Individual [deferred issues](#deferred-issues) still need evidence and resolution.

For withdrawal retries, the pilot [contract](../apps/api/tests/Contracts/FinancialWriteTest.php) compares identical retries against Laravel and checks the Go conflict response and ledger count for a changed destination. Verify client handling of HTTP 409 before release. This planning step changed documentation only.

**Next discussion P03** — Decide whether to run reads and writes in one Go HTTP process with separate database roles or in separate processes.

## 2026-12-16 · P03 agreed · Modular monolith

The owner selected **B** in the [transition plan](go-transition-plan.md). One release image will provide the Go binary with api, worker, scheduler, websocket and migrate commands. Reads and commands share an HTTP process with separate database pools and roles. Keep PostgreSQL and Redis. This is a design decision. No code, deployment or routing changed.

**Next discussion P04** — Choose the first public read for a local switch and rollback. [PublicLanguageTest](../apps/api/tests/Feature/PublicLanguageTest.php) checks empty and sorted results. The games route already has [browser search](../docker/catalog-test/browser.mjs) and [rollback](../docker/catalog-test/phases.mjs) coverage in the pilot.

## 2026-12-16 · P04 agreed · Local backend switching

The owner selected **C** in the [transition plan](go-transition-plan.md). Run Laravel and Go in parallel locally and use nginx to switch the player and admin clients together. Compare equivalent isolated fixtures and never duplicate a write across backends. The previous games rollback exercise covers a narrower case. The full switch remains to be implemented and verified. Only documentation changed.

**Next discussion P05** — Decide which existing Sanctum tokens remain valid at handoff and how unfinished OTP and OAuth flows should be handled. The [pilot access check](../apps/api-go/internal/access/access.go) validates stored tokens without updating usage metadata. Full lifecycle verification remains open.

## 2026-12-16 · P05 agreed · Fresh login for both roles

The owner selected **C** in the [transition plan](go-transition-plan.md). At handoff, players and administrators must sign in again on all devices. Restart unfinished login OTP and OAuth flows. Rehearse server-side revocation, private channel reauthorization and rollback without restoring access through old credentials. No tokens or sessions were changed during planning.

**Next discussion P06** — Choose the durable queue and worker model. The [worker configuration](../docker/api/supervisord-worker.conf) lists slotegrator-transactions, rules, default and slotegrator-images. The [queue configuration](../apps/api/config/queue.php) permits an environment override. Verify the active driver and pending jobs before a future handoff. Account for the 120-second worker timeout and the 90-second default retry interval when testing overlapping attempts.

## 2026-12-16 · P06 agreed · PostgreSQL outbox and Redis Streams

The owner selected **B** in the [transition plan](go-transition-plan.md). The business transaction persists the durable job in PostgreSQL. Redis Streams delivers it to Go workers. The plan includes redelivery, recovery after Redis loss, separate handling for uncertain payouts and a legacy queue reconciliation procedure. No jobs, queues, workers or databases were changed.

**Next discussion P07** — Choose the first group for verification on the standalone API. The [route inventory](go-route-inventory.md) includes catalog edits, player wallet selection, media uploads and provider synchronization. Financial settlement and game callbacks remain separate checkpoints.

## 2026-12-16 · P07 agreed · Internal operations first

The owner selected **B** in the [transition plan](go-transition-plan.md). Verify internal PostgreSQL operations across all seven groups with synthetic fixtures before connecting external services individually. Preserve PHP comparisons and check committed effects in both phases. Only the plan and journal changed.

**Next discussion P08** — Decide how to resolve a lost payout response. The [12b diagnostic](../apps/api/tests/Contracts/WithdrawalOutcomeTest.php) reproduced both a confirmed withdrawal with an existing refund and a second credit on late failure. Establish one refund decision per withdrawal across the worker and webhook. Keep the case open when the provider outcome is uncertain.

## 2026-12-16 · P08.1 clarification · Submission with no response

The owner considers a submission without a response unsuccessful. The current Laravel exception path marks an eligible withdrawal failed and issues a refund. The 12b diagnostic explicitly simulates acceptance followed by a lost response and injects its own late receipt. Actual Cpay behavior and lookup support have not been verified. No polling interval or new status was agreed. Refund timing after a possible submission remains open. No runtime changes.

## 2026-12-16 · P08.1 agreed · Withdrawal failure and one refund

The owner confirmed the [withdrawal policy](go-transition-plan.md). After the configured request attempts, no response or provider rejection means failed and an immediate refund once. Acceptance means processing and confirmation means confirmed. Use a single refund key per withdrawal across the worker and webhook. No new statuses or periodic status checks. This supersedes the earlier proposal to hold such refunds pending reconciliation.

The 12b duplicate-credit case needs regression coverage for concurrent handlers and legacy refund keys. A late confirmation after a refund remains a separate external settlement risk. Preserve the receipt and audit evidence. The test simulated this sequence. No live provider behavior was verified. Documentation only, no payment or runtime changes.

**Next discussion P08.2** — Manual approval uses a default-currency threshold and compares it with wallet minor units. Decide how to handle wallets with different precision and value.

## 2026-12-16 · P08.2 agreed · Default-currency withdrawal threshold

The owner selected **B** in the [transition plan](go-transition-plan.md). With threshold checks enabled, convert the withdrawal to the default currency for comparison at creation. Require manual approval at or above the threshold and when a necessary quote is unavailable. Pin the rate and decision for retries. The wallet posting stays in its original currency. This decision changes the planned comparison across currencies. Only documentation changed.

**Next discussion P08.3** — The Laravel schedule declares hourly exchange-rate synchronization. The lookup does not enforce a maximum quote age. Decide when a stored quote becomes unusable for automatic approval.

## 2026-12-16 · P08.3 agreed · Latest available rate

Use the last available rate at withdrawal creation to compare the amount with the default-currency limit. Quote age alone does not require manual approval. The existing sync schedule stays unchanged. If conversion is required and no usable quote exists, follow P08.2. Only the plan and journal changed.

**Next discussion P09** — The [Laravel replay diagnostic](../apps/api/tests/Contracts/BetReplayTest.php) reproduced a second bet and a second XP award from the same completed transaction on synthetic data. Decide how to handle any historical duplicates detected during reconciliation. No live records were inspected.

## 2026-12-16 · P09 agreed · Incoming events only

The owner excluded retrospective work on existing bets and XP. This supersedes earlier proposals for historical reconciliation, reports and corrections. Preserve existing records. Test new deliveries, including retries of completed operations, and recover incomplete writes without duplicate ledger effects, bets or awards. Only the planning documents changed.

**Next discussion P10** — Select the Laravel release baseline for direct upgrades to Go. Retain the fresh-install and rollback rehearsals.

## 2026-12-16 · P10 agreed · Clean Go installation only

The owner selected **A** in the [transition plan](go-transition-plan.md). The first Go release targets a fresh installation with two empty PostgreSQL databases and separate Redis state. Earlier proposals for upgrading Laravel in place, importing data, draining Laravel jobs and switching existing installations are out of scope. Laravel remains an isolated reference for the P04 comparison. Existing installations and their records remain untouched. Only documentation changed.

**Next discussion P11** — Choose whether player access opens automatically after successful readiness checks or requires explicit operator activation.

## 2026-12-16 · P11 agreed · Automatic first launch

The owner selected **A** in the [transition plan](go-transition-plan.md). A successful clean installation opens the player site automatically without an operator activation step. Test failed installation separately and preserve any later maintenance setting on restart. Only the plan and journal changed. No service was started or exposed.

**Next discussion P12** — Agree on the frequency of full PHP-free installation and recovery checks. Keep the Laravel contract runner separate from the candidate runtime.

## 2026-12-16 · P12 agreed · Verification schedule

The owner selected **C**. Run fast checks on every pull request, with full checks for infrastructure changes and before each release. Keep the PHP reference suite separate from the Go installation. The existing workflow files were reviewed. Neither CI nor runtime code changed during this decision. No candidate build, CI run, publication or deployment was performed.

**Planning complete** — P01–P12 decisions are in the [transition plan](go-transition-plan.md). Implementation and acceptance remain open. Suggested first implementation task is the P03 Go entry point with a minimal P10 bootstrap on empty disposable databases. Retain the pilot as a working comparison baseline. Use this journal for test evidence and unresolved issues.

## 2026-12-16 · Standalone implementation checkpoint 1

- Split the pilot entry points from shared Go reads and commands. Added the five casino commands, Go-owned PostgreSQL migrations, role grants, static installation data and an isolated Compose definition.
- Added Redis Streams dispatch from PostgreSQL, private channel authorization and an initial runtime selection of handlers. External money movement stays disabled. The pilot inventory is not a standalone readiness claim.
- Implemented creation-time approval decisions using the last available rate without a freshness cutoff. No historical records are converted. Go package tests and vet passed before assembling the container checks.
- Next verification covers both databases from empty, refusal of an occupied schema, repeated migration, read-only credentials, HTTP, events, recovery and PHP contract regression. No deployment or load comparison.

## 2026-12-16 · Standalone implementation checkpoint 2

- The isolated image accepted two successive clean installation passes, rejected a foreign table and missing read credentials, and ran all five processes without PHP. Tested read denial, admin login, old token rejection, private dashboard authorization, a settings update, rules and broadcast jobs, worker restart and a dump/restore into two separate databases.
- Fixed SQLSTATE 42P01 on startup by checking role grants using relation OIDs. Both pilot write suites passed individually (82 cases each), but response digests differed on financial-6 and financial-9. Internal approval metadata had leaked into admin review JSON. Kept it in the databases and excluded this field from admin responses. Rechecking the contract.
- Added checks on every pull request and a reusable full workflow for infrastructure and tag builds. Existing release images remain unchanged. No publication has run.

## 2026-12-16 · Standalone implementation checkpoint 3

- PHP reference, Go read pilot and dual mode each passed 86 cases (1,483 / 1,890 / 3,091 assertions). The 82 write cases on each backend now match after preserving the admin JSON contract. Full PHP regression passed 387 cases / 3,304 assertions. Pilot routing, Nuxt, Chromium and isolated restore checks passed.
- Standalone payout acceptance exercised no response, rejection, confirmation, two simultaneous job deliveries, concurrent failure and webhook, historical quote eligibility, missing quote, inverse and direct pairs, the equality boundary and a changed-rate replay. The restored synthetic balance matched. Cpay has not been contacted. The signed callback envelope still requires provider confirmation.
- The standalone router now lists the same 222 API patterns after normalizing parameter names. Availability depends on configuration. Disabled updater mode preserves read access and denies update actions. Direct dummy deposits are deliberately unavailable. The new PostgreSQL image store is a local implementation. R2 parity remains open.
- Added first-pass sync workers for Slotegrator and GamingDBX, separate endpoints for OAuth, catalog, rates, launches, and Cpay. Remaining checks include page replay and cancellation, storage, throttles, the whole-backend switch and a second regression pass after moving the test queues.

## 2026-12-16 · Standalone implementation checkpoint 4

See the [runtime guide](go-runtime.md) for reproduction and recovery. All data and external responses in these checks were synthetic. No live traffic changed.

- The second write run after queue isolation passed 82 cases per backend with matching response digests (5,044 Laravel and 5,262 Go assertions). The financial-6 and financial-9 differences are resolved. Reran focused payment, game, provider, rate and rule contracts after further worker changes. Inventory regeneration matched the saved 222 route pairs. These checks cover selected behavior, not all branches on all routes.
- Go checks passed for module integrity, formatting, tests and vet. Pint passed for 95 files. The admin suite passed 10 tests and the player suite passed 7. Both test scripts passed shell syntax checks.
- The standalone checks passed for concurrent OTP exchange, expiry, throttling, upload and completion, dashboard subscriptions, rule and bonus effects, repeated catalog pages, cancellation and synthetic provider responses. Changed the rate fixture to ETHUSDT to leave BTC eligible for the missing-rate case. Disabled implicit HTTP body replay on payout submission to keep the tested no-response path at two attempts and one refund. Outbound withdrawals are disabled by default.
- Signed game receipts passed through the HTTP service and worker. Duplicate bets and wins did not add an extra bet or XP entry. A changed amount was refused. Checked rollback, stream loss, redelivery, restart and maintenance. After restoring into two new databases the fixture had 99,000,000 minor units, one closed bet, one XP entry and one linked game. Compared the migration records, outbox counts and settings audit event. Closed the restored site and cleared copied credentials.
- The final `./scripts/test-go-runtime.sh --switch` exited successfully. Chromium and Nuxt exercised Laravel → Go → Laravel with fresh sessions, SSR, a blocked country, preflight, search, administrator login and independent state. Both services ignore the proposed name change on the tested endpoint. The probe now writes and verifies horizontal_logo_url.
- The separate candidate Compose definition passed configuration validation. Hosted CI, signed distribution, installation from a verified release and managed upgrades are still open. The existing publishing path remains on Laravel.

### Follow-up before accepting a release

1. Confirm Cpay authentication, rotation, callback signatures, late outcomes and reconciliation with an approved sandbox. Verify real delivery and failure behavior for OAuth, mail, SMS, rates, game launches and both catalog feeds. No external provider was contacted.
2. Finish the route-by-route access and financial review, including player limits and self-exclusion, delayed reversals, provider metadata, catalog linking, private channel coverage and recovery across multiple processes. Review PostgreSQL media storage against the required object store. OTP delivery currently runs inline with hashed challenges in PostgreSQL.
3. Exercise operator ingress, the signed Go release path, installer, upgrade and recovery without PHP, then record hosted workflow results. Keep managed updates and live payments disabled until accepted. Historical imports, historical rate reconstruction and the load comparison are excluded.

## 2026-12-16 · Standalone implementation checkpoint 5

- Added a P10/P11 failure rehearsal to the [standalone test](../scripts/test-go-runtime.sh). A copy of the migrated Slotegrator database and an empty main database simulate interruption between commits. The API refused to start. Repeating migration preserved the Slotegrator checksums and installation times, provisioned one admin and opened the new main installation.
- P12 now checks that the runtime runs unprivileged and common PHP tools are absent. After recovery the API starts on the restored databases and a separate Redis. Verified HTTP 503 while closed, public bootstrap after reopening, denial of a synthetic stale token, fresh administrator login and authenticated job status. The copied token count fell to zero before startup and became one after login. Full multi-instance revocation testing remains open.
- Go tests, vet, shell syntax and the expanded switch rehearsal passed. All checkpoint 4 release follow-ups still apply.

## 2026-12-16 · v0.3.0-rc.1 preparation

- The [Go release workflow](../.github/workflows/publish-go-candidate.yml) uses a separate prerelease channel, excludes RC tags from the Laravel publisher and leaves the stable image tags alone. It requires the migration contracts, builds and tests the distribution images and signs the three image digests plus the operator Compose checksum.
- The [release rehearsal](../scripts/test-go-release.sh) passed on disposable databases with a private Redis. Both Nuxt runtime images, new administrator login, synthetic settings change, blocked country, SSR and Chromium search passed on the Go operator topology. Added Docker CLI and the Compose plugin for two existing configuration checks in the offline test container. All 22 operator tests passed, including six new candidate tests with ephemeral signing material. Actionlint checked the workflows.
- The [verification guide](go-runtime.md) describes the candidate boundary. No stable upgrade or deployment is included. Registry publication and the actual signature require the hosted run. External provider and financial acceptance remain open.

## 2026-12-16 · v0.3.0-rc.1 published and verified

- Published [v0.3.0-rc.1](https://github.com/TsadaLabs/casino/releases/tag/v0.3.0-rc.1) from commit `41289e933235d074f69682b4b39f4952294d0237` as a GitHub prerelease. Only the tag was pushed. Stable v0.2.2, main and operator deployments remain unchanged.
- The [hosted release run](https://github.com/TsadaLabs/casino/actions/runs/49797218970) passed fast checks, full contract comparison, candidate installation and publication. GHCR returned `denied` during the initial API push and later during the admin push. Repeating failed jobs succeeded on the third attempt without changing permissions or the tag. Use the final signed digests below because each attempt rebuilt and tested the images.
- Downloaded the three release assets. Verified the publisher signature, source revision, version and Compose checksum. Direct registry inspection confirmed all three version tags matched the final signed manifest.

| GHCR package | Verified digest |
| --- | --- |
| tsada-go-api | `sha256:6a8dc18cf2c64e0a7a32fdc180694538811579d990c14cf927ede50f7a2380c4` |
| tsada-go-frontend | `sha256:b7ee2ff11d2bf6795640917a1f44d5b73cd6325ca99ef4055069b765e80745d2` |
| tsada-go-admin | `sha256:d5688590d4ec5a60f8239699de8304c80c5c845d47e7b93928efd7ac0ef52e7a` |

Evaluation remains limited to fresh, separate infrastructure and synthetic operations. Real provider acceptance, production readiness and managed upgrades remain open.

## Local Compose defaults to Go

- The default project starts PostgreSQL, Redis, one-shot migrations, the Go API, worker, scheduler and WebSocket server, both Nuxt clients and nginx. The PHP comparison runner is available through the test profile. The stable Laravel installer and publisher use the original base file under its new repository name, `docker-compose.laravel.yml`, retaining the existing on-host filename and checksum.
- Tested the first start and a full stop/start in a disposable project. Fixed the PostgreSQL initialization script on noexec bind mounts. Verified the same ten services with implicit and explicit Compose files, 222 routes, public bootstrap, administrator authentication after restart, a single administrator, CORS preflight and HTTP 101 through nginx. Removed the disposable project and its volumes afterward.
- The operator suite passed 23 tests. The release rehearsal passed with Chromium and both clients. The focused PHP/Go language comparison passed 2 tests and 15 assertions. No release, live host or provider changes.
