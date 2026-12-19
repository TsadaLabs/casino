# Copilot Instructions

## Environment policy (mandatory)

- Local development in this repository is **Docker-only**.
- Do **not** run project commands directly on host (no `php artisan`, `composer`, `npm`, `pnpm`, `node`, `phpunit` on host).
- Run every app command inside the correct container via `docker compose exec`.

## Compose files

Always use:

- `docker-compose.yml`
- `docker-compose.override.yml`

Command prefix:

```bash
docker compose -f docker-compose.yml -f docker-compose.override.yml
```

## Service mapping

- Go backend: `api`, `worker`, `scheduler`, `websocket`, `migrate`
- Frontend (Nuxt): `frontend`
- Admin (Nuxt): `admin`
- Test API (isolated profile): `api-test`

## Required command patterns

### Go API

```bash
docker compose -f docker-compose.yml -f docker-compose.override.yml exec api casino api -list-routes
docker compose -f docker-compose.yml -f docker-compose.override.yml --profile test run --rm --no-deps api-go-test go test -mod=readonly ./...
```

The stable Laravel installer uses `docker-compose.laravel.yml`. Use the `test` profile for PHP comparisons.

### Frontend/Admin

```bash
docker compose -f docker-compose.yml -f docker-compose.override.yml exec frontend npm <command>
docker compose -f docker-compose.yml -f docker-compose.override.yml exec admin npm <command>
```

## Tests policy

- Tests must run only in isolated test profile (`api-test` + `postgres-test`).
- Preferred (and mandatory by default) entrypoint:

```bash
./scripts/test-safe.sh
```

- Allowed alternative only when explicitly needed:

```bash
docker compose -f docker-compose.yml -f docker-compose.override.yml --profile test exec api-test php artisan test <args>
```

- Do **not** run tests via `api` service (forbidden):

```bash
docker compose -f docker-compose.yml -f docker-compose.override.yml exec api php artisan test ...
```

- Examples:

```bash
./scripts/test-safe.sh
./scripts/test-safe.sh --filter=AdminCatalogCrudTest
```

## Migrations policy

Local Go startup applies embedded migrations to the project's two PostgreSQL databases before any Go service starts. Keep the data and credential volumes together. Test Laravel migrations through the guarded PHP wrapper on disposable databases.

## If container is not running

Start (or restart) stack first:

```bash
docker compose -f docker-compose.yml -f docker-compose.override.yml up -d --build
```

For test profile:

```bash
docker compose -f docker-compose.yml -f docker-compose.override.yml --profile test up -d api-test postgres-test
```

## Safety checks before running commands

- Ensure target service is up.
- Use the correct service for command scope (`api`, `frontend`, `admin`, `api-test`).
- Never substitute with host execution even if host has matching runtime versions.
