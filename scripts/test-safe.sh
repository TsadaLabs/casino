#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

COMPOSE_ARGS=(-f docker-compose.yml -f docker-compose.override.yml --profile test)

target=""
case "${1:-}" in
  --target=switch|--target=laravel|--target=go|--target=both|--target=routing|--target=writes|--target=inventory|--target=recovery) target="${1#--target=}"; shift ;;
  --target*) echo "Expected --target=laravel, --target=go, --target=both, --target=routing, --target=inventory, --target=switch, --target=recovery or --target=writes" >&2; exit 2 ;;
esac

if [[ "$target" == switch ]]; then
  [[ "${COMPOSE_PROJECT_NAME:-}" =~ ^casino-go-check-[0-9]+$ && -n "${TEST_ADMIN_PASSWORD:-}" ]] || exit 2
fi

if [[ "$target" == writes ]]; then
  if [[ $# -gt 1 || ( $# -eq 1 && "${1:-}" != --filter=?* ) ]]; then
    echo "Expected --target=writes [--filter=TestName]" >&2
    exit 2
  fi
  write_filter="${1:-}"
  # Each implementation gets a separate PostgreSQL server and private network.
  # Only per-case digests of synthetic results cross project boundaries.
  write_contract() {
    local backend="$1"
    WRITE_TEST_TARGET="$backend" ./scripts/test-safe.sh --write-contract "$write_filter" 3>"$report_dir/$backend"
    test -s "$report_dir/$backend"
  }
  report_dir="$(mktemp -d)"
  trap 'unlink "$report_dir/laravel" 2>/dev/null || true; unlink "$report_dir/go" 2>/dev/null || true; rmdir "$report_dir"' EXIT
  write_contract laravel
  write_contract go
  diff -u "$report_dir/laravel" "$report_dir/go"
  echo "[test-safe] Independent write contract digests match"
  exit 0
fi

if [[ "${1:-}" == --write-contract ]]; then
  case "${WRITE_TEST_TARGET:-}" in
    laravel|go) ;;
    *) exit 2 ;;
  esac
  COMPOSE_ARGS+=(-p "open-casino-contract-$WRITE_TEST_TARGET" -f docker/catalog-test/write.compose.yml)
  trap 'docker compose "${COMPOSE_ARGS[@]}" stop -t 2 simulator write-pilot api-test postgres-test >/dev/null' EXIT
fi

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

if [[ "$target" != inventory ]]; then echo "$env_dump"; fi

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

if [[ "$target" == switch ]]; then
  docker compose "${COMPOSE_ARGS[@]}" exec -T -e TEST_ADMIN_PASSWORD -e CATALOG_TEST_TARGET=both api-test \
    php artisan test tests/Contracts/PrepareSwitch.php --fail-on-empty-test-suite
  exit 0
fi

if [[ "$target" == recovery ]]; then
  [[ "$db_database" == tsada_test && "$slotegrator_db_database" == tsada_test_slotegrator ]] || exit 1
  # The adapter commits fresh synthetic fixtures and no workers run in this profile.
  docker compose "${COMPOSE_ARGS[@]}" exec -T -e CATALOG_TEST_TARGET=both api-test \
    php artisan test tests/Contracts/RecoveryTest.php --fail-on-empty-test-suite

  stream_test_database() {
    docker compose "${COMPOSE_ARGS[@]}" exec -T postgres-test \
      sh -ec 'exec pg_dump --no-owner --no-privileges -U "$POSTGRES_USER" "$1"' sh "$1"
  }
  {
    printf '\\connect main_restore\n'
    stream_test_database tsada_test
    printf '\\connect slots_restore\n'
    stream_test_database tsada_test_slotegrator
  } | docker compose "${COMPOSE_ARGS[@]}" run --rm -T --no-deps catalog-restore-test
  exit 0
fi

if [[ "$target" == inventory ]]; then
  # Only the report goes to stdout. Never forward DB config to the inventory.
  docker compose "${COMPOSE_ARGS[@]}" run -T --rm --no-deps api-go-test \
    sh -ec 'go run -mod=readonly . -list-routes && go run -mod=readonly ./cmd/writepilot -list-routes && go run -mod=readonly ./cmd/casino api -list-routes' |
    docker compose "${COMPOSE_ARGS[@]}" exec -T api-test php tests/Contracts/route-inventory.php
  exit 0
fi

if [[ "${1:-}" == --write-contract ]]; then
  [[ "$db_database" == tsada_test && "$slotegrator_db_database" == tsada_test_slotegrator ]] || exit 1
  services=(simulator)
  if [[ "$WRITE_TEST_TARGET" == go ]]; then services+=(write-pilot); fi
  docker compose "${COMPOSE_ARGS[@]}" up --build --no-deps -d --wait "${services[@]}"
  docker compose "${COMPOSE_ARGS[@]}" exec -T api-test sh -c ': > /tmp/write-contract.digest'
  docker compose "${COMPOSE_ARGS[@]}" exec -T -e WRITE_TEST_TARGET="$WRITE_TEST_TARGET" api-test \
    sh -ec 'if [ -n "$1" ]; then
        case "$1" in --filter=?*) filter="$1" ;; *) exit 2 ;; esac
        exec php artisan test tests/Contracts/*WriteTest.php --fail-on-empty-test-suite "$filter"
      fi
      exec php artisan test tests/Contracts/*WriteTest.php --fail-on-empty-test-suite' sh "${2:-}"
  docker compose "${COMPOSE_ARGS[@]}" exec -T api-test cat /tmp/write-contract.digest >&3
elif [[ -n "$target" ]]; then
  if [[ "$target" != laravel ]]; then
    if [[ "$db_database" != tsada_test || "$slotegrator_db_database" != tsada_test_slotegrator ]]; then
      echo "[test-safe] Catalog comparisons require the default isolated test databases." >&2
      exit 1
    fi
    # Restart on each run so the server always uses the current source.
    docker compose "${COMPOSE_ARGS[@]}" up -d --no-deps --force-recreate --wait --wait-timeout 150 api-go-test
  fi
  if [[ "$target" == routing ]]; then
    compose_test() { docker compose "${COMPOSE_ARGS[@]}" "$@"; }
    compose_test exec -T -e CATALOG_TEST_TARGET=both api-test php artisan test tests/Contracts/RoutingTest.php --fail-on-empty-test-suite
    compose_test build catalog-browser-test
    trap 'compose_test stop -t 2 catalog-router-test >/dev/null' EXIT
    compose_test up -d --force-recreate --no-deps --wait catalog-router-test
    compose_test run --rm --no-deps catalog-browser-test
    for phase in rollback-games draining closed; do
      compose_test exec -T catalog-router-test touch "/tmp/catalog-control/$phase"
      compose_test run --rm --no-deps catalog-browser-test node phases.mjs "$phase"
      compose_test exec -T catalog-router-test unlink "/tmp/catalog-control/$phase"
    done
    compose_test run --rm --no-deps catalog-browser-test node phases.mjs reopened
    exit 0
  fi
  echo "[test-safe] Running catalog contracts against $target"
  docker compose "${COMPOSE_ARGS[@]}" exec -T -e CATALOG_TEST_TARGET="$target" api-test \
    php artisan test --group=catalog-contract --fail-on-empty-test-suite "$@"
elif [[ $# -eq 0 ]]; then
  docker compose "${COMPOSE_ARGS[@]}" exec api-test php artisan test
else
  docker compose "${COMPOSE_ARGS[@]}" exec api-test php artisan test "$@"
fi
