# Changelog

Changes are grouped by impact following [Keep a Changelog](https://keepachangelog.com/en/1.1.0/). Public releases follow [Semantic Versioning](https://semver.org/).

## Unreleased

## 0.10.0 - 2026-12-28

### Player themes

- Customize light and dark palettes in **Settings → Appearance**. Preview colors, check contrast and reset either palette independently.
- Auto follows the device by default. Players can choose Auto, Light or Dark under **Account → Info → Theme**. The browser remembers the choice separately for each player.

### Currency and wallet creation

- Add game currencies without creating player wallets. Use **Create wallets** in **Settings → Currencies** to provision existing players and future registrations. Stopping automatic creation preserves existing wallets and balances.
- Main migration 014 keeps automatic wallet creation on for previously enabled currencies. New currencies start with it off. See the [upgrade and recovery notes](docs/go-runtime.md#currency-and-wallet-creation).

## 0.9.1 - 2026-12-28

### Desktop game launch

- Restore automatic Real Play for signed-in players opening Tsada RGS games. The player waits for the header wallet and starts once. Changing wallets or ending a session leaves the next launch to the player.
- Mobile game launches still require a tap. No database migration or configuration change is required when upgrading from 0.9.0.

## 0.9.0 - 2026-12-28

### Player site status

- Choose Open, Coming soon or Maintenance in **Settings → Maintenance**. Customize the notice with plain text and images from **Settings → Branding**.
- Both notices cover direct game links and pause player API access. The dashboard stays available. Maintenance adds a retry button so players can return when the lobby reopens.
- Upgrading from 0.8.2 keeps the lobby open by default and requires no database migration. Keep the player site and API running to serve the notice.

## 0.8.2 - 2026-12-28

### Game controls

- Use Demo and Real Play across providers, including Tsada RGS. The launch button reads Play. Sandbox sessions continue to use test funds.
- Select the wallet in the site header and the game currency under the game. A wallet change takes effect on the next launch. Desktop players see a reminder if an open session still uses a previous wallet.
- No database migration or configuration change is needed when upgrading from 0.8.1.

## 0.8.1 - 2026-12-28

### Separate game and wallet currencies

- Players can choose a Tsada RGS game currency independently of their test funds wallet on desktop and mobile. Signed-in players launch explicitly after choosing their currencies.
- The casino pins the quote at launch, keeps the original wallet for open rounds, carries fractional winnings and refunds the exact debit. Missing or stale quotes block new converted sessions.
- Enable compatible game currencies such as NGN and sync the assigned games. See [sandbox setup](docs/igsp.md) for quote sources and rounding.
- The main database applies migration 013. Stop previous API instances during the upgrade and retain the operator backup for recovery. Existing same-currency sessions keep their player identifiers.
- Reserve scrollbar space during navigation to keep the player site header aligned. Fullscreen games retain the entire viewport in portrait and landscape.
- Upgrade directly from 0.7.4. The 0.8.0 tag failed the fullscreen browser check before images or a signed release were published.

## 0.7.4 - 2026-12-28

### Desktop game launch

- Opening or reloading a desktop game starts Real Play for signed-in players when supported. Guests and players opening demo-only games start in Demo when available.
- Players can switch modes from the toolbar. Starting a session does not place a wager. Mobile launches still require a tap.
- No database changes are required when upgrading from 0.7.3.

## 0.7.3 - 2026-12-28

### Game mode labels

- Use Demo and Real Play consistently across providers in the desktop toolbar, launch messages and player titles. The mobile launch button remains Play.
- Session types, wallet configuration and eligible modes stay the same.
- No database changes are required when upgrading from 0.7.2.

## 0.7.2 - 2026-12-28

### Desktop game player

- Open supported games in Demo on desktop. Use the toolbar below the game to select a currency, enter fullscreen or switch to Real Play. Tsada RGS test wallets show Test Play.
- Starting wallet play requires an explicit choice after signing in. Refreshing the page opens Demo again. Providers that require a redirect show a Continue button.
- Fullscreen shows only the game. Press Escape on desktop or use browser Back on mobile to leave fullscreen.
- No database changes are required when upgrading from 0.7.1.

## 0.7.1 - 2026-12-28

### Game navigation and fullscreen

- Play and Demo open a dedicated game screen. Back and Close return to game details with the selected currency. Opening a play link directly, refreshing it or navigating forward does not start another session.
- Choose Fullscreen before launch. The player remembers the preference on this device and expands within the browser by default on phones. Resizing and rotating keep the embedded session running.
- Access the wallet from the regular game header. Direct links to Account → Favorites now load through nginx.
- No database changes are required when upgrading from 0.7.0.

## 0.7.0 - 2026-12-28

### Game favorites and mobile layout

- Save a game from its details page and find it across devices in Account → Favorites. Remove a save or undo a removal. Unavailable games stay hidden.
- Browse recent saves in the lobby. In Settings → Lobby, operators can change the row position, set a limit of 1 to 20 games or hide the row. The default is 10 games in the second position.
- Keep the game cover, details and launch controls together on phones. Use the casino logo to return to the lobby.
- Apply additive main database migrations 011 and 012 for player favorites and lobby settings. Favorites events are excluded from automation rules and broadcasts. See the [event contract and rollout notes](https://github.com/TsadaLabs/casino/blob/v0.7.0/docs/save-game-plan.md#event-contract).

## 0.6.5 - 2026-12-27

### Game page

- Use the same “Play” button label for Tsada RGS and other providers. The separate “Demo” button and test wallet behavior are unchanged.

## 0.6.4 - 2026-12-27

### Game page

- Show only the selected currency code in the signed-in game header. The embedded game's accessible title still includes the session mode and currency.

## 0.6.3 - 2026-12-27

### Game page

- Show the full cover, supported currencies and launch controls together. When possible, the game starts with the selected wallet currency.
- Give the embedded player more space on phones. Expand and restore the game without restarting the session. Short landscape screens open in expanded mode.
- Show the session mode and currency in the signed-in header while the game displays the balance. Refresh the wallet when the player leaves the game.
- Direct game visits still defer loading footer links until the player scrolls. This frontend update requires no database migrations.

## 0.6.1 - 2026-12-27

### Tsada RGS sandbox

- Connect a test operator through the signed iGSP profile. Import studios and games as drafts, publish selected titles and pause them from the provider dashboard.
- Support demo sessions, synthetic wallet play, round history and return to the lobby from the embedded player. Slotegrator also preserves insufficient-funds refusals across retries.
- The additive main database migration 010 stores RGS mappings, sessions and wallet receipts. The adapter is off by default. To enable it, update the host operator from this tag and follow the [sandbox setup guide](https://github.com/TsadaLabs/casino/blob/v0.6.1/docs/igsp.md). Use test funds only.

## 0.5.2 - 2026-12-22

### Player request optimization

- Direct game visits fetch site settings and the game after country access succeeds. The player prioritizes the cover image, defers anonymous visit recording and loads footer links near the bottom of the page.
- Only the lobby requests the home catalog and carousel. Payment methods load when the wallet opens. The browser reuses the first categories and promotions pages for 60 seconds.
- The Go API keeps the previous bootstrap response for existing clients. Preserve query parameters in CDN cache keys. No database migrations are required. Installations older than v0.5.0 still require the [static player operator upgrade](https://github.com/TsadaLabs/casino/blob/v0.5.2/docs/go-runtime.md#static-player-upgrade).

## 0.5.1 - 2026-12-22

### Mobile player navigation

- The floating Home button and compact toolbar keep promotions, categories, game search and the menu within reach. Players can tap game cards through the gap between the controls.
- Searching from another page now brings the search field into view above the toolbar. This release adds no database migrations. Installations older than v0.5.0 still require the [static player operator upgrade](https://github.com/TsadaLabs/casino/blob/v0.5.1/docs/go-runtime.md#static-player-upgrade).

## 0.5.0 - 2026-12-22

### Static player frontend

- nginx serves pre-rendered Vue pages and versioned assets. The Go API supplies live catalog data, country decisions and anonymous visit tracking. The admin remains on Nuxt.
- Upgrade the host operator and its update agent before applying this release. Older operators invoke Node.js inside the player container during readiness checks. See the [upgrade instructions](https://github.com/TsadaLabs/casino/blob/v0.5.0/docs/go-runtime.md#static-player-upgrade). This release adds no database migrations.

## 0.4.1 - 2026-12-21

### GamingDBX import fix

- Fixed a PostgreSQL encoding error that stopped the worker while saving studio social links and game cover variants. The import tests now use the worker's database driver settings.
- Catalog sync reports when a failed run saved no records. Retry a failed full import manually from **Games → Catalog sync** after upgrading. No new database migration or automatic import is included.

## 0.4.0 - 2026-12-21

### Manual GamingDBX catalog import

- Use **Games → Catalog sync** to preview the catalog and import studios, logos, games, cover variants, descriptions and categories. New games stay disabled and need no launch aggregator.
- Run **Sync changes** on demand. The scheduler no longer starts catalog imports. Existing runs and their queued pages can finish.
- Fixed deletion events, progress tracking and repeated imports. Local primary images and manual category assignments are preserved.

### Upgrade notes

- Operator-managed Go installations can upgrade with the existing v0.3.1 operator. Back up both databases before applying the main database migration `main_009.sql`.
- Run one full import to fill missing metadata on earlier imports. See the [catalog guide](https://github.com/TsadaLabs/casino/blob/v0.4.0/docs/go-runtime.md#build-a-catalog-from-gamingdbx).

## 0.3.1 - 2026-12-21

### Provider settings

- Restored credential editing in **Providers** for GamingDBX, Slotegrator, CPAY, Resend, Google OAuth and Facebook OAuth. The admin panel now shows validation errors and keeps the existing key when the password field is blank.
- The API saves provider settings and encrypted secrets in one transaction. API requests and workers pick up changes on the next operation without a restart. GamingDBX supports its catalog URL path.

### Upgrade notes

- Update the host operator and provision the same `CASINO_PROVIDER_MASTER_KEY` for the API and worker before saving credentials. Back up this key separately. Follow the [provider setup and recovery guide](https://github.com/TsadaLabs/casino/blob/v0.3.1/docs/go-runtime.md#provider-credentials).
- Existing Go environment credentials remain in use until a replacement is saved for that integration. No database schema change or automatic Laravel credential import is included.

## 0.3.0 - 2026-12-21

### First stable Go release

- Go now runs the API, WebSocket server, scheduler, workers and database migrations. The host operator verifies signed image digests and the Compose template, backs up both databases and supports resumable upgrades.
- The admin **Providers** page groups integrations by type. Each card shows the provider logo, purpose and status and opens its settings. On small screens, a section selector replaces the dashboard sidebar.
- New installations start with eight disabled providers and nine disabled payment routes. Review credentials and route settings before enabling integrations.
- Administrators and players can review and revoke sessions. The update owner can choose Stable or Preview in **Settings → Updates**.

### Installation and compatibility

- **Laravel v0.2.x has no in-place upgrade or data import.** Use a fresh Go installation with two empty PostgreSQL databases and dedicated Redis. Keep existing installations separate.
- Operator-managed Go installations from RC1 through RC5 can update to v0.3.0. Upgrades from RC1 through RC4 end existing sessions. Confirm sign-in access before maintenance and keep both database backups. RC5 already includes the session migration.
- Follow the [v0.3.0 operator guide](https://github.com/TsadaLabs/casino/blob/v0.3.0/docs/go-runtime.md) for installation, upgrade and recovery instructions.

## 0.3.0-rc.5 - 2026-12-21

### Session management

- Admin and player sign-ins now issue random opaque bearer tokens. Sessions expire 12 hours after administrator login and seven days after player login. Password changes revoke all sessions for that account.
- View and revoke sessions in **Settings → Security** or **Account → Info**. Logout revokes the current session on the server. If the server cannot confirm logout, the client clears the local session and displays a warning.
- **All active sessions will end on upgrade.** The migration `main_008.sql` retires the previous token table. Everyone must sign in again. Confirm that admin credentials and player sign-in methods are available before starting maintenance. See [session migration and recovery](https://github.com/TsadaLabs/casino/blob/v0.3.0-rc.5/docs/go-runtime.md#session-migration-and-recovery).

### Installation and compatibility

On managed RC4 installations with the RC4 agent, select **Preview** in **Settings → Updates**. For a fresh installation or an explicit upgrade from a managed RC1 through RC4 installation, follow the [RC5 operator guide](https://github.com/TsadaLabs/casino/blob/v0.3.0-rc.5/docs/go-runtime.md). Keep both database backups. This prerelease is for isolated evaluation with synthetic data.

## 0.3.0-rc.4 - 2026-12-21

### Added

- The update owner can choose Stable or Preview in **Settings → Updates**. Preview includes signed release candidates. Switching channels saves the selection on the host, invalidates the previous preflight and checks GitHub again. It never schedules or installs a release.
- The API and host agent both enforce owner access. Installation still requires signature verification, compatibility checks, preflight and password confirmation. Stable remains the default for fresh installations and the only channel for unattended updates.

### Installation and compatibility

Use the [RC4 operator guide](https://github.com/TsadaLabs/casino/blob/v0.3.0-rc.4/docs/go-runtime.md) for a fresh installation or an explicit upgrade from a managed RC1, RC2 or RC3 installation. Replace the host operator with the RC4 build and restart the agent to enable the selector. Existing installations retain their provider settings. Upgrades from RC1 or RC2 also receive the disabled provider defaults from RC3. This prerelease is for isolated evaluation with synthetic data.

## 0.3.0-rc.3 - 2026-12-19

### Fixed

- The admin Providers page now lists all eight built-in providers on a fresh Go installation. The main database migration also adds missing providers and payment routes on upgrade, preserving existing credentials, configuration and one-way routes.
- All newly added providers and routes start disabled. A fresh installation includes eight CPAY route templates and one Dummy test route. Configure credentials and bind CPAY currency IDs before enabling payments.

### Changed

- The host operator can reuse an existing Compose project, external network and private player IPv4 address. The default installation is unchanged.

### Installation and compatibility

Use the [RC3 operator guide](https://github.com/TsadaLabs/casino/blob/v0.3.0-rc.3/docs/go-runtime.md) for a fresh installation or an explicit update from a managed RC1 or RC2 installation. Keep the paired database backups. This prerelease is for isolated evaluation with synthetic data. Stable updates skip release candidates.

## 0.3.0-rc.2 - 2026-12-19

### Go release candidate

This prerelease is for isolated evaluation with synthetic data. Use the [Go operator guide](https://github.com/TsadaLabs/casino/blob/v0.3.0-rc.2/docs/go-runtime.md) from this tag. Verify the signed manifest and Compose template before starting the services.

### Changed

- Go provides the API, WebSocket service, worker, scheduler and migrations. Retired the PHP runtime, comparison harness, installer and publishing pipeline from the default branch. The [archive](https://github.com/TsadaLabs/casino/tree/archive/laravel-reference) preserves the reference implementation.
- Replaced the reference runner with native HTTP, ledger, rule, recovery and browser tests. Added opt-in local sandbox deposits and isolated invalid rule outcomes.
- Added a Go operator with pinned release verification, paired backups, resumable migrations, optional dashboard scheduling and stable-only automatic updates. Existing installations are unchanged.
- Both Nuxt clients now connect directly through Pusher JS. The Go WebSocket service reports the number of online players to verified administrators.

### Installation and compatibility

- Fresh installations require two empty PostgreSQL databases, dedicated Redis and HTTPS ingress. The signed manifest pins all three images.
- The minimum source version for an explicit Go update is `v0.3.0-rc.1`. The operator requires a verified installation record. Manual RC1 installations need separate handling. The database migrations are unchanged from RC1.
- Automatic updates skip prereleases. There is no Laravel data import. Keep real funds, live traffic and production provider credentials out of this evaluation.

## 0.3.0-rc.1 - 2026-12-16

### Go release candidate

- First standalone Go backend for evaluation on **fresh, isolated installations only**. One image provides the API, WebSocket server, scheduler, worker and migrations. The player and administrator clients ship separately.
- Requires two empty PostgreSQL databases, a dedicated Redis instance and an operator-provided HTTPS ingress. The signed candidate manifest pins three images and the Compose definition. Verify these before installation.
- No upgrade or data transfer from Laravel. Existing installations must stay on the stable channel. Do not reuse running databases, Redis, user sessions or credentials.
- Synthetic payments and game events are covered by local tests. Real provider behavior, financial and access-control parity and managed updates remain under review. Keep real funds, third-party credentials and live traffic out of this candidate.

## 0.2.2 - 2026-12-15

### Added

- The public TsadaBet demo now identifies the player lobby as a software demonstration and links to the source, platform overview and setup guide. Its homepage includes search and social metadata, a canonical URL and a sitemap advertised in robots.txt.
- Desktop and mobile previews and direct links to the live demo and documentation in the README.

### Upgrading

Managed v0.2.0 and v0.2.1 installations can update from Settings → Updates. This patch requires no database migrations or Compose changes. The demo content and sitemap apply only to tsadabet.com. Other operator domains keep their existing lobby and crawl rules.

## 0.2.1 - 2026-12-15

### Fixed

- The admin dashboard checks saved sessions with the protected `GET /api/admin/me` endpoint before showing the dashboard or connecting to private channels. Deploy the API before the admin app.
- The player app now verifies saved sessions before displaying account details or connecting to authenticated channels. Expired tokens are removed on HTTP 401.

### Upgrading

Managed v0.2.0 installations can update from Settings → Updates. Earlier installations need a [manual upgrade](https://github.com/TsadaLabs/casino/blob/v0.2.1/README.md#dashboard-updates). Back up both databases and preserve the existing configuration. No new database migrations are required since v0.1.0.

## 0.2.0 - 2026-12-15

### Added

- A repeatable `casino setup` command for a single Ubuntu operator server, with PostgreSQL, automatic HTTPS, persistent configuration and scheduled database backups.
- Stable update notifications, signed release manifests and owner-confirmed immediate or scheduled updates for managed installations.

### Installation and upgrades

- Install v0.2.0 manually using the [operator setup guide](https://github.com/TsadaLabs/casino/blob/v0.2.0/README.md#operator-server-setup). The v0.1.0 images lack the updater. Drain traffic and workers, back up both databases and preserve the operator configuration and existing APP_KEY. There are no new database migrations since v0.1.0.
- To enable future compatible updates, verify the [public key](https://github.com/TsadaLabs/casino/blob/v0.2.0/infra/operator/release-public.pem) fingerprint independently and configure the owner as described in [Dashboard updates](https://github.com/TsadaLabs/casino/blob/v0.2.0/README.md#dashboard-updates).

## 0.1.0 - 2026-12-06

First public release of TsadaLabs Casino.

### Added

- Durable Cpay webhook inbox and public payment-method metadata.
- GamingDBX catalog integration, publisher management and primary game image selection.
- Passwordless player authentication and configurable branding.
- Open-source licence, contribution and governance documents, third-party notices and GitHub issue and pull request templates.

### Changed

- Wallet selection precedes provider selection for withdrawals.
- Improved country availability and blocked-country presentation.
- Version tags publish API, player, admin and nginx images to GHCR. Each operator controls its own rollout.

### Fixed

- The operator dashboard receives withdrawal amounts in major currency units when listing or opening a request.

### Installation and upgrades

- For a new installation, follow the setup in the [README](README.md). The production Compose file accepts `IMAGE_REGISTRY=ghcr.io/tsadalabs` and `IMAGE_TAG=v0.1.0`.
- When upgrading a development installation, back up the platform and Slotegrator databases and preserve the existing `APP_KEY`. Rehearse the migrations on copies of both databases. The image migration backfills game artwork and changes its storage layout. Stop old workers before migrating and start the matching release workers afterward.

## 0.0.34 - 2026-03-15

### Changed

- Updated development and production Compose configuration.

Versions `v0.0.1` through `v0.0.34` belong to the earlier development history.
