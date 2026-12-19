#!/bin/sh
set -eu

# Only this container mounts the data directory. All maintenance goes through
# its Unix socket. The Go processes use separate non-superuser database roles.
if [ ! -s "$PGDATA/PG_VERSION" ]; then
  # Ensure the upstream entrypoint sources the script even on noexec bind mounts.
  cp /dev-init.sh /docker-entrypoint-initdb.d/init.sh
  chmod 0644 /docker-entrypoint-initdb.d/init.sh
  for dir in /local/owner /local/reader /local/writer; do
    chown postgres:postgres "$dir"
  done
  POSTGRES_PASSWORD="$(od -An -N32 -tx1 /dev/urandom | tr -d ' \n')"
  test "${#POSTGRES_PASSWORD}" -eq 64
  export POSTGRES_PASSWORD
fi
exec docker-entrypoint.sh "$@"
