# Standalone Go backend

Updated 2026-12-16. The [transition plan](go-transition-plan.md) records the decisions. The [migration journal](go-migration-log.md) records runs and open work. Laravel still owns live traffic. The Go installation is an isolated candidate.

## Verify the Go release candidate

The [candidate workflow](../.github/workflows/publish-go-candidate.yml) publishes only Go prereleases. The Linux AMD64 API, player and admin images have separate package names and version tags. The stable updater ignores this channel. The existing `casino setup` command installs Laravel. Do not point a Go candidate at existing data or use production accounts, provider credentials or real funds.

Use a trusted copy of the verifier and the publisher public key in `infra/operator`. Keep the key independent of the downloaded bundle. In an empty directory for assets, obtain the three files from the same GitHub prerelease. Verify the expected version from the repository root before using the Compose definition.

```bash
set -e
gh release download v0.3.0-rc.1 --repo TsadaLabs/casino --dir bundle \
  --pattern go-release.json --pattern go-release.json.sig --pattern go-candidate.yaml
python3 infra/operator/go_release.py verify v0.3.0-rc.1 bundle > bundle/images.env
```

The verifier checks the signature, version, image repositories, digest format and Compose checksum. Its output contains only the version and three digest-pinned image references. Stop on any error. Supply the separate environment described below through the operator environment. Do not override the image references or version. Run the signed template in a dedicated Compose project on isolated infrastructure. The template exposes no host ports. Supply an ingress on its network for the clients, API and WebSocket endpoint.

```bash
unset CASINO_IMAGE CASINO_ADMIN_IMAGE CASINO_FRONTEND_IMAGE CASINO_VERSION
docker compose -p casino-go-rc --env-file bundle/images.env -f bundle/go-candidate.yaml pull
docker compose -p casino-go-rc --env-file bundle/images.env -f bundle/go-candidate.yaml up -d --wait
```

To stop evaluation, use the same project and template with `down`. PostgreSQL and Redis are external and remain intact. Do not attach this data to a Laravel instance.

## Reproduce the checks

Run these commands from the repository root. Docker Compose, OpenSSL and the project test dependencies are required. Run one PHP suite at a time.

```sh
./scripts/test-go-release.sh v0.3.0-rc.1
./scripts/test-go-runtime.sh
./scripts/test-go-runtime.sh --switch
./scripts/test-safe.sh --target=inventory | diff -u docs/go-route-inventory.md -
./scripts/test-safe.sh --target=writes
./scripts/test-safe.sh --target=both
./scripts/test-safe.sh --target=routing
./scripts/test-safe.sh --target=recovery
./scripts/test-safe.sh
```

The release check builds and boots the exact three image targets on a private network with a fresh PostgreSQL pair and Redis. It verifies the operator service dependencies and uses Chromium to test both clients. It tests the release verifier with an ephemeral key and rejects tampering.

The standalone command builds the [runtime image](../apps/api-go/Dockerfile) and a separate test image. It starts two disposable PostgreSQL databases, an occupied sentinel database and Redis on a private network. It uses no PHP process, no host ports, no persistent application data and no operator credentials. Expected negative probes produce startup errors for the occupied database, incomplete installation and missing read configuration. A separate pair reproduces the state between database commits. The retry must preserve the original Slotegrator migration times and checksums, create one administrator and finish in open mode. Recovery starts the API against both restored copies with a separate empty Redis, checks maintenance before reopening, and verifies a fresh administrator login. The harness stops and removes its own Compose project on exit. Test signing material and administrator credentials are generated in memory for that run.

The switch command also starts a guarded Laravel reference with its own PostgreSQL pair. The [nginx switch](../docker/go-test/proxy.conf) sends the entire request to one upstream and disables retries. The same Nuxt player and admin builds exercise Laravel, then Go, then Laravel. Each leg starts a new browser session. The test checks SSR, a blocked country, browser CORS, administrator login and independent logo changes. It never routes a write to both databases.

The PHP comparison uses shared Go modules through two test commands. It exercises more fixtures than the standalone rehearsal. The [inventory check](../apps/api/tests/Contracts/route-inventory.php) also reads the actual standalone registrations from `casino api -list-routes`. All 222 Laravel method and path pairs match by normalized parameter name. A registration alone proves neither external provider compatibility nor release readiness.

## Processes and configuration

The [candidate Compose definition](../infra/operator/go-candidate.yaml) describes a separate installation with operator-supplied image references, two PostgreSQL databases on one cluster, dedicated Redis and an external ingress. It exposes no host ports. Supply independently verified images and inject configuration at runtime. The current publisher and managed updater still target Laravel. The candidate Compose file does not verify signatures.

| Process | Responsibilities | Required inputs |
| --- | --- | --- |
| `casino migrate` | Check both databases, apply embedded SQL, seed reference data and create the first verified administrator | `CASINO_MIGRATE_DSN`, `CASINO_SLOTS_DATABASE`, `CASINO_READ_ROLE`, `CASINO_WRITE_ROLE`. First run also needs `CASINO_ADMIN_EMAIL` and `CASINO_ADMIN_PASSWORD` |
| `casino api` | Serve all read and command routes on one listener | `CASINO_READ_DSN`, `CASINO_WRITE_DSN`, database name, Redis, allowed origins and WebSocket key pair |
| `casino scheduler` | Publish incomplete work, expire challenges, coordinate hourly rates and incremental catalog jobs | Write DSN, database name, Redis and enabled feed endpoints |
| `casino worker` | Consume separate event, projection and payment streams | Write DSN, database name, Redis and corresponding provider configuration |
| `casino websocket` | Authorize private subscriptions, recheck tokens and deliver dashboard events | Read DSN, database name, Redis, origins and WebSocket key pair |

Use PostgreSQL URLs with explicit host, user and database. Provision two distinct nonprivileged login roles and a separate migration owner. Runtime accounts cannot change the migration history or availability mode. The service validates the migration filenames and checksums, checks privileges and requires Redis before serving. `GET /up` probes dependencies. `GET /ops/jobs` requires a verified admin and returns counts and age by queue kind without job bodies.

Use `CASINO_REDIS_URL` for a dedicated Redis instance. `CASINO_ORIGINS` lists exact comma-separated origins. Set `CASINO_WS_KEY`, `CASINO_WS_SECRET` and the public `CASINO_WS_HOST` for the clients. The ingress must overwrite country and client IP headers. Trust only its explicit CIDRs in `CASINO_TRUSTED_PROXIES`. Untrusted forwarding headers are removed. A missing country retains the reference behavior. Review edge enforcement before release.

### Integration boundaries

- `CASINO_PUBLIC_API_URL` and `CASINO_PLAYER_URL` select HTTPS callback origins. OAuth uses operator-provided Google or Facebook client IDs and secrets, one-time state and one-time exchange tickets. The public provider ID must agree with the installed configuration. Never send provider secrets through the admin catalog API.
- Email uses authenticated implicit TLS SMTP or the optional Resend key. SMS uses the configured Termii origin, key, sender and channel. The login tests capture synthetic codes in memory. PostgreSQL stores hashed challenges and transactional counters. Redis supplies the shared admin throttle and short-lived subscription grants. No Laravel sessions or pending challenges are imported.
- `CASINO_SLOT_URL`, merchant ID, merchant key and `CASINO_LAUNCH_ORIGINS` control Slotegrator. The GamingDBX URL and key enable catalog access. The rates endpoint must provide the ticker price API. Credentials and destinations come from process configuration. Feed workers commit a page and the next work item together. The catalog linker only accepts unique publisher and title matches.
- The standalone image store persists authenticated upload tickets and bounded objects in PostgreSQL. The admin receives an upload URL and a one-time header. The object stays private until completion verifies ownership, size and MIME. Route `/storage/` to the API. External R2 storage and its cleanup policy remain open.
- Cpay requires an explicit HTTPS endpoint and keys. Outbound withdrawals additionally require `CASINO_CPAY_WITHDRAWALS=enabled` in both API and worker. Keep this disabled until the integration is verified. The API does not credit player-created dummy deposits. The managed updater reports disabled and rejects install actions.

## Failure and recovery

1. Start with empty main and Slotegrator databases. The installer uses advisory locks and per-database transactions. If the Slotegrator commit succeeds and the main commit is interrupted, rerun the same migration image against the same pair. It verifies recorded checksums and finishes the remaining work. Stop on any unknown schema or checksum error. Never wipe a failed installation to force a retry.
2. On first installation the database initializes `casino_availability.mode` to `open`. The clients depend on a healthy API. Repeated migrations leave an operator's maintenance decision intact. `draining` rejects new client operations while continuing Cpay and Slotegrator balance, win, refund and rollback callbacks. `closed` returns 503 except for health probes. Only the database owner should change the singleton mode.
3. PostgreSQL owns work completion. Redis messages only carry job IDs. The scheduler republishes missing work after a minute. A consumer claims abandoned deliveries, locks the job, commits effects and then acknowledges. Failed jobs remain for review. Broadcast deduplication in Redis has a finite lifetime. Consumers should deduplicate event IDs after reconnecting.
4. Approval uses integer wallet units and exact rational conversion against the enabled default currency. Use the latest direct quote at creation, then an inverse quote if there is no direct one. Age alone never invalidates a rate. Missing or invalid conversion requires review. The stored decision survives retries. Conversion never changes the ledger amount.
5. The withdrawal worker commits its claim before submitting. Exhausting the two configured HTTP attempts without a reply, or rejection by the provider, produces one failed withdrawal and one ledger refund. The webhook and worker lock the same records and use the same refund key. An interrupted worker after claim requires review. Do not resubmit it blindly. A late conflicting confirmation is retained for audit. There is no automatic compensating debit or payout polling.
6. For recovery, stop new operations, drain work and stop writers before capturing both databases. Restore the pair to new isolated databases, keep ingress closed, use fresh Redis and revoke copied tokens, OAuth tickets and pending OTPs. Verify wallet totals, ledger links, job states, provider receipts, bets and XP. Reconcile unresolved external operations before reopening. The rehearsal demonstrates these checks on synthetic data. Never reconnect a restored Go instance to an unrelated Laravel database.

## Release blockers

The test harness proves a local image build and an isolated restore. The candidate channel supports manual verification and fresh installations. Automated operator installation and managed upgrades remain open. Real provider sandboxes, delivery receipts, full catalog projection and media parity, all private event types, regulatory controls and complete financial reconciliation still require acceptance. See the [journal](go-migration-log.md) for the next checks. Load comparisons and historical conversion remain outside the agreed scope.
