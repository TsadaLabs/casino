#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

if [[ ! -f .env ]]; then
  echo "[prod-up] Missing .env. Create it from your production secrets source before deploy." >&2
  exit 1
fi

./scripts/check-prod-env.sh

API_WORKER_SCALE="${API_WORKER_SCALE:-8}"

COMPOSE_ARGS=(
  --env-file .env
  -f docker-compose.laravel.yml
  -f docker-compose.prod.yml
)

docker compose "${COMPOSE_ARGS[@]}" pull
docker compose "${COMPOSE_ARGS[@]}" up -d --force-recreate --remove-orphans --scale "api-worker=${API_WORKER_SCALE}"
