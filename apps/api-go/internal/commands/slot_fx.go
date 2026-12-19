package commands

import (
	"context"
	"encoding/json"
	"errors"
	"math/big"
	"strconv"

	"github.com/jackc/pgx/v5"
)

// Prefer the latest direct quote, otherwise invert the reverse pair.
// Keep the provider amount and ledger amount in their respective minor units.
func (s apiService) slotRates(ctx context.Context, w *slotWallet, code string) error {
	w.PayloadPrecision = w.Precision
	w.Payload = code
	if w.Code == code {
		return nil
	}
	var rate, back *string
	err := s.main.QueryRow(ctx, `WITH pair AS (SELECT id,precision FROM currencies WHERE code=$1)
 SELECT precision,(SELECT rate::text FROM exchange_rates WHERE base_currency_id=pair.id AND quote_currency_id=$2 ORDER BY fetched_at DESC,id DESC LIMIT 1),
 (SELECT rate::text FROM exchange_rates WHERE quote_currency_id=pair.id AND base_currency_id=$2 ORDER BY fetched_at DESC,id DESC LIMIT 1) FROM pair`, code, w.Currency).Scan(&w.PayloadPrecision, &rate, &back)
	if err != nil {
		return err
	}
	if rate == nil && back == nil {
		return slotConflict
	}
	for _, v := range []*string{rate, back} {
		if v != nil {
			n, ok := decimalValue(*v)
			if !ok || n.Sign() <= 0 {
				return slotConflict
			}
		}
	}
	if rate == nil {
		n, _ := decimalValue(*back)
		w.Rate = n.Inv(n).FloatString(24)
	} else {
		w.Rate = *rate
	}
	if back == nil {
		n, _ := decimalValue(*rate)
		w.ReturnRate = n.Inv(n).FloatString(24)
	} else {
		w.ReturnRate = *back
	}
	return nil
}
func slotConvert(amount int64, from, to int, rate string) (int64, error) {
	if from < 0 || to < 0 || from > 24 || to > 24 || amount < 0 {
		return 0, slotConflict
	}
	n, ok := decimalValue(rate)
	if !ok || n.Sign() <= 0 {
		return 0, slotConflict
	}
	scale := func(precision int) *big.Int {
		return new(big.Int).Exp(big.NewInt(10), big.NewInt(int64(precision)), nil)
	}
	n.Mul(n, new(big.Rat).SetInt64(amount))
	n.Mul(n, new(big.Rat).SetFrac(scale(to), scale(from)))
	return strconv.ParseInt(n.FloatString(0), 10, 64)
}
func (w slotWallet) presented() (json.Number, error) {
	if w.ReturnRate == "" {
		return w.display(), nil
	}
	n, err := slotConvert(w.Balance, w.Precision, w.PayloadPrecision, w.ReturnRate)
	if err != nil {
		return "", err
	}
	return slotWallet{Balance: n, Precision: w.PayloadPrecision}.display(), nil
}
func (w slotWallet) rateFor(ctx context.Context, tx pgx.Tx, v map[string]string, r *slotResult) error {
	if w.Rate == "" {
		return nil
	}
	rate := w.Rate
	pinned := false
	if v["action"] == "win" && v["round_id"] != "" {
		var saved string
		err := tx.QueryRow(ctx, `SELECT result->'FX'->>'fx_rate' FROM game_receipts
 WHERE wallet_id=$1 AND request->>'action'='bet' AND request->>'round_id'=$2 AND request->>'game_uuid'=$3 AND result->'FX'->>'fx_from_currency'=$4 ORDER BY seq DESC LIMIT 1`, w.ID, v["round_id"], v["game_uuid"], w.Payload).Scan(&saved)
		if err == nil {
			rate = saved
			pinned = true
		} else if !errors.Is(err, pgx.ErrNoRows) {
			return err
		}
	}
	r.FX = fields{"fx_from_currency": w.Payload, "fx_to_currency": w.Code, "fx_rate": rate, "fx_source": "exchange_rates", "fx_pinned": pinned}
	return nil
}
