# Tsada Casino

**[Live demo](https://tsadabet.com/) · [Platform overview](https://tsadalabs.com/products/open-source-casino) · [Documentation](https://tsadalabs.com/docs/casino) · [Run locally with Docker](https://tsadalabs.com/docs/casino/local-development) · [Releases](https://github.com/TsadaLabs/casino/releases)**

Tsada Casino is an open-source casino platform you can host on your own infrastructure. The [static Vue player lobby](apps/frontend/README.md) and Nuxt operator dashboard use a PostgreSQL-backed API. Go serves the API, runs background work and delivers live updates. You can trace a withdrawal from the player’s request through the wallet ledger to the operator’s review.

[![TsadaBet desktop lobby with game search, categories and publishers](.github/images/player-lobby.png)](https://tsadabet.com/)

*Local preview with sample categories and publishers. [View the mobile layout](.github/images/mobile-lobby.png).*

## Explore the platform

- **Try the player interface.** Open the [TsadaBet live demo](https://tsadabet.com/). The catalog depends on the configured providers. Use test data only and do not send funds.
- **Run your own copy.** Follow the [local development guide](#run-locally) or [Go installation guide](docs/go-runtime.md). Check the [changelog](CHANGELOG.md) before upgrading.
- **Work with the team.** [TsadaLabs](https://tsadalabs.com/) helps operators build, maintain and modernize casino platforms, from provider integrations to production infrastructure.

The project is under active development. Independent operators can share improvements to the core platform while managing their own deployments.

## TsadaLabs open-source ecosystem

[![Tsada Casino requests games, launches and round history from Tsada RGS. The RGS calls the casino wallet through iGSP.](https://tsadalabs.com/igsp-architecture.svg)](https://tsadalabs.com/igsp?utm_source=github&utm_medium=referral&utm_campaign=igsp&utm_content=casino_readme_diagram)

| Project | Role | Start here |
| --- | --- | --- |
| [Tsada Casino](https://github.com/TsadaLabs/casino) | Open-source casino platform for player accounts, lobby and wallet | [Casino docs](https://tsadalabs.com/docs/casino) |
| [Tsada RGS](https://github.com/TsadaLabs/rgs) | Open-source remote game server for slots and instant games | [RGS docs](https://tsadalabs.com/docs/rgs) |
| [iGSP](https://github.com/TsadaLabs/igsp) | Open standard for game launches, wallet calls and round history | [Integration guide](https://tsadalabs.github.io/igsp/integration-guide.html) |

[Follow one sandbox round](https://tsadalabs.com/igsp?utm_source=github&utm_medium=referral&utm_campaign=igsp&utm_content=casino_readme) from launch to settlement. The example links to the relevant code in both repositories. Use synthetic funds only.

[Connect the casino wallet to Tsada RGS](docs/igsp.md) using the optional sandbox adapter.

## What works in this tree

| Area | Implemented functionality |
| --- | --- |
| Player experience | Game catalog, categories and publishers, player sessions, authentication, wallet statements and withdrawal requests |
| Operations | Admin access, player and tag management, withdrawal review, banners, country availability and provider configuration |
| Financial records | Per-currency wallets, integer minor-unit ledger entries, idempotent postings and separate cash and bonus accounting |
| Integrations | Cpay payment flows and webhook inbox, Slotegrator game launches and transaction callbacks, GamingDBX catalog synchronization |
| Promotions | Configurable bonus policies, ranks and event-driven rules with execution records |

Live games, payments and message delivery depend on the operator's provider arrangements. Use synthetic data for evaluation.

## Architecture and installation

[Go](apps/api-go) runs five commands from one image. The API, WebSocket service, scheduler and worker share a pair of dedicated PostgreSQL databases and a private Redis instance. The migration command owns schema setup. Only the API can request an update through the optional host agent. Neither client has Docker access.

For a signed installation, use the [Go operator guide](docs/go-runtime.md) and [v0.10.0 release notes](https://github.com/TsadaLabs/casino/releases/tag/v0.10.0). **For versions before v0.5.0, upgrade the [host operator and update agent](docs/go-runtime.md#static-player-upgrade) before applying v0.10.0.** See [provider credentials](docs/go-runtime.md#provider-credentials) before enabling dashboard key management. Upgrading from RC1 through RC4 ends existing sessions. Laravel installations require a separate fresh setup. There is no data import. Earlier source is preserved in [archive/laravel-reference](https://github.com/TsadaLabs/casino/tree/archive/laravel-reference).

## Run locally

Docker Compose v2 starts Go, the Vite player and Nuxt admin development servers, nginx, PostgreSQL and Redis. Add the following hosts entry for local browser access.

```text
127.0.0.1 app.tsadacasino.local admin.tsadacasino.local api.tsadacasino.local reverb.tsadacasino.local
```

Run `make dev-up` or the equivalent Compose command.

```bash
docker compose up -d --build --wait
```

Open the [player site](http://app.tsadacasino.local:8080), [admin login](http://admin.tsadacasino.local:8080/login) or [API health check](http://api.tsadacasino.local:8080/up). Only nginx publishes a port, bound to loopback. Older root `.env` files may set a different `NGINX_HTTP_PORT`. Go uses dedicated local databases, independent of any previous Laravel database configuration.

On the first start, PostgreSQL provisions empty main and Slotegrator databases. The migration service creates the first administrator, then exits successfully. Its default email is `admin@example.test`. To choose another email, set `CASINO_ADMIN_EMAIL` before the first start. The generated password lives in the project's private bootstrap volume. On macOS, copy it without printing it.

```bash
docker compose exec -T postgres cat /local/owner/admin-password | pbcopy
```

On other systems, replace `pbcopy` with a local clipboard utility. Change the initial password after login. Use only synthetic provider credentials locally. The development stack generates a persistent encryption key in the writer volume and keeps live withdrawals disabled. The `reverb` network alias points to Go for compatibility with the clients.

Use `make dev-down` to stop the stack. Preserve the PostgreSQL data and credential volumes together. Restart with `make dev-up` to apply new migrations and rebuild changed code.

## Tests and engineering guides

```bash
./scripts/test-safe.sh --unit
./scripts/test-safe.sh --filter=TestApprovalValue
./scripts/test-safe.sh --contracts
./scripts/test-safe.sh
./scripts/test-operator.sh
./scripts/test-go-release.sh
```

The full backend suite creates isolated databases and Redis, runs [HTTP contracts](apps/api-go/acceptance/routes.txt), exercises settlement and retries, and restores both databases. The operator check verifies a published signature and renders Compose without starting the deployment. The release rehearsal boots the nginx player image, Nuxt admin and Go, then checks them in Chromium.

- [Runtime and recovery](docs/go-runtime.md) and [migration journal](docs/go-migration-log.md)
- [Rules](docs/rules-engine-foundation.md) and [bonus policies](docs/bonus-policy-modes.md)
- [Banners](docs/banner-management-admin-guide.md), [media](docs/admin-image-uploads.md) and [tracking](docs/google-tag-admin-guide.md)

## Community and security

Use repository Issues for reproducible bugs and feature proposals. Maintainers review community and sponsored changes under the same technical criteria. See [support channels](SUPPORT.md), [governance](GOVERNANCE.md), the [code of conduct](CODE_OF_CONDUCT.md) and the [draft contributor agreement](CLA.md). Report suspected vulnerabilities privately using the [security policy](SECURITY.md).

## License and operator responsibilities

Original project software is licensed under GNU AGPL version 3 only (`AGPL-3.0-only`). If you modify the program and users interact with that version over a network, section 13 requires that you prominently offer those users access to its Corresponding Source at no charge. See the [complete license](LICENSE), [ownership statement](COPYRIGHT.md) and [third-party notices](THIRD_PARTY_NOTICES.md). Separate commercial terms depend on the rights the licensor holds. [Commercial licensing](COMMERCIAL.md)

An operator is responsible for authorizations, responsible gambling safeguards and compliance in each market it serves. This software conveys no gambling licence or independent certification. [Regulatory disclaimer](DISCLAIMER.md)
