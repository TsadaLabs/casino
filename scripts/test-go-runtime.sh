#!/usr/bin/env bash
set +x
set -euo pipefail
cd "$(dirname "$0")/.."
TEST_WS_SECRET="$(openssl rand -hex 32)"
TEST_ADMIN_PASSWORD="$(openssl rand -hex 18)"
TEST_SLOT_KEY="$(openssl rand -hex 32)"
export TEST_WS_SECRET TEST_ADMIN_PASSWORD TEST_SLOT_KEY
export COMPOSE_PROJECT_NAME="casino-go-check-$$"
dc=(docker compose -f docker-compose.yml -f docker-compose.override.yml --profile test -p "$COMPOSE_PROJECT_NAME" -f docker/go-test/compose.yml)
case "${1:-}" in
  ""|--contracts) ;;
  *) exit 2 ;;
esac
compose() { "${dc[@]}" "$@"; }
cleanup() {
  if [ "$?" != 0 ]; then
    compose logs --no-color go-worker go-api go-ws go-scheduler 2>/dev/null | grep -E 'casino process failed|job not completed|SQLSTATE|panic:|scheduled cleanup delayed|outbox publish delayed' | tail -15 || true
  fi
  compose down --timeout 3 >/dev/null 2>&1 || true
}
trap cleanup EXIT
compose build go-api
compose build go-check
compose run --rm -T --no-deps --entrypoint sh go-api -ec '
  test "$(id -u)" != 0
  test -x /usr/local/bin/casino
  for tool in php php-fpm composer artisan reverb; do
    if command -v "$tool" >/dev/null; then exit 1; fi
  done
'
echo 'PASS unprivileged Go runtime without PHP tools'
compose up -d --wait --no-deps go-postgres go-redis
sql() { compose exec -T go-postgres psql -XAtq -v ON_ERROR_STOP=1 -U postgres -d "$1" -c "$2"; }
if compose run --rm -T --no-deps -e 'CASINO_MIGRATE_DSN=postgres://postgres@go-postgres:5432/occupied_test?sslmode=disable' go-install; then
  echo 'Unexpectedly accepted a non-empty database' >&2
  exit 1
fi
test "$(sql occupied_test 'SELECT id FROM sentinel')" = 1
test "$(sql casino_slots_test "SELECT count(*) FROM pg_tables WHERE schemaname='public'")" = 0
echo 'PASS occupied schema refused'
compose run --rm -T --no-deps go-install
compose run --rm -T --no-deps go-install
test "$(sql casino_main_test "SELECT count(*), count(*) FILTER (WHERE is_active) FROM providers")" = '8|0'
test "$(sql casino_main_test "SELECT count(*), count(*) FILTER (WHERE is_active OR cpay_currency_id IS NOT NULL) FROM provider_currency_routes")" = '9|0'
test "$(sql casino_main_test "SELECT count(*) FROM provider_credentials")" = 0
# Build the original RC2 schema with its exact migration history and an old bearer session.
compose exec -T go-postgres createdb -U postgres upgrade_main_test
upgrade_sql() { compose exec -T go-postgres psql -Xq -v ON_ERROR_STOP=1 -U postgres -d upgrade_main_test; }
compose exec -T go-postgres pg_dump -U postgres -t public.casino_migrations casino_main_test | upgrade_sql
sql upgrade_main_test "DELETE FROM casino_migrations WHERE version>(SELECT version FROM casino_migrations WHERE filename='main_006.sql')"
for file in main_001.sql main_002.sql shared_001.sql main_003.sql main_004.sql main_005.sql main_006.sql; do
  upgrade_sql < "apps/api-go/internal/schema/$file"
done
sql upgrade_main_test "WITH u AS (INSERT INTO users(email,role,email_verified_at) VALUES('upgrade@example.test','admin',now()) RETURNING id)
 INSERT INTO personal_access_tokens(tokenable_type,tokenable_id,name,token)
 SELECT 'App\\Models\\User',id,'old',repeat('0',64) FROM u;
 INSERT INTO providers(name,slug,type,is_active,config)
 VALUES ('Custom','cpay','payment',true,'{\"custom\":true}'),('Other','dummy','catalog',false,NULL);
 INSERT INTO provider_currency_routes(provider_id,currency_id,provider_currency_code,network_code,direction,is_active,cpay_currency_id)
 SELECT p.id,c.id,'XBT','BTC','deposit',true,'local' FROM providers p,currencies c WHERE p.slug='cpay' AND c.code='BTC';"
for attempt in 1 2; do
  compose run --rm -T --no-deps -e 'CASINO_MIGRATE_DSN=postgres://postgres@go-postgres:5432/upgrade_main_test?sslmode=disable' go-install
  test "$(sql upgrade_main_test "SELECT bool_and(auto_create_wallets = is_enabled) FROM currencies")" = t
  test "$(sql upgrade_main_test "SELECT to_regclass('personal_access_tokens') IS NULL AND NOT EXISTS (SELECT FROM access_tokens) AND (SELECT is_called AND last_value=1 FROM access_tokens_id_seq) AND EXISTS(SELECT FROM users WHERE email='upgrade@example.test' AND role='admin')")" = t
  test "$(sql upgrade_main_test "SELECT count(*), count(*) FILTER (WHERE is_active) FROM providers")" = '8|1'
  test "$(sql upgrade_main_test "SELECT count(*) FROM providers WHERE slug='cpay' AND name='Custom' AND config->>'custom'='true' AND is_active")" = 1
  test "$(sql upgrade_main_test "SELECT count(*), count(*) FILTER (WHERE is_active) FROM provider_currency_routes")" = '8|1'
  test "$(sql upgrade_main_test "SELECT count(*) FROM provider_currency_routes WHERE direction='deposit' AND provider_currency_code='XBT' AND is_active AND cpay_currency_id='local'")" = 1
done
echo 'PASS legacy session invalidation, disabled provider defaults and repeat upgrade with custom routes'
for component in main slots; do
  compose exec -T go-postgres createdb -U postgres -T "casino_${component}_test" "contract_${component}_test"
done
compose run --rm -T --no-deps -e CASINO_TEST_CONTRACTS=yes go-check -test.v=false -test.run '^TestRoute(Contracts|Inventory)$'
if [ "${1:-}" = --contracts ]; then exit 0; fi
# Reproduce the state after only the slots transaction committed.
compose exec -T go-postgres createdb -U postgres -T casino_slots_test resume_slots_test
compose exec -T go-postgres createdb -U postgres resume_main_test
slots_history="SELECT string_agg(sha256 || applied_at::text, ',' ORDER BY version) FROM casino_migrations"
before="$(sql resume_slots_test "$slots_history")"
test -n "$before"
if compose run --rm -T --no-deps --entrypoint timeout \
  -e 'CASINO_WRITE_DSN=postgres://casino_writer@go-postgres:5432/resume_main_test?sslmode=disable' \
  -e 'CASINO_READ_DSN=postgres://casino_reader@go-postgres:5432/resume_main_test?sslmode=disable' \
  -e CASINO_SLOTS_DATABASE=resume_slots_test go-api 10 casino api; then
  echo 'Incomplete installation served requests' >&2
  exit 1
else
  test "$?" -eq 1
fi
compose run --rm -T --no-deps \
  -e 'CASINO_MIGRATE_DSN=postgres://postgres@go-postgres:5432/resume_main_test?sslmode=disable' \
  -e CASINO_SLOTS_DATABASE=resume_slots_test go-install
test "$(sql resume_slots_test "$slots_history")" = "$before"
test "$(sql resume_main_test "SELECT count(*) FROM users WHERE role='admin'")" = 1
test "$(sql resume_main_test "SELECT mode FROM casino_availability")" = open
echo 'PASS partial installation stayed closed and resumed without replaying slots migrations'
if compose run --rm -T --no-deps -e CASINO_READ_DSN= go-api; then
  echo 'Missing read credentials were accepted' >&2
  exit 1
fi
compose run --rm -T --no-deps --entrypoint /payments go-check -test.v -test.run '^TestIsolated(Payout|Feeds|Identity)$'
# The feed fixture leaves an enabled provider with a committed cursor.
catalog_runs="$(sql casino_main_test 'SELECT count(*) FROM catalog_sync_runs')"
compose up -d --wait --no-deps go-api go-ws go-worker go-scheduler
compose run --rm -T --no-deps go-check
test "$(sql casino_main_test 'SELECT count(*) FROM catalog_sync_runs')" = "$catalog_runs"
test "$(sql casino_main_test "SELECT count(*) FROM scheduler_runs WHERE task='catalog'")" = 0
echo 'PASS scheduler left catalog synchronization manual'
# A stopped worker cannot consume the test event before its stream disappears.
compose stop -t 3 go-worker
sql casino_main_test "BEGIN;
 INSERT INTO events(event_id,event_type,timestamp,event_details,source,created_at,updated_at)
 VALUES(gen_random_uuid(),'test.rolled_back',now(),'{}','test',now(),now());
 INSERT INTO event_deliveries SELECT id,'broadcast' FROM events WHERE event_type='test.rolled_back';
 ROLLBACK;"
test "$(sql casino_main_test "SELECT count(*) FROM job_outbox WHERE kind='broadcast' AND source_id NOT IN (SELECT id FROM events)")" = 0
sql casino_main_test "WITH e AS (
 INSERT INTO events(event_id,event_type,timestamp,event_details,source,created_at,updated_at)
 VALUES(gen_random_uuid(),'test.recover',now(),'{}','test',now(),now()) RETURNING id)
 INSERT INTO event_deliveries SELECT id,'broadcast' FROM e"
job="kind='broadcast' AND source_id=(SELECT id FROM events WHERE event_type='test.recover')"
wait_job() {
  local n
  for n in {1..20}; do
    if [ "$(sql casino_main_test "SELECT count(*) FROM job_outbox WHERE $job AND $1")" = 1 ]; then return 0; fi
    sleep 1
  done
  echo 'Missing expected job transition' >&2
  return 1
}
wait_job 'published_at IS NOT NULL AND completed_at IS NULL'
compose exec -T go-redis redis-cli DEL casino:v1:events >/dev/null
sql casino_main_test "UPDATE job_outbox SET published_at=now()-interval '61 seconds' WHERE $job"
compose start go-worker
wait_job 'attempts=1 AND completed_at IS NOT NULL'
compose exec -T go-redis redis-cli XADD casino:v1:events '*' job "$(sql casino_main_test "SELECT id FROM job_outbox WHERE $job")" >/dev/null
sql casino_main_test "UPDATE casino_availability SET mode='draining'"
compose restart -t 3 go-api
compose up -d --wait --no-deps go-api
compose exec -T go-api sh -ec 'wget -S -O /dev/null http://127.0.0.1:8080/api/public/languages 2>&1 | grep -q "503 Service Unavailable"'
test "$(sql casino_main_test "SELECT attempts FROM job_outbox WHERE $job")" = 1
sql casino_main_test "UPDATE casino_availability SET mode='open'"
compose exec -T go-api wget -q -O /dev/null http://127.0.0.1:8080/api/public/languages
echo 'PASS rollback, stream loss, duplicate delivery and maintenance across restart'
compose stop -t 3 go-api go-ws go-worker go-scheduler
for component in main slots; do
  db="casino_${component}_test"
  copy="restored_${component}_test"
  compose exec -T go-postgres createdb -U postgres "$copy"
  compose exec -T go-postgres pg_dump -U postgres "$db" | compose exec -T go-postgres psql -Xq -v ON_ERROR_STOP=1 -U postgres -d "$copy" >/dev/null
  for query in "SELECT string_agg(sha256,',' ORDER BY version) FROM casino_migrations" "SELECT count(*), count(completed_at),count(failed_at) FROM job_outbox"; do
    test "$(sql "$db" "$query")" = "$(sql "$copy" "$query")"
  done
done
test "$(sql restored_main_test "SELECT count(*) FROM users WHERE role='admin'")" = 1
test "$(sql restored_main_test "SELECT count(*) FROM events WHERE event_type='security.settings.updated'")" = 1
test "$(sql restored_main_test "SELECT sum(balance_minor) FROM wallets WHERE type='funds' AND user_id=(SELECT id FROM users WHERE email='new@example.test')")" = 132
test "$(sql restored_main_test "SELECT sum(balance_minor) FROM wallets WHERE type='funds'")" = 99000132
# Fresh restore targets have no prior sessions. Invalidate the copied credentials
# while closed, before allowing a client to connect.
test "$(sql restored_main_test "SELECT count(*)>0 FROM access_tokens")" = t
sql restored_main_test "BEGIN; UPDATE casino_availability SET mode='closed';
 DELETE FROM access_tokens; DELETE FROM account_challenges; DELETE FROM login_challenges;
 DELETE FROM oauth_state; DELETE FROM oauth_exchange; COMMIT;"
test "$(sql restored_main_test "SELECT count(*) FROM access_tokens")" = 0
test "$(sql restored_main_test "SELECT count(*) FROM rank_xp_entries WHERE awarded_wager_minor=1000000")" = 1
test "$(sql restored_main_test "SELECT count(*) FROM bets WHERE is_closed AND bet_minor=payout_minor")" = 1
test "$(sql restored_slots_test "SELECT count(*) FROM slotegrator_games WHERE game_id IS NOT NULL")" = 1
echo 'PASS both schemas and outbox restored'
compose up -d --wait --no-deps go-restore-redis
compose up -d --wait --no-deps go-restored
compose exec -T go-restored sh -ec 'wget -S -O /dev/null http://127.0.0.1:8080/api/public/languages 2>&1 | grep -q "503 Service Unavailable"'
sql restored_main_test "UPDATE casino_availability SET mode='open'"
compose run --rm -T --no-deps -e CASINO_CHECK_RESTORED=yes go-check -test.run '^TestRestoredLogin$'
test "$(sql restored_main_test 'SELECT count(*) FROM access_tokens')" = 1
echo 'PASS restored API with isolated Redis, maintenance and fresh admin login'
