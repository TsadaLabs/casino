#!/usr/bin/env bash
# Build the three distributable images and boot the exact operator service graph.
set +x
set -euo pipefail
cd "$(dirname "$0")/.."
version=${1:-v0.3.0-rc.1}
[[ "$version" =~ ^v[0-9]+\.[0-9]+\.[0-9]+(-rc\.[1-9][0-9]{0,5})?$ ]] || exit 2
# Do not inherit application configuration or provider credentials.
for name in ${!CASINO_@} ${!TERMII_@} RULES_ENGINE_ENABLED MAIL_FROM_ADDRESS MAIL_FROM_NAME; do
  unset "$name"
done
export CASINO_VERSION="$version"
export CASINO_IMAGE="tsada-go-api:$version"
export CASINO_ADMIN_IMAGE="tsada-go-admin:$version"
export CASINO_FRONTEND_IMAGE="tsada-go-frontend:$version"
export CASINO_SLOTS_DATABASE=casino_slots_test CASINO_READ_ROLE=casino_reader CASINO_WRITE_ROLE=casino_writer
export CASINO_MIGRATE_DSN='postgres://postgres@release-postgres:5432/casino_main_test?sslmode=disable'
export CASINO_READ_DSN='postgres://casino_reader@release-postgres:5432/casino_main_test?sslmode=disable'
export CASINO_WRITE_DSN='postgres://casino_writer@release-postgres:5432/casino_main_test?sslmode=disable'
export CASINO_REDIS_URL=redis://release-redis:6379/0
export CASINO_PUBLIC_API_URL=https://api.example.test CASINO_PLAYER_URL=https://player.example.test
export CASINO_ORIGINS=http://casino-player:3000,http://casino-admin:3001
export CASINO_TRUSTED_PROXIES=172.16.0.0/12,192.168.0.0/16,10.0.0.0/8
export CASINO_WS_KEY=test-app CASINO_WS_HOST=ws.example.test CASINO_ADMIN_EMAIL=admin@example.test
CASINO_ADMIN_PASSWORD="$(openssl rand -hex 18)"
CASINO_WS_SECRET="$(openssl rand -hex 32)"
TEST_PLAYER_TOKEN="$(openssl rand -base64 32 | tr '+/' '_-' | tr -d '=')"
CASINO_PROVIDER_MASTER_KEY="$(openssl rand -hex 32)"
export CASINO_ADMIN_PASSWORD CASINO_WS_SECRET TEST_PLAYER_TOKEN CASINO_PROVIDER_MASTER_KEY
compose() {
  docker compose --env-file /dev/null -f docker-compose.yml -f docker-compose.override.yml --profile test \
    -f apps/api-go/cmd/operator/go-candidate.yaml -f docker/go-test/release.yml -p "casino-release-$$" "$@"
}
trap 'compose down --timeout 3 >/dev/null 2>&1 || true' EXIT
compose build casino-api casino-player casino-admin release-browser
compose up -d --wait --no-deps release-postgres release-redis
compose up -d --wait --wait-timeout 90 --no-build --pull never casino-player casino-admin
# Use the same readiness probe as the host operator. The player has no Node runtime.
compose exec -T casino-player wget -q -T 5 -O /dev/null http://127.0.0.1:3000/
compose exec -T casino-admin wget -q -T 5 -O /dev/null http://127.0.0.1:3001/
compose exec -T casino-player sh -ec 'if command -v node >/dev/null; then exit 1; fi'
compose exec -T casino-player wget -q -O - --header 'Host: tsadabet.com' http://127.0.0.1:3000/ | grep -q 'Open-source casino platform demo'
sql() { compose exec -T release-postgres psql -XAtq -v ON_ERROR_STOP=1 -U postgres -d casino_main_test -c "$1"; }
test "$(sql 'SELECT mode FROM casino_availability')" = open
sql "UPDATE countries SET is_restricted=true WHERE code='CY';
  WITH p AS (INSERT INTO publishers(name,slug) VALUES('Synthetic','studio') RETURNING id),
  c AS (INSERT INTO categories(name,slug) VALUES('Synthetic catalog','synthetic') RETURNING id),
  g AS (INSERT INTO games(name,slug,publisher_id,is_active,created_at,updated_at)
  SELECT 'Catalog routing fixture','routing-fixture',id,true,now(),now() FROM p RETURNING id)
  INSERT INTO category_game SELECT c.id,g.id FROM c CROSS JOIN g"
# Give the isolated player browser one session without sending a real OTP.
test_hash="$(printf '%s' "$TEST_PLAYER_TOKEN" | openssl dgst -sha256 -binary | openssl base64 -A)"
sql "WITH p AS (INSERT INTO users(email,role,email_verified_at,created_at,updated_at)
  VALUES ('browser@example.test','player',now(),now(),now()) RETURNING id)
  , test_wallet AS (INSERT INTO wallets(user_id,currency_id,type,created_at,updated_at)
    SELECT p.id,c.id,'funds',now(),now() FROM p CROSS JOIN currencies c WHERE c.code IN ('USDT','USDC'))
  INSERT INTO access_tokens(user_id,device_name,token_hash,expires_at)
  SELECT id,'Test browser',decode('$test_hash','base64'),now()+interval '1 hour' FROM p"
compose run --rm -T --no-deps release-browser node browser.mjs
test "$(sql 'SELECT count(*) FROM access_tokens')" = 0
test "$(sql "SELECT payload #>> '{}' FROM settings WHERE name='horizontal_logo_url' AND \"group\"='general'")" = /Release.png
for service in casino-api casino-websocket casino-scheduler casino-worker casino-admin casino-player; do
  compose ps --services --status running "$service" | grep -Fxq "$service"
done
echo "PASS $version clean installation with both release clients and Go services"
