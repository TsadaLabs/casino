# Working in TsadaLabs Casino

## Find the owner of a change

| Path | Responsibility |
| --- | --- |
| [apps/api-go](apps/api-go) | Default local API, scheduler, workers, WebSocket service and embedded database migrations. |
| [apps/api](apps/api) | Laravel 12 / PHP 8.4. Routes in `routes/api.php` load the admin, player, public, hooks and internal groups. Controllers handle HTTP, Eloquent models persist records, and services implement domain operations. Jobs and events handle queued work and broadcasts. |
| [Financial services](apps/api/app/Services) | `LedgerService`, deposit and withdrawal services, Cpay and Slotegrator handlers. Follow each call through its job, transaction and event before changing it. |
| [Rules](apps/api/app/Support/Rules) | Condition validation, evaluation and event-driven rule execution. Check the rule execution history and deduplication behavior when editing outcomes. |
| [Player app](apps/frontend) and [admin app](apps/admin) | Separate Nuxt 4 / Vue 3 applications with Node 22, Tailwind, Laravel Echo and Pusher clients. Use existing pages, components and composables. |
| [Container builds](docker) and [proxy](infra/nginx) | nginx routes the API, player, admin and WebSocket hostnames. The local Reverb alias points to Go. The stable Laravel worker runs Supervisor. Main and Slotegrator PostgreSQL connections are distinct. Redis is a separate service. |

## Local commands

Run all PHP, Composer, Node, npm and test commands inside the correct container. Use both development Compose files. Complete the [first-time setup](README.md) before running these commands.

```bash
make dev-up
docker compose -f docker-compose.yml -f docker-compose.override.yml ps
docker compose -f docker-compose.yml -f docker-compose.override.yml exec api casino api -list-routes
docker compose -f docker-compose.yml -f docker-compose.override.yml --profile test run --rm --no-deps api-test composer validate
docker compose -f docker-compose.yml -f docker-compose.override.yml exec frontend npm run build
docker compose -f docker-compose.yml -f docker-compose.override.yml exec admin npm run build
make dev-down
```

For API tests, `./scripts/test-safe.sh` starts `api-test` and `postgres-test` and checks the environment, host and database names of **both** connections before invoking PHPUnit. Run a focused test with `./scripts/test-safe.sh --filter=PlayerLedgerTest`. Keep the full suite on that same wrapper. Never run tests against the development `api` service or against any shared database. Keep financial fixtures synthetic. For a UI change, build and exercise the affected app. [Copilot command reference](.github/copilot-instructions.md)

## Financial integrity

- Use the existing deposit, withdrawal, bonus and provider workflows and their ledger posting paths. Never assign, increment or repair a wallet balance directly from a controller, job, seeder or ad hoc SQL.
- Represent postings in integer minor units using the currency's precision. Preserve decimal strings where required at provider boundaries. Never introduce binary floating-point arithmetic for money.
- In [LedgerService](apps/api/app/Services/LedgerService.php), preserve the database transaction, wallet row lock and lookup by wallet, transaction type, scope and idempotency key. Keep the ledger entry, transaction record and balance change atomic. A retry must return the existing result without a second posting.
- Preserve unique constraints, before/after amounts, references to the originating payment, bet or bonus and audit events. Protect cash and bonus funds independently. Review separate database connections explicitly. A transaction on the main connection cannot roll back an external payout or a write on another connection.
- Preserve durable webhook receipt, replay handling and provider references across job retries and failures. Exercise duplicates, insufficient funds, currency precision, concurrent attempts and rollback or reconciliation behavior as applicable. Check side effects as well as the returned HTTP status.

## HTTP, data and security

Use the established route group, request validation, resource shape, pagination and error codes. Match existing Sanctum guards, admin middleware, player ownership checks, internal-token verification and provider-specific callback authentication. Never bypass authentication or authorization. Preserve rate limits, country availability, responsible gambling and compliance controls. Redact secrets and personal or payment data from logs, tests, screenshots and issues.

Local Go migrations run automatically on startup. Create a new Laravel migration for existing Laravel installations. Select the correct main or Slotegrator connection. Spatie settings migrations live in `apps/api/database/settings`. Use the guarded test wrapper below to exercise Laravel migrations only on the isolated test databases. A fresh rebuild drops tables and requires both databases and schema permissions. Use it only for explicitly disposable data.

```bash
./scripts/test-safe.sh
```

Check existing records and queued jobs against old and new representations. Preserve audit records through migrations. Specify rollback or recovery steps and identify any irreversible operation.

## Review and handoff

Keep each change small enough to review independently. Follow PHP EditorConfig, Pint and neighboring Vue/TypeScript style. Reuse existing services and contracts, and avoid speculative abstractions, unnecessary packages and unrelated refactoring. Verify generated changes yourself. Update English documentation, notices and tests when their subject changes. Report what you tested, including any missing verification. [Contribution guide](CONTRIBUTING.md)

Pushing a `v*` tag publishes release images to GHCR. Operators manage deployments separately. Keep hostnames, credentials and operator runbooks out of public materials. Never access a shared host, deploy, publish artifacts or change visibility as part of ordinary local review.
