package commands

import (
	"context"
	"errors"
	"net/http"
	"strconv"

	"github.com/jackc/pgx/v5"
)

// A game currency can have active sessions and history without a funds wallet.
func currencyInUse(ctx context.Context, tx pgx.Tx, currency int64) (bool, error) {
	var used bool
	err := tx.QueryRow(ctx, `SELECT EXISTS(SELECT FROM wallets WHERE currency_id=$1)
 OR EXISTS(SELECT FROM game_currency WHERE currency_id=$1)
 OR EXISTS(SELECT FROM game_sessions WHERE currency_id=$1)`, currency).Scan(&used)
	return used, err
}

// Only this admin action can opt a currency into automatic funds wallets.
func (s apiService) setWalletProvisioning(w http.ResponseWriter, r *http.Request) {
	actor, ok := s.adminActor(w, r)
	if !ok {
		return
	}
	in, ok := catalogInput(w, r)
	if !ok {
		return
	}
	enable, ok := in["enabled"].(bool)
	if !ok {
		invalid(w, "enabled", "Choose whether to create player wallets.")
		return
	}
	id, err := strconv.ParseInt(r.PathValue("currency"), 10, 64)
	if err != nil || id < 1 {
		send(w, 404, fields{"message": "Currency not found."})
		return
	}
	ctx := r.Context()
	tx, err := s.main.Begin(ctx)
	if err != nil {
		fail(w, err)
		return
	}
	defer tx.Rollback(ctx)
	if _, err = tx.Exec(ctx, "LOCK TABLE currencies IN SHARE ROW EXCLUSIVE MODE"); err != nil {
		fail(w, err)
		return
	}
	var active, isDefault, previous bool
	err = tx.QueryRow(ctx, "SELECT is_enabled,is_default,auto_create_wallets FROM currencies WHERE id=$1 FOR UPDATE", id).Scan(&active, &isDefault, &previous)
	if errors.Is(err, pgx.ErrNoRows) {
		send(w, 404, fields{"message": "Currency not found."})
		return
	}
	if err != nil {
		fail(w, err)
		return
	}
	if enable && !active {
		invalid(w, "enabled", "Enable the currency before creating wallets.")
		return
	}
	if !enable && isDefault {
		invalid(w, "enabled", "Set another default currency first.")
		return
	}
	if previous != enable {
		if _, err = tx.Exec(ctx, "UPDATE currencies SET auto_create_wallets=$2,updated_at=now() WHERE id=$1", id, enable); err != nil {
			fail(w, err)
			return
		}
		if enable {
			if err = provisionWallets(ctx, tx, id); err != nil {
				fail(w, err)
				return
			}
		}
		_, err = tx.Exec(ctx, `INSERT INTO events(event_id,event_type,user_id,timestamp,event_details,source,created_at,updated_at)
 VALUES(gen_random_uuid(),'currency.wallet_provisioning.updated',$1,now(),
 json_build_object('currency_id',$2::bigint,'enabled',$3::boolean),'admin_settings',now(),now())`, actor.ID, id, enable)
		if err != nil {
			fail(w, err)
			return
		}
	}
	if err = tx.Commit(ctx); err != nil {
		fail(w, err)
		return
	}
	send(w, 200, fields{"data": fields{"id": id, "auto_create_wallets": enable}})
}

// New funds wallets take the schema's zero default. No existing balance,
// bonus wallet, or explicit user selection may be rewritten.
func provisionWallets(ctx context.Context, tx pgx.Tx, currency int64) error {
	_, err := tx.Exec(ctx, `INSERT INTO wallets (user_id,currency_id,type,created_at,updated_at)
 SELECT id,$1,'funds',now(),now() FROM users WHERE role='player' ORDER BY id
 ON CONFLICT (user_id,currency_id,type) DO NOTHING`, currency)
	if err != nil {
		return err
	}
	_, err = tx.Exec(ctx, `UPDATE users u SET selected_wallet_id=w.id,updated_at=now() FROM wallets w
 WHERE u.id=w.user_id AND u.role='player' AND u.selected_wallet_id IS NULL
 AND w.type='funds' AND w.currency_id=$1
 AND NOT EXISTS(SELECT FROM wallets other WHERE other.user_id=u.id AND other.type='funds' AND other.id<>w.id)`, currency)
	return err
}

func (s apiService) selectWallet(w http.ResponseWriter, r *http.Request) {
	actor, ok := s.playerAccess(w, r)
	if !ok {
		return
	}
	raw := r.PathValue("wallet")
	id, err := strconv.ParseInt(raw, 10, 64)
	var result map[string]any
	if err == nil {
		// Restrict the update itself to an owned funds wallet. Select no private
		// wallet data unless that update succeeds.
		rows, err := s.main.Query(r.Context(), `WITH selected AS (
   UPDATE users u SET selected_wallet_id=w.id,updated_at=now() FROM wallets w
   WHERE u.id=$1 AND w.id=$2 AND u.id=w.user_id AND w.type='funds'
   RETURNING w.id,w.currency_id,w.type,w.balance_minor)
   SELECT w.id,w.currency_id,w.type,w.balance_minor,true AS is_selected,
   (SELECT row_to_json(cur) FROM (SELECT c.id,c.code,c.name,c.symbol,c.precision,c.is_default,c.is_enabled,c.sort_order) cur) AS currency
   FROM selected w JOIN currencies c ON c.id=w.currency_id`, actor.ID, id)
		if err != nil {
			fail(w, err)
			return
		}
		result, err = pgx.CollectExactlyOneRow(rows, pgx.RowToMap)
		if err == nil {
			send(w, 200, fields{"data": result})
			return
		}
		if !errors.Is(err, pgx.ErrNoRows) {
			fail(w, err)
			return
		}
		var owned bool
		err = s.main.QueryRow(r.Context(), "SELECT user_id=$1 FROM wallets WHERE id=$2", actor.ID, id).Scan(&owned)
		if err == nil {
			if !owned {
				send(w, 403, fields{"message": ""})
				return
			}
			invalid(w, "wallet", "Only funds wallets can be selected.")
			return
		}
		if !errors.Is(err, pgx.ErrNoRows) {
			fail(w, err)
			return
		}
	}
	send(w, 404, fields{"message": `No query results for model [App\Models\Wallet] ` + raw})
}

// Serialize with admin provisioning so a concurrent signup cannot miss both
// the backfill and the new policy. Registrations can still run concurrently.
func provisionPlayerWallets(ctx context.Context, tx pgx.Tx, user int64) error {
	if _, err := tx.Exec(ctx, "LOCK TABLE currencies IN SHARE MODE"); err != nil {
		return err
	}
	_, err := tx.Exec(ctx, `INSERT INTO wallets (user_id,currency_id,type,created_at,updated_at)
 SELECT $1,id,'funds',now(),now() FROM currencies WHERE is_enabled AND auto_create_wallets ORDER BY is_default DESC,sort_order,id
 ON CONFLICT (user_id,currency_id,type) DO NOTHING`, user)
	if err != nil {
		return err
	}
	_, err = tx.Exec(ctx, `UPDATE users SET selected_wallet_id=(
 SELECT id FROM wallets WHERE user_id=$1 AND type='funds' ORDER BY id LIMIT 1)
 WHERE id=$1 AND role='player' AND selected_wallet_id IS NULL`, user)
	return err
}
