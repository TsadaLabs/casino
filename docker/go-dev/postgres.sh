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
# Keep the development encryption key across database container rebuilds.
if [ ! -s /local/writer/provider-key ]; then
  (umask 077; od -An -N32 -tx1 /dev/urandom | tr -d ' \n' > /local/writer/provider-key)
  chmod 0444 /local/writer/provider-key
fi
exec docker-entrypoint.sh "$@"
