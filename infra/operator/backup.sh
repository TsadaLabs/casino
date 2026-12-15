#!/usr/bin/env bash
set -euo pipefail
umask 077
cd "$(dirname "$0")"
root=$(cd .. && pwd)
mkdir -p "$root/backups"
exec 9>"$root/backups/.lock"
flock -n 9 || { echo "Another backup is running" >&2; exit 1; }
if [[ -f "$root/control/closed" && "${1:-}" != "--upgrade" ]]; then
  echo "Skipping scheduled backup during deployment maintenance." >&2
  exit 0
fi

tmp=$(mktemp -d "$root/backups/.partial.XXXXXXXX")
remote_tmp=
cleanup() {
  rm -rf -- "$tmp"
  if [[ -n "$remote_tmp" ]]; then rm -rf -- "$remote_tmp"; fi
}
trap cleanup EXIT

client=(docker compose -p tsada-host --env-file "$root/operator.env" -f compose.yaml run --rm -T --no-deps db-client)
for db in PLATFORM_DB PROVIDER_DB; do
  "${client[@]}" sh -ec 'export PGDATABASE="$(printenv "$1")"; exec pg_dump -Fc' sh "$db" > "$tmp/$db.dump"
  "${client[@]}" pg_restore --list < "$tmp/$db.dump" > /dev/null
done
stamp=$(date -u +%Y%m%dT%H%M%SZ)
mv -T "$tmp" "$root/backups/$stamp"
find "$root/backups" -mindepth 1 -maxdepth 1 -type d -name '????????T??????Z' -mtime +7 -exec rm -rf -- {} +

if [[ -f backup-mount ]]; then
  mount=$(cat backup-mount)
  mountpoint -q "$mount" || { echo "Backup filesystem is not mounted: $mount" >&2; exit 1; }
  destination="$mount/tsada-database-backups"
  mkdir -p "$destination"
  remote_tmp=$(mktemp -d "$destination/.partial.XXXXXXXX")
  cp "$root/backups/$stamp/"*.dump "$remote_tmp/"
  mv -T "$remote_tmp" "$destination/$stamp"
fi
printf '%s\n' "$stamp"
