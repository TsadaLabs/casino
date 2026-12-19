#!/bin/sh
# The official PostgreSQL entrypoint sources this once on a fresh volume.
(
  set -eu
  umask 077
  for file in owner/password reader/password writer/password reader/ws-secret owner/admin-password; do
    value="$(od -An -N24 -tx1 /dev/urandom | tr -d ' \n')"
    test "${#value}" -eq 48
    printf '%s' "$value" > "/local/$file"
    # The unprivileged Go containers mount only their own credential volumes.
    chmod 0444 "/local/$file"
  done

  psql -X -v ON_ERROR_STOP=1 --username postgres --dbname postgres <<SQL
SET log_statement = 'none';
SET log_min_error_statement = 'panic';
CREATE ROLE casino_owner LOGIN PASSWORD '$(cat /local/owner/password)';
CREATE ROLE casino_reader LOGIN PASSWORD '$(cat /local/reader/password)';
CREATE ROLE casino_writer LOGIN PASSWORD '$(cat /local/writer/password)';
CREATE DATABASE casino_dev OWNER casino_owner;
CREATE DATABASE casino_slots_dev OWNER casino_owner;
SQL
)
