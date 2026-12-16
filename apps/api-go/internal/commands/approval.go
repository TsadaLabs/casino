package commands

import (
	"context"
	"errors"
	"math/big"
	"time"

	"github.com/jackc/pgx/v5"
)

// Compare ratios before rounding. Only the decision uses FX. The actual
// debit, withdrawal request and any refund stay in wallet minor units.
func approvalValue(amount int64, from, to int, raw string, inverse bool) (*big.Rat, bool) {
	if from < 0 || to < 0 || from > 18 || to > 18 || amount <= 0 {
		return nil, false
	}
	rate, ok := decimalValue(raw)
	if !ok || rate.Sign() <= 0 {
		return nil, false
	}
	if inverse {
		rate.Inv(rate)
	}
	scale := func(p int) *big.Int { return new(big.Int).Exp(big.NewInt(10), big.NewInt(int64(p)), nil) }
	return rate.Mul(rate, new(big.Rat).SetInt64(amount)).Mul(rate, new(big.Rat).SetFrac(scale(to), scale(from))), true
}

func withdrawalApproval(ctx context.Context, tx pgx.Tx, currency, amount int64, precision int) (bool, fields, error) {
	var enabled bool
	var threshold int64
	err := tx.QueryRow(ctx, `SELECT (cfg->>'manual_approval_enabled')::boolean,greatest(0,(cfg->>'manual_approval_threshold_minor')::bigint)
 FROM (SELECT jsonb_object_agg(name,payload) cfg FROM settings WHERE "group"='withdrawal' AND name IN ('manual_approval_enabled','manual_approval_threshold_minor') HAVING count(*)=2) s`).Scan(&enabled, &threshold)
	if err != nil {
		return false, nil, err
	}
	data := fields{"enabled": enabled, "threshold_minor": threshold, "wallet_currency_id": currency, "wallet_precision": precision}
	if !enabled {
		data["reason"] = "disabled"
		return false, data, nil
	}
	var target int64
	var p int
	err = tx.QueryRow(ctx, `SELECT id,precision FROM currencies WHERE is_default AND is_enabled FOR SHARE`).Scan(&target, &p)
	if errors.Is(err, pgx.ErrNoRows) {
		data["reason"] = "missing_default"
		return true, data, nil
	}
	if err != nil {
		return false, nil, err
	}
	data["default_currency_id"] = target
	data["default_precision"] = p
	raw := "1"
	inverse := false
	if currency != target {
		var at time.Time
		var id int64
		err = tx.QueryRow(ctx, `SELECT id,rate::text,fetched_at,base_currency_id<>$1 FROM exchange_rates
 WHERE ((base_currency_id=$1 AND quote_currency_id=$2) OR (base_currency_id=$2 AND quote_currency_id=$1))
 AND fetched_at<=transaction_timestamp() ORDER BY (base_currency_id=$1) DESC,fetched_at DESC,id DESC LIMIT 1`, currency, target).Scan(&id, &raw, &at, &inverse)
		if errors.Is(err, pgx.ErrNoRows) {
			data["reason"] = "missing_rate"
			return true, data, nil
		}
		if err != nil {
			return false, nil, err
		}
		data["quote_id"] = id
		data["fetched_at"] = at.UTC()
	}
	data["quoted_rate"] = raw
	data["inverse"] = inverse
	value, ok := approvalValue(amount, precision, p, raw, inverse)
	if !ok {
		data["reason"] = "invalid_rate"
		return true, data, nil
	}
	data["equivalent_minor"] = value.RatString()
	manual := value.Cmp(new(big.Rat).SetInt64(threshold)) >= 0
	if manual {
		data["reason"] = "threshold_reached"
	} else {
		data["reason"] = "below_threshold"
	}
	return manual, data, nil
}
