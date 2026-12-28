# Go runtime and signed installations

Use Linux with Docker Compose v2 and a trusted source checkout. The `./casino` launcher builds the host operator with the Compose Go toolchain. The API image never sees Docker credentials. Check the [embedded public key](../apps/api-go/cmd/operator/release-public.pem) against a trusted publisher copy before installation. Only the publisher needs the private signing key.

## Prepare a fresh host

1. Provision two empty PostgreSQL 17 databases on one cluster, an owner with schema privileges, distinct read and write login roles and a dedicated Redis instance. These services must be reachable from the Compose network. Use a dedicated host or reserve Compose project `casino-go` on this daemon.
2. Create `/srv/casino` with permissions `0700` and an `operator.env` file with permissions `0600`. Use the [example](../infra/operator/operator.env.example). Supply raw `KEY=value` lines without quoting, interpolation or shell commands. Configure the three URLs for the same main database, including URL-encoded credentials. Use only `sslmode` in the migration URL query. Keep the provider encryption key on the operator host and in a separate protected backup.
3. Choose a unique WebSocket secret and a bootstrap password of 12–72 bytes. Set actual HTTPS player and API URLs, exact browser origins and a WebSocket hostname. Keep external traffic closed until health and login checks succeed.
4. Verify the signed manifest and configuration, then install stable v0.5.2. Use a separate installation for the Go runtime. The operator cannot upgrade a Laravel installation or import its data.

```bash
./casino plan --version v0.5.2
./casino setup --version v0.5.2
./casino status
```

All commands accept `--root DIR`. To verify offline metadata, provide `--bundle DIR` containing `go-release.json`, `go-release.json.sig` and `go-candidate.yaml` alongside the exact `--version`. Installation pulls the three signed image digests from GHCR. The operator requires the exact embedded template. Changing that template or verification key requires a reviewed operator upgrade.

**For versions before v0.5.0, first [upgrade the host operator and update agent](#static-player-upgrade).** For an operator-managed v0.5.1, v0.5.0, v0.4.x or v0.3.x installation or a v0.3.0 release candidate, use `./casino plan --version v0.5.2` and then `./casino update --version v0.5.2` during a maintenance window. Everyone must sign in again when upgrading from RC1 through RC4. RC5 already includes the session migration.

The [release template](../apps/api-go/cmd/operator/go-candidate.yaml) defines seven services. The host overlay binds the player, admin, API and WebSocket ports to loopback at 13000, 13001, 18080 and 18081 respectively. Provide TLS and reverse proxying, including WebSocket upgrades and `/storage/`. Never expose the database, Redis or operator socket to browsers. Remove the bootstrap password from operator settings after successful installation.

### Currency and wallet creation

In **Settings → Currencies**, adding, editing or enabling a currency never creates player wallets. For a game currency, enable the currency and sync the provider catalog. New currencies start with **Automatic wallets** off.

Choose **Create wallets** and confirm to create missing zero-balance funds wallets for existing players and include the currency in new registrations. Only currencies with automatic wallet creation can become the default wallet. Choose **Stop creating** to exclude a currency from future registrations. Change the default first if needed. Existing wallets, balances and player selections are preserved. Disabling a currency pauses automatic creation. To include players who registered during a pause, stop and restart automatic creation after re-enabling the currency.

The admin API returns `auto_create_wallets` on currency records. Change it separately with `PUT /api/admin/currencies/{currency}/wallet-provisioning` and a JSON boolean field named `enabled`. Each transition records a `currency.wallet_provisioning.updated` event in the same transaction. Retrying the current state has no effect.

Migration `main_014.sql` enables automatic creation for previously enabled currencies. It leaves existing wallets untouched. Stop the old services before migrating. For recovery, restore both pre-upgrade databases with the matching release before reopening traffic. Restoring a backup loses changes since the snapshot.

### Player site status

Use **Settings → Maintenance** while the API and both frontends are running. New installations and upgrades start in **Open** unless a notice was saved previously. Select **Coming soon** for a launch page or **Maintenance** for a notice with a retry button. Enter plain text for the heading, highlighted line, message and footer, then save. Both notices use the same text and the images in **Settings → Branding**. Select **Open** and save to restore the lobby without losing the copy.

The status is stored in the existing settings table. Admins read and write it at `/api/admin/settings/maintenance`. Saving also records a `site.maintenance.updated` event. The uncached country check returns the notice only to allowed visitors. The player checks on initial load, including deep links, and once a minute in visible tabs. While paused, player and public API routes return HTTP 503 with Retry-After, except for the access check, country lists and logout. Administrator and provider routes keep their normal behavior.

This feature requires the installed player and API to be reachable. The deployment lock still takes precedence. If an update will stop the services, keep a separate fallback at the reverse proxy. Before rolling back to a version without site status support, restore the proxy fallback or reopen the lobby explicitly.

### Player requests

The player first checks country access for each new document. Keep this response private and uncached. A direct game page then requests the game by slug and the site settings. The public bootstrap cache varies by scope, locale and audience. Preserve query parameters in any CDN cache key.

| Bootstrap scope | Contents | Requested by |
| --- | --- | --- |
| `site` | Public name, logos and tracking tag | Direct visits outside the lobby |
| `lobby` | Site settings and the enabled home carousel | Lobby |
| `payments` | Public payment methods, currencies and routes | Open wallet |
| Omitted | Original tracking, banner and payment response | Earlier clients |

Only the lobby loads `/api/public/home`. The first categories and promotions pages are reused for 60 seconds within the same document. The footer loads near the bottom of the page using the browser language. Where visit tracking is enabled, the player defers the initial visit until after rendering, with a fallback on page exit or after two seconds.

### Provider defaults

The main database migration `main_007.sql` adds missing entries for Slotegrator, GamingDBX, Resend, Dummy, CPAY, Google Tag, Google OAuth and Facebook OAuth. Check **Providers** in the admin panel after installation. New providers and routes start disabled. The migration preserves existing provider settings, credentials and routes. It skips a network if the same provider and currency already have a route there, including a one-way route.

A fresh database gets one Dummy test route for USDT and eight CPAY route templates for BTC, ETH, BNB, USDT and USDC. Review each route, bind the CPAY currency ID from the provider catalog and configure the required credentials before enabling it. This migration neither imports games nor contacts providers. For recovery after migration, restore both pre-update databases together with their matching previous release while traffic remains closed.

### Keeping an existing Compose network

The host operator built from this checkout supports three optional settings in `operator.env`. The original RC2 operator lacks these settings. Set `CASINO_COMPOSE_PROJECT` to reuse an existing project (default `casino-go`). To retain a reserved address for the player container, set both `CASINO_EXTERNAL_NETWORK` and `CASINO_PLAYER_IPV4`. The network must already exist and the private IPv4 address must belong to its subnet and be reserved for the player. Leave both unset for a Compose-managed network.

## Upgrade and recover

- `./casino check` compares the latest stable GitHub release. `./casino update --version TAG` requires a newer signed Go bundle and a compatible minimum version. The original fresh-only bundle cannot be used as an upgrade. Installations created outside this operator have no verified state and require manual handling.
- Updates stop services for a maintenance window, check for processing withdrawals, take paired PostgreSQL custom dumps and inspect both archives before migrating. Backups remain in the private `backups/` directory. Copy them to protected off-host storage and manage retention. `./casino backup` also stops and restarts the services.
- A failure before migrations attempts to restart the previous services. After a migration starts, inspect the databases, the pending version and service health. Use `./casino resume` to retry the same verified release. Do not start a previous image against a partially migrated schema. Interrupted work and provider settlements require review.
- A successful setup builds `apps/api-go/.build/casino`. Install that binary as `/usr/local/bin/casino-operator` for systemd. The [unit templates](../infra/operator) use the default root. Choose either the stable-only `casino-auto-update.timer` with its service or the dashboard `casino-agent.service`. Both are opt-in. The timer checks daily. The dashboard agent holds the deployment lock, so stop it when idle before manual CLI operations.
- For dashboard updates set `CASINO_UPDATE_OWNER` to a verified administrator ID in operator settings before starting the API and agent. The API checks ownership and requires the password for installation and cancellation. The agent accepts only predefined actions through a local Unix socket. A schedule is bound to the signed release, current version and owner. RC1 predates this integration. The Go operator can install RC1, but its original dashboard cannot manage updates.

### Dashboard update channels

The dashboard updates service images only. If upgrading from a version before v0.5.0 to v0.5.2 in **Settings → Updates**, [upgrade the host operator and agent](#static-player-upgrade) and review [provider credentials](#provider-credentials). Check that the dashboard reports the expected version and owner.

In **Settings → Updates**, the update owner can choose **Stable** (default) or **Preview**. Preview checks both final versions and published `-rc.N` prereleases in semantic version order. Both channels require the signed manifest and matching template. Discovery fails if a complete Preview scan exceeds ten pages of 50 releases or verification fails.

The API accepts `POST /api/admin/settings/updates/set_channel` with `{"channel":"preview"}` or `{"channel":"stable"}`. The host agent writes the selection atomically to `update-channel` in its private root, discards any prepared plan and starts a fresh check. Switching is unavailable during checks, preflight, scheduled maintenance, installation or recovery. Switching back to Stable keeps the current version. Installation still requires preflight and owner confirmation. The CLI check and unattended timer remain stable-only.

## Session migration and recovery

For builds that include `main_008.sql`, stop all previous API, WebSocket and worker processes before applying migrations. The operator performs this step during an update. Confirm access to the administrator login and any configured OTP or OAuth service before starting. Keep the paired pre-update backups.

The main database migration drops `personal_access_tokens` and creates `access_tokens`. Existing sessions end once and cannot be recovered from the new table. Users, passwords, balances and game sessions are unchanged. The retained ID sequence keeps outstanding WebSocket grants distinct from newly issued sessions. An older API cannot serve this schema. If rollback is required, restore both pre-update databases and their matching release during maintenance. Invalidate restored tokens and pending login challenges and use isolated Redis before reopening. Restoring a backup loses changes made after that backup.

Sign-in issues a 32-byte random value encoded as unpadded base64url. Pass it unchanged as a Bearer token. The database holds only its SHA-256 digest and session metadata. Administrator sessions expire after 12 hours and player sessions after 168 hours, measured from issuance. The scheduler removes expired rows. Expiration and revocation are checked on API authentication, WebSocket subscription, private event delivery and periodic WebSocket revalidation (20 seconds).

A change to the stored password revokes that user's sessions in the same transaction. Use **Settings → Security** for administrators and **Account → Info** for players to see active sessions, end another session or sign out other devices. See the [API operations](go-route-inventory.md#login-sessions).

## Reproduce the checks

```bash
./scripts/test-safe.sh
./scripts/test-operator.sh
./scripts/test-go-release.sh
```

## Processes and configuration

| Process | Responsibilities | Required inputs |
| --- | --- | --- |
| `casino migrate` | Check both databases, apply embedded SQL, seed reference data and create the first verified administrator | `CASINO_MIGRATE_DSN`, `CASINO_SLOTS_DATABASE`, `CASINO_READ_ROLE`, `CASINO_WRITE_ROLE`. First run also needs `CASINO_ADMIN_EMAIL` and `CASINO_ADMIN_PASSWORD` |
| `casino api` | Serve all read and command routes on one listener | `CASINO_READ_DSN`, `CASINO_WRITE_DSN`, database name, Redis, allowed origins and WebSocket key pair |
| `casino scheduler` | Publish incomplete work, expire challenges, coordinate hourly rates | Write DSN, database name, Redis and the optional rates endpoint |
| `casino worker` | Consume separate event, projection and payment streams | Write DSN, database name, Redis and corresponding provider configuration |
| `casino websocket` | Authorize private subscriptions, recheck tokens and deliver dashboard events | Read DSN, database name, Redis, origins and WebSocket key pair |

Use PostgreSQL URLs with explicit host, user and database. Provision two distinct nonprivileged login roles and a separate migration owner. Runtime accounts cannot change the migration history or availability mode. The service validates the migration filenames and checksums, checks privileges and requires Redis before serving. `GET /up` probes dependencies. `GET /ops/jobs` requires a verified admin and returns counts and age by queue kind without job bodies.

Use `CASINO_REDIS_URL` for a dedicated Redis instance. `CASINO_ORIGINS` lists exact comma-separated origins. Set `CASINO_WS_KEY`, `CASINO_WS_SECRET` and the public `CASINO_WS_HOST` for the clients. The ingress must overwrite country and client IP headers. Trust only its explicit CIDRs in `CASINO_TRUSTED_PROXIES`. Untrusted forwarding headers are removed. A missing country retains the reference behavior. Review edge enforcement before release.

### Static player upgrade

When crossing the v0.5.0 boundary, pause automatic updates or stop the idle agent. From a trusted v0.5.2 checkout, run `./casino plan --version v0.5.2` against the existing installation root. Install the newly built `apps/api-go/.build/casino` as the host operator, preserving the previous binary for recovery. For a CLI update keep the agent stopped until the update and status checks finish. For a dashboard update restart the agent with the new binary before scheduling installation. Previous operators probe the player using Node.js, which is absent from the nginx image. The new operator uses wget on the same loopback ports and can probe both generations of images. The signed Compose template stays unchanged.

Preserve the player host header for demo routing. Forward country information through the trusted API ingress. The player now requests its country decision from the public API. Verify the restriction screen and the active catalog from allowed and restricted test locations before opening traffic. See [player caching and Cloudflare](../apps/frontend/README.md#cloudflare). No schema update is needed for the player changes. For recovery use the documented installation recovery procedure and the previously verified image set. A normal operator update rejects downgrades.

### Provider credentials

Set `CASINO_PROVIDER_MASTER_KEY` to 32 independently generated random bytes encoded as 64 hex characters. Use a protected secret manager to provision it once in the private operator environment. The updated host operator forwards it only to the API and worker through its Compose overlay. Upgrade the host binary and recreate those services with the same key before saving secrets. An older host agent does not supply this setting. Never reuse the release signing key, database password or WebSocket secret.

Administrators can save the GamingDBX API key, Slotegrator merchant key, CPAY private key, Resend API key and Google and Facebook client secrets in **Providers**. The API stores public fields in `providers.config` and AES-256-GCM ciphertext in `provider_credentials` in one transaction. Reads return configuration status without secrets. Leave the password field empty to keep an existing key. Changing an account identifier requires its matching key. Enable the provider when ready. GamingDBX can test the saved credentials while disabled. Requests and each new worker page or payment job read current settings. Work already in progress uses its existing snapshot.

For existing Go installations the original environment credentials remain effective until a key is saved for that integration. No automatic import occurs. A missing master key blocks new secret writes. A stored Go credential that fails authentication stops that integration. Restore the matching master key and approved URL before retrying. Re-enter any legacy Laravel credential through the provider form. This does not add in-place Laravel upgrades. With a saved Resend key, disabling Resend selects SMTP. Verify alternate email delivery before changing admin sign-in settings.

The default GamingDBX endpoint is `https://api.gamingdbx.com/v1/catalog`. CPAY defaults to `https://api.cpay.world`. Set `CASINO_SLOT_URL` to the exact contracted Slotegrator API base including any path. An operator override in `CASINO_GAMINGDBX_URL` or `CASINO_CPAY_URL` pins the corresponding destination. CPAY uses an origin without a path. TLS verification stays enabled. Keep `CASINO_LAUNCH_ORIGINS`, CPAY withdrawal authorization, payout password and signing controls on the host.

Before changing credentials, drain external work and reconcile outstanding payments. Pending or processing CPAY payments block key rotation. Retain the previous provider credentials and the matching database backups for recovery. A replacement overwrites the previous ciphertext and cannot be undone from the dashboard. Restore the matching master key with database backups. For rollback to an older Go build, restore its operator credentials and verify provider status before reopening traffic.

### Build a catalog from GamingDBX

Save and enable **Providers → GamingDBX**, then open **Games → Catalog sync → Preview catalog**. The preview reads studio and game counts from the manifest. **Import catalog** loads all active studios and published games. Use a full import once after upgrading an earlier catalog to backfill descriptions, artwork and categories. The default v1 endpoint supports original artwork and covers. The v2 endpoint at `https://api.gamingdbx.com/v2/catalog` uses covers only. An operator URL pin still takes precedence.

New games start disabled with no launch provider or currencies. Studio records use the existing publishers table. The importer stores public artwork URLs and resolution variants. It prefers portrait artwork and preserves a locally selected primary image. Categories use stable codes from an explicit `categories` list of `{code, name}` objects when available. Current feeds use the game type, including `slot`, `casino`, `instant-win` and `live-casino`. Unknown types stay available for manual classification. The summary counts linked games in the active source catalog, including disabled games.

The worker applies changes since the manifest snapshot before committing the cursor. Only an administrator starts a sync. Use **Sync changes** to import changes on demand after the first full import. Imported links are tracked separately from manually added category assignments. Changes to local names and descriptions are kept when they differ from the last imported values. Source deletions retire the source record and retain the local game and its activation state.

Migration `main_009.sql` adds source ownership metadata and widens type and logo fields. Take a backup before upgrading. Cancellation keeps committed pages. Repeat a full import to recover from interruption. To undo the import entirely, restore the pre-import backup with its matching runtime following the recovery procedure above.

### Integration boundaries

- Slotegrator retries must keep the original transaction ID and payload. The main database commits an insufficient-funds refusal with its audit event. The provider database caches the reply. A retry after a credit returns the same refusal and creates no ledger entry. A new wager requires a new ID. If the provider write was interrupted, replay the identical signed command with a fresh nonce to finish recording the response.
- `CASINO_PUBLIC_API_URL` and `CASINO_PLAYER_URL` select HTTPS callback origins. OAuth uses the selected Google or Facebook client, one-time state and one-time exchange tickets.
- Email uses authenticated implicit TLS SMTP or the optional Resend key. SMS uses the configured Termii origin, key, sender and channel. The login tests capture synthetic codes in memory. PostgreSQL stores hashed challenges and transactional counters. Redis supplies the shared admin throttle and short-lived subscription grants. No Laravel sessions or pending challenges are imported.
- `CASINO_SLOT_URL`, merchant ID, merchant key and `CASINO_LAUNCH_ORIGINS` control Slotegrator. The GamingDBX URL and key enable catalog access. The rates endpoint must provide the ticker price API. Feed workers commit a page and the next work item together. The catalog linker only accepts unique publisher and title matches.
- The standalone image store persists authenticated upload tickets and bounded objects in PostgreSQL. The admin receives an upload URL and a one-time header. The object stays private until completion verifies ownership, size and MIME. Route `/storage/` to the API. External R2 storage and its cleanup policy remain open.
- Cpay requires an explicit HTTPS endpoint and keys. Outbound withdrawals additionally require `CASINO_CPAY_WITHDRAWALS=enabled` in both API and worker. Keep this disabled until the integration is verified. Local development supports isolated synthetic deposits through an active dummy route when `CASINO_SANDBOX_DEPOSITS=enabled`. The signed deployment excludes this option. Never connect that development database to real providers.

## Failure and recovery

1. Start with empty main and Slotegrator databases. The installer uses advisory locks and per-database transactions. If the Slotegrator commit succeeds and the main commit is interrupted, rerun the same migration image against the same pair. It verifies recorded checksums and finishes the remaining work. Stop on any unknown schema or checksum error. Never wipe a failed installation to force a retry.
2. On first installation the database initializes `casino_availability.mode` to `open`. The clients depend on a healthy API. Repeated migrations leave an operator's maintenance decision intact. `draining` rejects new client operations while continuing Cpay and Slotegrator balance, win, refund and rollback callbacks. `closed` returns 503 except for health probes. Only the database owner should change the singleton mode.
3. PostgreSQL owns work completion. Redis messages only carry job IDs. The scheduler republishes missing work after a minute. A consumer claims abandoned deliveries, locks the job, commits effects and then acknowledges. Failed jobs remain for review. Broadcast deduplication in Redis has a finite lifetime. Consumers should deduplicate event IDs after reconnecting.
4. Approval uses integer wallet units and exact rational conversion against the enabled default currency. Use the latest direct quote at creation, then an inverse quote if there is no direct one. Age alone never invalidates a rate. Missing or invalid conversion requires review. The stored decision survives retries. Conversion never changes the ledger amount.
5. The withdrawal worker commits its claim before submitting. Exhausting the two configured HTTP attempts without a reply, or rejection by the provider, produces one failed withdrawal and one ledger refund. The webhook and worker lock the same records and use the same refund key. An interrupted worker after claim requires review. Do not resubmit it blindly. A late conflicting confirmation is retained for audit. There is no automatic compensating debit or payout polling.
6. For recovery, stop new operations, drain work and stop writers before capturing both databases. Restore the pair to new isolated databases, keep ingress closed, use fresh Redis and revoke copied tokens, OAuth tickets and pending OTPs. Verify wallet totals, ledger links, job states, provider receipts, bets and XP. Reconcile unresolved external operations before reopening. The rehearsal demonstrates these checks on synthetic data. Never reconnect a restored Go instance to an unrelated Laravel database.

## Verification boundaries

Local checks use synthetic transactions and disposable infrastructure. Live provider acceptance, operational compliance, off-host backups and an end-to-end update between two published signed Go releases require separate verification. The [journal](go-migration-log.md) records tested scenarios. Load comparison and historical imports are excluded.

## Optional Tsada RGS sandbox

The API accepts an optional `CASINO_IGSP_FILE` path. See [server setup, catalog publication and recovery](igsp.md) before enabling the test connection.
