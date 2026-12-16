#!/bin/sh
# Disposable networkless PostgreSQL container. stdin carries only the
# two SQL streams from the guarded fixtures.
set -eu
[ "$(id -un)" = postgres ]
cluster="$(mktemp -d)"
export PGHOST="$cluster" PGUSER=postgres PGDATABASE=postgres
initdb -D "$cluster/data" --auth-local=peer --auth-host=reject </dev/null >/dev/null
pg_ctl -D "$cluster/data" -o "-c listen_addresses='' -k $cluster" -l "$cluster/server.log" -w start </dev/null >/dev/null
trap 'pg_ctl -D "$cluster/data" -m fast -w stop >/dev/null' EXIT
createdb main_restore </dev/null
createdb slots_restore </dev/null
psql -X -q -v ON_ERROR_STOP=1 >/dev/null

# Check continuity across a big-integer credit and debit, including audit.
verified="$(psql -XAt -d main_restore -c "
 SELECT count(*) FROM wallets w
 JOIN transactions c ON c.wallet_id=w.id AND c.idempotency_key='restore-credit'
 JOIN ledger_entries a ON a.transaction_id=c.id AND a.wallet_id=w.id
 JOIN transactions d ON d.wallet_id=w.id AND d.idempotency_key='restore-debit'
 JOIN ledger_entries b ON b.transaction_id=d.id AND b.wallet_id=w.id
 WHERE a.balance_before_minor=0 AND a.balance_after_minor=9007199254740993
 AND b.balance_before_minor=a.balance_after_minor AND b.balance_after_minor=w.balance_minor
 AND w.balance_minor=9007199254740892 AND b.amount_minor=101
 AND (SELECT count(*) FROM events WHERE event_type='ledger.entry.created')=2")"
[ "$verified" = 1 ]
# A moved pointer can leave an orphaned closed bet and a second award.
# Check the entire fixture cardinality as well as the surviving pointer.
bet="$(psql -XAt -d main_restore -c "
 SELECT b.id,b.player_id,b.bet_minor,c.code FROM bets b
 JOIN currencies c ON c.id=b.currency_id
 JOIN rank_xp_entries x ON x.bet_id=b.id AND x.user_id=b.player_id AND x.currency_id=c.id
 JOIN user_rank_progress p ON p.user_id=x.user_id
 WHERE b.is_closed AND b.close_reason='provider_finished' AND b.bet_minor=101
 AND x.source_type='bet' AND x.source_id=b.id AND x.awarded_wager_minor=b.bet_minor
 AND x.xp_delta=1 AND p.lifetime_xp=x.xp_delta
 AND (SELECT count(*) FROM bets)=1 AND (SELECT count(*) FROM rank_xp_entries)=1")"
provider="$(psql -XAt -d slots_restore -c "
 SELECT bet_id,player_id,amount_minor,currency_code FROM slotegrator_transactions
 WHERE provider_transaction_id='restore-fixture' AND status='processed' AND action='bet'
 AND (SELECT count(*) FROM slotegrator_transactions)=1")"
[ -n "$bet" ] && [ "$bet" = "$provider" ] || exit 1
echo '[test-safe] Restored both databases and verified ledger, audit, closed bet, source link and XP.'
