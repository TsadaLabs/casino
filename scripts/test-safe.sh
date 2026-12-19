#!/usr/bin/env bash
set +x
set -euo pipefail
cd "$(dirname "$0")/.."
dc=(docker compose -f docker-compose.yml -f docker-compose.override.yml --profile test run --rm -T --no-deps api-go-test)
[[ $# -le 1 ]] || exit 2
case "${1:-}" in
  --contracts) exec ./scripts/test-go-runtime.sh --contracts ;;
  --filter=?*) exec "${dc[@]}" go test -mod=readonly -run "${1#--filter=}" ./... ;;
  ""|--unit) "${dc[@]}" sh -ec 'test -z "$(gofmt -l .)" && go test -mod=readonly ./... && go vet -mod=readonly ./...' ;;
  *) echo 'Usage: test-safe.sh [--unit|--contracts|--filter=GoRegex]' >&2; exit 2 ;;
esac
if [[ $# == 0 ]]; then exec ./scripts/test-go-runtime.sh; fi
