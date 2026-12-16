package commands

import (
	"context"
	"encoding/json"
	"errors"
	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/catalogsql"
	"open-casino/api-go/internal/ledger"
	"strconv"
)

func bonusFailure(kind, msg string) error {
	return &catalogError{422, fields{"error_code": "user_bonus." + kind + "_failed", "message": msg}}
}
func bonusResponse(ctx context.Context, tx pgx.Tx, id int64, status int, message string) (emailResult, error) {
	row, err := commandRow(ctx, tx, catalogsql.PlayerBonuses+" WHERE u.id=$1", id)
	return emailResult{status, fields{"message": message, "data": row}}, err
}
func issueBonus(ctx context.Context, tx pgx.Tx, admin, user int64, in fields) (emailResult, error) {
	var zero emailResult
	if err := tx.QueryRow(ctx, "SELECT id FROM users WHERE id=$1 AND role='player' FOR UPDATE", user).Scan(&user); err != nil {
		return zero, err
	}
	bonus := commandNumber(in["bonus_id"])
	if in["bonus_id"] == nil {
		return zero, validationError("bonus_id", "The bonus id field is required.")
	}
	source, err := textField(in, "source_type", 32, false)
	if err != nil {
		return zero, err
	}
	if source == "" {
		source = "manual"
	}
	if in["source_id"] != nil {
		admin = commandNumber(in["source_id"])
		if admin <= 0 {
			return zero, validationError("source_id", "The source id field must be an integer.")
		}
	}
	deposit := commandNumber(in["deposit_amount_minor"])
	if in["deposit_amount_minor"] != nil && deposit < 1 {
		return zero, validationError("deposit_amount_minor", "The deposit amount minor field must be at least 1.")
	}
	meta, ok := in["meta"].(map[string]any)
	if !ok && in["meta"] != nil {
		return zero, validationError("meta", "The meta field must be an array.")
	}
	var encoded any
	if meta != nil {
		b, err := json.Marshal(meta)
		if err != nil {
			return zero, err
		}
		encoded = string(b)
	}
	var cur, amount int64
	var active, offer bool
	err = tx.QueryRow(ctx, `SELECT coalesce(currency_id,0),status='active',is_claimable,
 coalesce(amount_minor,least(floor($2::numeric*coalesce(percentage,0)/100),max_bonus_amount_minor)::bigint,0)
 FROM bonuses WHERE id=$1 AND deleted_at IS NULL FOR SHARE`, bonus, deposit).Scan(&cur, &active, &offer, &amount)
	if errors.Is(err, pgx.ErrNoRows) {
		return zero, validationError("bonus_id", "The selected bonus id is invalid.")
	}
	if err != nil {
		return zero, err
	}
	if !active {
		return zero, bonusFailure("issue", "Bonus must be active before issue.")
	}
	if cur < 1 {
		return zero, bonusFailure("issue", "Bonus currency is required.")
	}
	if amount < 1 {
		return zero, bonusFailure("issue", "Calculated bonus amount must be positive.")
	}
	status := "active"
	if offer {
		status = "offered"
	} else {
		var busy bool
		if err = tx.QueryRow(ctx, "SELECT EXISTS(SELECT 1 FROM user_bonuses WHERE user_id=$1 AND currency_id=$2 AND status='active')", user, cur).Scan(&busy); err != nil {
			return zero, err
		}
		if busy {
			status = "pending"
		}
	}
	var id int64
	err = tx.QueryRow(ctx, `INSERT INTO user_bonuses(user_id,bonus_id,currency_id,status,is_claimable,source_type,source_id,bonus_amount_minor,bonus_balance_minor,locked_winnings_minor,
 wagering_multiplier,wagering_required_minor,wagering_completed_minor,activated_at,expires_at,snapshot_json,meta,created_at,updated_at)
 SELECT $1,id,currency_id,$3::text,is_claimable,$4,$5,$6::bigint,CASE WHEN $3='active' THEN $6 ELSE 0 END,0,
 wagering_multiplier,greatest(0,round($6::numeric*wagering_multiplier))::bigint,0,
 CASE WHEN $3='active' THEN now() END,CASE WHEN $3='active' THEN now()+validity_hours*interval '1 hour' END,
 json_build_object('id',id,'code',code,'name',name,'type',type,'percentage',percentage::numeric(30,2)::text,'amount_minor',amount_minor,
 'max_bonus_amount_minor',max_bonus_amount_minor,'min_deposit_amount_minor',min_deposit_amount_minor,'wagering_multiplier',wagering_multiplier::numeric(30,2)::text,
 'validity_hours',validity_hours,'wallet_mode',wallet_mode,'bonus_mode',bonus_mode,'win_mode',win_mode,'completion_mode',completion_mode,
 'is_claimable',is_claimable,'bonus_config_json',bonus_config_json),$7::json,now(),now() FROM bonuses WHERE id=$2 RETURNING id`, user, bonus, status, source, admin, amount, encoded).Scan(&id)
	if err != nil {
		return zero, err
	}
	if status == "active" {
		if err = bonusPosting(ctx, tx, user, cur, id, amount, "bonus_issue", meta); err != nil {
			return zero, err
		}
	}
	return bonusResponse(ctx, tx, id, 201, "Bonus issued.")
}

func bonusPosting(ctx context.Context, tx pgx.Tx, user, cur, id, amount int64, prefix string, meta fields) error {
	if amount == 0 {
		return nil
	}
	typ := "bonus_available"
	alias := "bonus"
	kind := "bonus_issue"
	if prefix != "bonus_issue" {
		kind = "bonus_forfeit"
	}
	if prefix == "bonus_close_locked" {
		typ = "bonus_locked"
		alias = typ
	}
	var wallet int64
	err := tx.QueryRow(ctx, `SELECT id,type FROM wallets WHERE user_id=$1 AND currency_id=$2 AND type IN ($3,$4) ORDER BY type=$3 DESC LIMIT 1`, user, cur, typ, alias).Scan(&wallet, &typ)
	if errors.Is(err, pgx.ErrNoRows) && kind == "bonus_issue" {
		err = tx.QueryRow(ctx, `INSERT INTO wallets(user_id,currency_id,type,created_at,updated_at) VALUES($1,$2,$3,now(),now()) RETURNING id`, user, cur, typ).Scan(&wallet)
	}
	if err != nil {
		return err
	}
	if meta == nil {
		meta = fields{}
	}
	meta["user_bonus_id"] = id
	if kind == "bonus_forfeit" {
		meta["reason"] = "player_cancelled"
	}
	_, err = ledger.Post(ctx, tx, ledger.Posting{UserID: user, WalletID: wallet, CurrencyID: cur, WalletType: typ, Amount: amount, Kind: kind, Scope: "bonus", Key: prefix + ":" + strconv.FormatInt(id, 10), UserBonusID: &id, Meta: meta}, recordLedger)
	return err
}

func cancelBonus(ctx context.Context, tx pgx.Tx, user, id int64, in fields) (emailResult, error) {
	var zero emailResult
	if err := tx.QueryRow(ctx, "SELECT id FROM users WHERE id=$1 FOR UPDATE", user).Scan(&user); err != nil {
		return zero, err
	}
	var status string
	var cur, balance, locked int64
	err := tx.QueryRow(ctx, `SELECT status,currency_id,bonus_balance_minor,locked_winnings_minor FROM user_bonuses WHERE id=$1 AND user_id=$2 FOR UPDATE`, id, user).Scan(&status, &cur, &balance, &locked)
	if err != nil {
		return zero, err
	}
	if status != "active" && status != "pending" && status != "offered" {
		return zero, bonusFailure("cancel", "Bonus can be cancelled only from offered, pending, or active status.")
	}
	if status == "active" {
		for _, part := range []struct {
			prefix string
			amount int64
		}{{"bonus_close_balance", balance}, {"bonus_close_locked", locked}} {
			if err = bonusPosting(ctx, tx, user, cur, id, part.amount, part.prefix, fields{"source": "player_bonus_controller"}); err != nil {
				return zero, err
			}
		}
	}
	if _, err = tx.Exec(ctx, `UPDATE user_bonuses SET status='cancelled',cancel_reason='player_cancelled',cancelled_at=now(),updated_at=now(),bonus_balance_minor=0,locked_winnings_minor=0 WHERE id=$1`, id); err != nil {
		return zero, err
	}
	if status == "active" {
		var next, amount int64
		err = tx.QueryRow(ctx, `UPDATE user_bonuses SET status='active',activated_at=now(),updated_at=now(),bonus_balance_minor=bonus_amount_minor,
 expires_at=now()+(snapshot_json->>'validity_hours')::int*interval '1 hour' WHERE id=(
 SELECT id FROM user_bonuses WHERE user_id=$1 AND currency_id=$2 AND status='pending' ORDER BY id LIMIT 1 FOR UPDATE) RETURNING id,bonus_amount_minor`, user, cur).Scan(&next, &amount)
		if err == nil {
			err = bonusPosting(ctx, tx, user, cur, next, amount, "bonus_issue", fields{"source": "player_bonus_controller"})
		}
		if err != nil && !errors.Is(err, pgx.ErrNoRows) {
			return zero, err
		}
	}
	return bonusResponse(ctx, tx, id, 200, "Bonus cancelled.")
}
