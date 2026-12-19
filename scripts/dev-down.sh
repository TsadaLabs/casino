#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

COMPOSE_ARGS=(
	-f docker-compose.yml
	-f docker-compose.override.yml
	--profile test
)

docker compose "${COMPOSE_ARGS[@]}" down --remove-orphans
