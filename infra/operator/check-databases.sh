#!/bin/sh
set -eu
for db in "$PLATFORM_DB" "$PROVIDER_DB"; do
    export PGDATABASE="$db"
    access=$(psql -X -At -v ON_ERROR_STOP=1 -c "SELECT has_schema_privilege(current_user, 'public', 'CREATE') AND has_schema_privilege(current_user, 'public', 'USAGE')")
    if [ "$access" != t ]; then
        echo "The application role needs CREATE and USAGE on the public schema of $db." >&2
        exit 1
    fi
done
