#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

# Load .env when present, but let explicitly exported shell vars override it.
if [[ -f .env ]]; then
  set -a
  # shellcheck disable=SC1091
  source .env
  set +a
fi

missing=()

require_var() {
  local var_name="$1"
  if [[ -z "${!var_name:-}" ]]; then
    missing+=("$var_name")
  fi
}

require_effective() {
  local label="$1"
  local value="$2"
  if [[ -z "$value" ]]; then
    missing+=("$label")
  fi
}

require_var "IMAGE_REGISTRY"
require_var "IMAGE_TAG"
require_var "APP_KEY"
require_var "REVERB_APP_SECRET"
require_var "API_DOMAIN"
require_var "DB_HOST"

effective_db_port="${DB_PORT:-${POSTGRES_PORT:-}}"
effective_db_database="${DB_DATABASE:-${POSTGRES_DB:-}}"
effective_db_username="${DB_USERNAME:-${POSTGRES_USER:-}}"
effective_db_password="${DB_PASSWORD:-${POSTGRES_PASSWORD:-}}"

require_effective "DB_PORT|POSTGRES_PORT" "$effective_db_port"
require_effective "DB_DATABASE|POSTGRES_DB" "$effective_db_database"
require_effective "DB_USERNAME|POSTGRES_USER" "$effective_db_username"
require_effective "DB_PASSWORD|POSTGRES_PASSWORD" "$effective_db_password"

if (( ${#missing[@]} > 0 )); then
  echo "[prod-env-check] Missing required env vars for production deploy:" >&2
  for var_name in "${missing[@]}"; do
    echo "  - $var_name" >&2
  done
  echo "[prod-env-check] Fix .env or export vars before running scripts/prod-up.sh" >&2
  exit 1
fi

echo "[prod-env-check] OK: required production variables are set."
