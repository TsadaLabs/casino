# Copilot Instructions

## Environment policy (mandatory)

- Local development in this repository is **Docker-only**.
- Keep Go and Node toolchains inside their designated containers.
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
- Frontend (Vue and Vite): `frontend`
- Admin (Nuxt): `admin`
- Test API (isolated profile): `api-go-test`

## Required command patterns

### Go API

```bash
docker compose -f docker-compose.yml -f docker-compose.override.yml exec api casino api -list-routes
docker compose -f docker-compose.yml -f docker-compose.override.yml --profile test run --rm --no-deps api-go-test go test -mod=readonly ./...
```


### Frontend/Admin

```bash
docker compose -f docker-compose.yml -f docker-compose.override.yml exec frontend npm <command>
docker compose -f docker-compose.yml -f docker-compose.override.yml exec admin npm <command>
```

## Tests and migrations

Run `./scripts/test-safe.sh` for Go checks and disposable integration databases. Use `--unit`, `--contracts` or `--filter=TestName` for focused runs. Run `./scripts/test-operator.sh` and `./scripts/test-go-release.sh` to validate packaging. Never run destructive tests on shared or development services. Use synthetic data only. Do not waive database guards.

Follow [AGENTS.md](../AGENTS.md) for financial, migration and access controls. Verify the target service, both database connections and the operation before execution. Use `make dev-up` for development only.
