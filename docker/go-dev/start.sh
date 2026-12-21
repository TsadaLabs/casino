#!/bin/sh
set -eu

database_url() {
  password="$(cat "/local/$1/password")" || return 1
  test -n "$password" || return 1
  printf 'postgres://casino_%s:%s@postgres:5432/casino_dev?sslmode=disable' "$1" "$password"
}

export CASINO_SLOTS_DATABASE=casino_slots_dev
export CASINO_REDIS_URL=redis://redis:6379/0
case "$1" in
  migrate)
    CASINO_MIGRATE_DSN="$(database_url owner)"
    CASINO_ADMIN_PASSWORD="$(cat /local/owner/admin-password)"
    export CASINO_MIGRATE_DSN CASINO_ADMIN_PASSWORD
    export CASINO_READ_ROLE=casino_reader CASINO_WRITE_ROLE=casino_writer
    ;;
  api|worker|scheduler)
    CASINO_WRITE_DSN="$(database_url writer)"
    export CASINO_WRITE_DSN
    if [ "$1" != scheduler ]; then
      CASINO_PROVIDER_MASTER_KEY="$(cat /local/writer/provider-key)"
      export CASINO_PROVIDER_MASTER_KEY
    fi
    ;;
esac
case "$1" in
  api|websocket)
    CASINO_READ_DSN="$(database_url reader)"
    CASINO_WS_SECRET="$(cat /local/reader/ws-secret)"
    export CASINO_READ_DSN CASINO_WS_SECRET
    ;;
esac
exec /usr/local/bin/casino "$@"
