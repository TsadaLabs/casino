# Working in Tsada Casino

**Tsada Casino** is an open-source casino platform by **TsadaLabs**. Use the official name **Tsada Casino** in the UI, README, documentation, package descriptions and release notes. Describe the product as open source. Avoid “Open Casino” and “TsadaLabs Casino” as current product names. Preserve exact technical identifiers and historical references.

## Find the owner of a change

| Path | Responsibility |
| --- | --- |
| [apps/api-go](apps/api-go) | Default local API, scheduler, workers, WebSocket service and embedded database migrations. |
| [Financial services](apps/api-go/internal/commands) | Trace deposits, payouts and provider callbacks through [ledger.Post](apps/api-go/internal/ledger/service.go), the transaction and the worker. |
| [Rules](apps/api-go/internal/rules) | Condition validation and event-driven execution. Check delivery history and deduplication. |
| [Operator](apps/api-go/cmd/operator) | Signed releases, installation, backups, maintenance and the optional update agent. |
| [Player app](apps/frontend) and [admin app](apps/admin) | Vue 3 and Tailwind with Node 22 for builds. The player uses Vite, Vue Router and static HTML served by nginx. Admin uses Nuxt 4. Use existing pages, components and composables. |
| [Container builds](docker) and [proxy](infra/nginx) | nginx routes the API, player, admin and WebSocket hostnames. The local Reverb alias points to Go. Main and Slotegrator PostgreSQL connections are distinct. Redis is a separate service. |

## Local commands

Run Go toolchain, Node, npm and test commands inside the correct container. Use both development Compose files. Complete the [first-time setup](README.md) before running these commands.

```bash
make dev-up
docker compose -f docker-compose.yml -f docker-compose.override.yml ps
docker compose -f docker-compose.yml -f docker-compose.override.yml exec api casino api -list-routes
./scripts/test-safe.sh --unit
docker compose -f docker-compose.yml -f docker-compose.override.yml exec frontend npm run build
docker compose -f docker-compose.yml -f docker-compose.override.yml exec admin npm run build
make dev-down
```

Use `./scripts/test-safe.sh` for the full backend suite, `--contracts` for isolated HTTP contracts and `--filter=TestName` for focused Go unit tests. The wrapper builds test images and uses dedicated disposable PostgreSQL databases and Redis. Never run tests against the development `api` service or against any shared database. Keep financial fixtures synthetic. For a UI change, build and exercise the affected app. [Copilot command reference](.github/copilot-instructions.md)

## Financial integrity

- Use the existing deposit, withdrawal, bonus and provider workflows and their ledger posting paths. Never assign, increment or repair a wallet balance directly from a controller, job, seeder or ad hoc SQL.
- Represent postings in integer minor units using the currency's precision. Preserve decimal strings where required at provider boundaries. Never introduce binary floating-point arithmetic for money.
- In [ledger.Post](apps/api-go/internal/ledger/service.go), preserve the database transaction, wallet row lock and lookup by wallet, transaction type, scope and idempotency key. Keep the ledger entry, transaction record and balance change atomic. A retry must return the existing result without a second posting.
- Preserve unique constraints, before/after amounts, references to the originating payment, bet or bonus and audit events. Protect cash and bonus funds independently. Review separate database connections explicitly. A transaction on the main connection cannot roll back an external payout or a write on another connection.
- Preserve durable webhook receipt, replay handling and provider references across job retries and failures. Exercise duplicates, insufficient funds, currency precision, concurrent attempts and rollback or reconciliation behavior as applicable. Check side effects as well as the returned HTTP status.

## HTTP, data and security

Use the established route group, request validation, resource shape, pagination and error codes. Match existing bearer-token checks, admin middleware, player ownership checks, internal-token verification and provider-specific callback authentication. Never bypass authentication or authorization. Preserve rate limits, country availability, responsible gambling and compliance controls. Redact secrets and personal or payment data from logs, tests, screenshots and issues.

Local Go migrations run automatically on startup. Append numbered SQL to `apps/api-go/internal/schema` and register it in `migrate.go` for the correct database. Never edit installed migrations. Exercise both connections only through the guarded disposable test project. A fresh rebuild drops data and is safe only for explicitly disposable targets.

```bash
./scripts/test-safe.sh
```

Check existing records and queued jobs against old and new representations. Preserve audit records through migrations. Specify rollback or recovery steps and identify any irreversible operation.

## Review and handoff

Keep each change small enough to review independently. Follow gofmt, go vet and neighboring Vue/TypeScript style. Reuse existing services and contracts, and avoid speculative abstractions, unnecessary packages and unrelated refactoring. Verify generated changes yourself. Update English documentation, notices and tests when their subject changes. Report what you tested, including any missing verification. [Contribution guide](CONTRIBUTING.md)

Pushing a `v*` tag publishes release images to GHCR. Operators manage deployments separately. Keep hostnames, credentials and operator runbooks out of public materials. Never access a shared host, deploy, publish artifacts or change visibility as part of ordinary local review.
