# TsadaLabs Casino

**[Live demo](https://tsadabet.com/) · [Platform overview](https://tsadalabs.com/products/open-source-casino) · [Documentation](https://tsadalabs.com/docs/casino) · [Releases](https://github.com/TsadaLabs/casino/releases)**

TsadaLabs Casino is open-source online casino software you can host on your own infrastructure. The Nuxt player lobby and operator dashboard share a Laravel API backed by PostgreSQL. You can trace a withdrawal from the player’s request through the wallet ledger to the operator’s review.

[![TsadaBet desktop lobby with game search, categories and publishers](.github/images/player-lobby.png)](https://tsadabet.com/)

*Local preview with sample categories and publishers. [View the mobile layout](.github/images/mobile-lobby.png).*

## Explore the platform

- **Try the player interface.** Open the [TsadaBet live demo](https://tsadabet.com/). The catalog depends on the configured providers. Use test data only and do not send funds.
- **Run your own copy.** Follow the [local development guide](https://tsadalabs.com/docs/casino/local-development) or [server installation guide](https://tsadalabs.com/docs/casino/server-installation). Check the [changelog](CHANGELOG.md) before upgrading.
- **Work with the team.** [TsadaLabs](https://tsadalabs.com/) helps operators build, maintain and modernize casino platforms, from provider integrations to production infrastructure.

The project is under active development. Independent operators can share improvements to the core platform while managing their own deployments.

## What works in this tree

| Area | Implemented functionality |
| --- | --- |
| Player experience | Game catalog, categories and publishers, player sessions, authentication, wallet statements and withdrawal requests |
| Operations | Admin access, player and tag management, withdrawal review, banners, country availability and provider configuration |
| Financial records | Per-currency wallets, integer minor-unit ledger entries, idempotent postings and separate cash and bonus accounting |
| Integrations | Cpay payment flows and webhook inbox, Slotegrator game launches and transaction callbacks, GamingDBX catalog synchronization |
| Promotions | Configurable bonus policies, ranks and event-driven rules with execution records |

The rules engine is documented as an MVP. The dummy withdrawal handler simulates settlement for development. Live games, payments, message delivery and optional media hosting each depend on the operator's provider arrangements. A TsadaLabs subscription is optional. Operator membership and paid support are planned. [Commercial model](COMMERCIAL.md)

## Go release candidate

**v0.3.0-rc.1** targets isolated evaluation with empty databases and dedicated Redis. See the [Go runtime and release verification guide](docs/go-runtime.md) before using any candidate image. The stable setup command and dashboard updates below remain on Laravel v0.2.2. Keep the two installations separate.

## Architecture

nginx routes requests to two Nuxt 4 / Vue 3 applications running on Node 22 and to a Laravel 12 API running on PHP 8.4. The API owns authentication, wallet writes and provider callbacks. It uses PostgreSQL for platform data and a separate PostgreSQL connection for Slotegrator data. Supervisor runs Laravel queue workers. Laravel Reverb delivers WebSocket events to Laravel Echo clients. Compose also defines Redis. The default Laravel queue and cache stores use the database.

| Directory | Contents |
| --- | --- |
| [apps/api](apps/api) | HTTP routes, domain services, jobs, Eloquent models, migrations and PHPUnit tests |
| [apps/frontend](apps/frontend) | Player application, including the public catalog and wallet UI |
| [apps/admin](apps/admin) | Operator application for player management, payments and site configuration |
| [docker](docker), [infra/nginx](infra/nginx), [scripts](scripts) | Container builds, proxy configuration and development, deployment and test entry points |

## Operator server setup

From a checkout containing the `casino` command, prepare a dedicated Ubuntu Server 24.04 LTS VPS with systemd. The v0.2.2 application images support Linux AMD64. Point the player domain and its `admin`, `api` and `ws` subdomains at the VPS and allow inbound TCP 80 and 443. For example, the four names for `play.example.com` are `play.example.com`, `admin.play.example.com`, `api.play.example.com` and `ws.play.example.com`. Use `--admin-domain`, `--api-domain` and `--ws-domain` for other names.

```bash
sudo ./casino setup --domain play.example.com
```

Setup installs Docker and the Compose plugin from Ubuntu packages when missing, enables the Docker service and creates the following persistent resources:

- **PostgreSQL 17** with a private Docker network, a named data volume, two databases and a non-superuser application role. To use an existing PostgreSQL server instead, pass `--database external` on first setup. Supply two distinct databases on the same TLS-enabled server and a role with access to both public schemas. The bundled backup client supports PostgreSQL through major version 17.
- **Caddy** on ports 80 and 443 with persistent certificates. Setup checks all four names over trusted HTTPS using a host-specific response. Caddy forwards normal traffic to the release's nginx on loopback port 8080. If the VPS already runs a TLS proxy, pass `--proxy external` and forward all four names to `127.0.0.1:8080`, preserving Host and WebSocket upgrades. In that mode the operator verifies TLS at the existing proxy.
- **Operator configuration** at `/srv/tsada/operator.env`, readable only by root. Store a secure off-server copy, particularly the encryption key. Repeat `sudo ./casino setup` after an interruption. It preserves the credentials and database contents.
- **Backups** in `/srv/tsada/backups`. Setup runs the first backup and enables `tsada-backup.timer` for daily dumps of both databases. Each completed directory contains two custom-format archives. Local backups are retained for at least seven days. To additionally copy backups to mounted off-server storage, run `sudo ./casino setup --backup-mount /mnt/operator-backups`. The service reports failure when that filesystem is unmounted. Configure retention at the backup destination.

Inspect the schedule with `systemctl list-timers tsada-backup.timer` and the latest result with `journalctl -u tsada-backup.service`. To rehearse recovery, use `pg_restore --exit-on-error --no-owner` against **two new empty databases** and verify them with a separate installation using the saved operator configuration. The two dumps are taken sequentially. Pause writes and drain workers before taking a backup for a coordinated rollback.

### Use the prepared server with a release

Run the following commands in a root shell from the directory of the selected release. Set its exact image tag. Keep the generated overlay last so nginx binds to loopback and all database clients join the operator network.

```bash
set -e
export IMAGE_TAG=v0.2.2
dc() {
  docker compose -p tsada --env-file /srv/tsada/operator.env \
    -f docker-compose.yml -f docker-compose.prod.yml -f /srv/tsada/setup/app.yaml "$@"
}
dc config --quiet
dc pull api frontend admin nginx redis
dc run --rm --no-deps --pull never api php artisan migrate --force
# First installation only:
for seeder in CurrencySeeder CountrySeeder LanguageSeeder; do
  dc run --rm --no-deps --pull never api php artisan db:seed --class="$seeder" --force
done
dc run --rm --no-deps --pull never api php artisan admin:create operator@example.com
dc up -d --no-build --pull never
dc ps
```

Verify the API at `https://<api-domain>/up`, the operator login, the player site and a WebSocket connection. On upgrades use the new checkout and its release notes with the same Compose project, overlay and operator configuration. Prepare images first, drain traffic and workers, stop the old application and back up both databases before applying migrations. Reuse the existing administrator and reference data. The separate `tsada-host` project keeps PostgreSQL, the backup schedule and TLS independent of application upgrades.

### Dashboard updates

The first updater-capable version must be installed manually using the release procedure above. The original v0.1.0 images lack the required API and image labels. Run setup from the matching checkout before starting that release. The updater supports a single managed Compose project with the bundled Caddy proxy. It uses outbound HTTPS to GitHub Releases and GHCR, a private Unix socket mounted only in the API, and a systemd service outside the release containers. There is no public management port.

Setup enables stable release checks every six hours. Verified admins can open **Settings → Updates** or use the header notification. The demo and unmanaged stacks cannot install updates. To enable installation, provision a trusted release verification public key obtained independently from the publisher and specify the numeric ID of an existing verified administrator. The [release public key](infra/operator/release-public.pem) has the following SHA-256 fingerprint (DER SubjectPublicKeyInfo). Confirm it through an independent trusted channel before using it.

```text
94652a34263257e1a0a3b1059cf8d460f322224a6314aaad12f6c5941a61b37b
```

Check the fingerprint, then repeat setup with the same operator configuration.

```bash
openssl pkey -pubin -in infra/operator/release-public.pem -outform DER | openssl dgst -sha256
```

```bash
sudo ./casino setup --release-key infra/operator/release-public.pem --update-owner-id "$ADMIN_ID"
```

Only add `--provider-retries-confirmed` after confirming your providers' maintenance procedures and redelivery behavior, including renewed authentication for expired requests. This confirmation persists on the host. A site with active payment or gaming providers or wallet addresses is blocked until confirmation. During draining, Cpay and Slotegrator settlements still reach their authenticated handlers. During the final write freeze, requests receive HTTP 503 and Retry-After. The updater does not store callbacks received during this freeze. If delivery cannot be guaranteed, coordinate a manual window with the providers instead. Reassess this setting when changing providers.

Use **Check for updates** and **Run preflight**. The owner confirms their password to install immediately or schedule a local time within seven days. Confirmation expires after 15 minutes. A scheduled installation rechecks the owner, signed release, exact image digests, migration count, database connections and disk space. A missed window of more than five minutes is cancelled. Different Compose files or an unsupported source version require a manual upgrade. The updater never downloads or executes release-supplied host scripts. Keep the existing keys, operator environment and host services.

The status page at `/.well-known/tsada-update` remains available through Caddy. It displays the current phase only. The private dashboard retains the last 30 installation results. New operations pause before both databases are backed up. Open bets, payments in flight, queued jobs or an unsuccessful backup stop the update. The previous application can restart automatically until migration starts. After migration starts, a failure keeps maintenance enabled. No database is automatically restored.

For interrupted deployments, inspect the systemd journal and private update state. Verify both databases, reconcile external transactions and use the matching release and credentials. If restoration is needed, rehearse it against fresh databases and reconcile any writes after the backup first. The previous and candidate image overrides are kept separately from the active override in the operator directory. Once a complete matching stack is running and verified, stop the updater service, run `sudo python3 /srv/tsada/setup/updater.py acknowledge-recovery <verified-version>` and start the service again. This root-only action checks services before reopening traffic. Never clear a maintenance marker to bypass a failed check.

## Run locally

Use Docker Engine with Compose v2, Make, Bash, OpenSSL and a PostgreSQL server reachable from the containers. Run application tooling inside Docker. The development stack expects two existing databases. Only the isolated test profile starts PostgreSQL itself.

1. Clone or download the repository and open its root. Map the local hosts to the loopback address in your hosts file.

   ```text
   127.0.0.1 app.tsadacasino.local admin.tsadacasino.local api.tsadacasino.local reverb.tsadacasino.local
   ```

2. Create two empty development databases, for example `tsadacasino` and `tsadacasino_slotegrator`. Give the development role permission to create tables in each target schema. On Docker Desktop a host database is reachable via `host.docker.internal`. On Linux use a reachable host address for both connections.

3. For a fresh checkout, create a private root `.env` with a unique encryption key. Run this once. Keep the existing key on upgrades because encrypted settings depend on it. Migrating encrypted data may be necessary before retiring an old shared development key.

   ```bash
   (umask 077; set -C; { cat .env.example; printf '\nAPP_KEY=base64:%s\n' "$(openssl rand -base64 32)"; } > .env)
   ```

   Set `DB_HOST`, `DB_PORT`, `POSTGRES_DB`, `POSTGRES_USER` and `POSTGRES_PASSWORD` in that file. Set the corresponding `SLOTEGRATOR_DB_*` values, including `DATABASE`, `USERNAME` and `PASSWORD`. Align all browser URLs with the port nginx publishes. For the example domains and port 8080 use these entries, replacing any existing setting of the same name.

   ```dotenv
   NGINX_HTTP_PORT=8080
   APP_URL=http://api.tsadacasino.local:8080
   NUXT_PUBLIC_API_BASE_URL=http://api.tsadacasino.local:8080
   ADMIN_APP_URL=http://admin.tsadacasino.local:8080
   FRONTEND_APP_URL=http://app.tsadacasino.local:8080
   ```

4. Install the locked PHP dependencies into the API bind mount before starting the workers. The Nuxt containers install their own packages on startup.

   ```bash
   docker compose -f docker-compose.yml -f docker-compose.override.yml build api
   docker compose -f docker-compose.yml -f docker-compose.override.yml run --rm --no-deps api composer install
   make dev-up
   docker compose -f docker-compose.yml -f docker-compose.override.yml exec api php artisan migrate --seed
   docker compose -f docker-compose.yml -f docker-compose.override.yml exec api php artisan admin:create admin@example.com
   ```

   Use your own administrator address. The command prompts for a password and preserves existing accounts. Seeding adds reference and demo data to the local installation.

5. Open the [player site](http://app.tsadacasino.local:8080) or [admin dashboard](http://admin.tsadacasino.local:8080). The [API health endpoint](http://api.tsadacasino.local:8080/up) checks Laravel startup. Use `make dev-down` to stop the local stack, including its test services.

The [root environment example](.env.example) and [Compose service definitions](docker-compose.yml) show which settings are passed to each container. Optional features have their own settings, including S3-compatible storage for admin uploads and provider credentials. Keep real credentials in private environment or provider settings. A production deployment needs explicit private `APP_KEY` and `REVERB_APP_SECRET` values. The local setup uses development defaults.

## Tests and engineering guides

The player app verifies saved tokens with `/api/player/me` before restoring a session. A 401 clears the token. If the API is temporarily unavailable at startup, the app stays in guest mode and retries the saved token on the next page load. Run the session tests in the development frontend container with synthetic responses.

```bash
docker compose -f docker-compose.yml -f docker-compose.override.yml exec frontend node --experimental-strip-types --test tests/player-session.test.mjs
```

The admin app checks saved sessions with `GET /api/admin/me` before rendering protected pages. Deploy the API first. The endpoint requires a verified admin account. A 401 or 403 clears the saved token.

```bash
docker compose -f docker-compose.yml -f docker-compose.override.yml exec admin node --experimental-strip-types --test tests/admin-session.test.mjs
```

Run API tests through the isolated test wrapper.

```bash
./scripts/test-safe.sh
./scripts/test-safe.sh --filter=AdminAuthTest
```

The wrapper checks both PostgreSQL connections in the test profile. See [agent and build instructions](AGENTS.md), the [contribution guide](CONTRIBUTING.md) and [Copilot command conventions](.github/copilot-instructions.md).

See the [standalone Go runtime](docs/go-runtime.md) for the five commands and the disposable installation test. Run `./scripts/test-go-runtime.sh` for a PHP-free rehearsal or add `--switch` for the isolated Laravel → Go → Laravel client comparison. Production deployments still use the existing release path.

The [Go migration pilot](docs/go-migration.md) covers public and protected reads plus selected writes on isolated test databases. To compare the same PHP fixtures against Laravel and the test-only Go service, run `./scripts/test-safe.sh --target=both`. Compare state changes separately with `./scripts/test-safe.sh --target=writes`. To repeat one scenario on both targets, append `--filter=BetProjectionWriteTest`. Use the default isolated test database names and run one suite at a time. See the [checkpoint log](docs/go-migration-log.md) for verified results and remaining work.

- [Rules engine](apps/api/docs/rules-engine-foundation.md) and [bonus accounting policies](apps/api/docs/bonus-policy-modes.md)
- [Banner management](apps/api/docs/banner-management-admin-guide.md) and [admin image uploads](apps/api/docs/admin-image-uploads.md)
- [Optional Google tag configuration](apps/api/docs/google-tag-admin-guide.md)

## Community and security

Use repository Issues for reproducible bugs and feature proposals. Maintainers review community and sponsored changes under the same technical criteria. See [support channels](SUPPORT.md), [governance](GOVERNANCE.md), the [code of conduct](CODE_OF_CONDUCT.md) and the [draft contributor agreement](CLA.md). Report suspected vulnerabilities privately using the [security policy](SECURITY.md).

## License and operator responsibilities

Original project software is licensed under GNU AGPL version 3 only (`AGPL-3.0-only`). If you modify the program and users interact with that version over a network, section 13 requires that you prominently offer those users access to its Corresponding Source at no charge. See the [complete license](LICENSE), [ownership statement](COPYRIGHT.md) and [third-party notices](THIRD_PARTY_NOTICES.md). Separate commercial terms depend on the rights the licensor holds. [Commercial licensing](COMMERCIAL.md)

An operator is responsible for authorizations, responsible gambling safeguards and compliance in each market it serves. This software conveys no gambling licence or independent certification. [Regulatory disclaimer](DISCLAIMER.md)
