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

# Compose can leave the project network behind when non-compose containers are attached.
# Remove it only when it's safe (no attached containers).
project_name="${COMPOSE_PROJECT_NAME:-$(basename "$ROOT_DIR" | tr '[:upper:]' '[:lower:]' | tr -cd 'a-z0-9_-')}"
network_name="${project_name}_tsada_net"

if docker network inspect "$network_name" >/dev/null 2>&1; then
	attached_count="$(docker network inspect "$network_name" --format '{{len .Containers}}' 2>/dev/null || echo 0)"
	if [[ "$attached_count" == "0" ]]; then
		docker network rm "$network_name" >/dev/null 2>&1 || true
	else
		echo "[dev-down] Network '$network_name' still has $attached_count attached container(s)." >&2
		echo "[dev-down] Inspect with: docker network inspect $network_name" >&2
	fi
fi
