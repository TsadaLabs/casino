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

- API (Laravel): `api`
- Frontend (Nuxt): `frontend`
- Admin (Nuxt): `admin`
- Test API (isolated profile): `api-test`

## Required command patterns

### API (Laravel)

```bash
docker compose -f docker-compose.yml -f docker-compose.override.yml exec api php artisan <command>
docker compose -f docker-compose.yml -f docker-compose.override.yml exec api composer <command>
```

Examples:

```bash
docker compose -f docker-compose.yml -f docker-compose.override.yml exec api php artisan migrate
docker compose -f docker-compose.yml -f docker-compose.override.yml exec api php artisan make:migration add_field_to_table
docker compose -f docker-compose.yml -f docker-compose.override.yml exec api composer dump-autoload
```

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

- Run Laravel migrations in `api` container.
- `migrate:fresh` requires all configured databases to exist (including `SLOTEGRATOR_DB_DATABASE`) and have create privileges on schema.

Examples:

```bash
docker compose -f docker-compose.yml -f docker-compose.override.yml exec api php artisan migrate
docker compose -f docker-compose.yml -f docker-compose.override.yml exec api php artisan migrate:fresh
```

## If container is not running

Start (or restart) stack first:

```bash
docker compose -f docker-compose.yml -f docker-compose.override.yml up -d --build
```

For test profile:

```bash
docker compose -f docker-compose.yml -f docker-compose.override.yml --profile test up -d
```

## Safety checks before running commands

- Ensure target service is up.
- Use the correct service for command scope (`api`, `frontend`, `admin`, `api-test`).
- Never substitute with host execution even if host has matching runtime versions.
