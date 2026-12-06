#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

COMPOSE_ARGS=(-f docker-compose.yml -f docker-compose.override.yml --profile test)

docker compose "${COMPOSE_ARGS[@]}" up -d api-test postgres-test

# Ensure tests always use fresh runtime config from current container env.
docker compose "${COMPOSE_ARGS[@]}" exec -T api-test php artisan optimize:clear >/dev/null

env_dump="$({
  docker compose "${COMPOSE_ARGS[@]}" exec -T api-test php artisan tinker --execute='
    $default = (string) config("database.default");
    $defaultHost = (string) data_get(config("database.connections"), $default . ".host", "");
    $defaultDatabase = (string) data_get(config("database.connections"), $default . ".database", "");
    $slotegratorHost = (string) config("database.connections.slotegrator.host", "");
    $slotegratorDatabase = (string) config("database.connections.slotegrator.database", "");

    printf(
        "APP_ENV=%s\nDB_CONNECTION=%s\nDB_HOST=%s\nDB_DATABASE=%s\nSLOTEGRATOR_DB_HOST=%s\nSLOTEGRATOR_DB_DATABASE=%s\n",
        app()->environment(),
        $default,
        $defaultHost,
        $defaultDatabase,
        $slotegratorHost,
        $slotegratorDatabase,
    );
  '
} | tr -d '\r')"

echo "$env_dump"

app_env="$(echo "$env_dump" | awk -F= '/^APP_ENV=/{print $2}')"
db_connection="$(echo "$env_dump" | awk -F= '/^DB_CONNECTION=/{print $2}')"
db_host="$(echo "$env_dump" | awk -F= '/^DB_HOST=/{print $2}')"
db_database="$(echo "$env_dump" | awk -F= '/^DB_DATABASE=/{print $2}')"
slotegrator_db_host="$(echo "$env_dump" | awk -F= '/^SLOTEGRATOR_DB_HOST=/{print $2}')"
slotegrator_db_database="$(echo "$env_dump" | awk -F= '/^SLOTEGRATOR_DB_DATABASE=/{print $2}')"

if [[ "$app_env" != "testing" ]]; then
  echo "[test-safe] Guard failed: APP_ENV must be 'testing', got '$app_env'" >&2
  exit 1
fi

if [[ "$db_connection" != "pgsql" ]]; then
  echo "[test-safe] Guard failed: DB_CONNECTION must be 'pgsql', got '$db_connection'" >&2
  exit 1
fi

if [[ "$db_host" != "postgres-test" ]]; then
  echo "[test-safe] Guard failed: DB_HOST must be 'postgres-test' for pgsql tests, got '$db_host'" >&2
  exit 1
fi

if [[ "$db_database" != *test* ]]; then
  echo "[test-safe] Guard failed: DB_DATABASE must be a test DB, got '$db_database'" >&2
  exit 1
fi

if [[ "$slotegrator_db_host" != "postgres-test" ]]; then
  echo "[test-safe] Guard failed: SLOTEGRATOR_DB_HOST must be 'postgres-test', got '$slotegrator_db_host'" >&2
  exit 1
fi

if [[ "$slotegrator_db_database" != *test* ]]; then
  echo "[test-safe] Guard failed: SLOTEGRATOR_DB_DATABASE must be a test DB, got '$slotegrator_db_database'" >&2
  exit 1
fi

if [[ $# -eq 0 ]]; then
  docker compose "${COMPOSE_ARGS[@]}" exec api-test php artisan test
else
  docker compose "${COMPOSE_ARGS[@]}" exec api-test php artisan test "$@"
fi
