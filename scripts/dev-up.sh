#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

if [[ ! -f .env ]]; then
  app_key="$(openssl rand -base64 32)"
  (umask 077; { cat .env.example; printf '\nAPP_KEY=base64:%s\n' "$app_key"; } > .env)
fi

docker compose -f docker-compose.yml -f docker-compose.override.yml up -d --build
