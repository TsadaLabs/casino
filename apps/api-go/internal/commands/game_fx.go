package commands

import (
	"context"
	"errors"
	"math/big"
	"strconv"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/igsp"
)

// Both provider adapters use exact arithmetic until the settlement boundary.
func scaledAmount(amount int64, from, to int, rate *big.Rat) (*big.Rat, error) {
	if from < 0 || to < 0 || from > 24 || to > 24 || amount < 0 || rate == nil || rate.Sign() <= 0 {
		return nil, slotConflict
	}
	scale := func(precision int) *big.Int {
		return new(big.Int).Exp(big.NewInt(10), big.NewInt(int64(precision)), nil)
	}
	n := new(big.Rat).Mul(rate, new(big.Rat).SetInt64(amount))
	return n.Mul(n, new(big.Rat).SetFrac(scale(to), scale(from))), nil
}

var errNoGameRate = errors.New("missing game exchange rate")

// Persist a single exact ratio, even when the available quote runs in reverse.
func gameRate(ctx context.Context, tx pgx.Tx, client *igsp.Client, wallet, game int64, walletCode, gameCode string) (string, string, error) {
	if wallet == game {
		return "1", "identity", nil
	}
	price, configured := client.TestRates[walletCode+"/"+gameCode]
	inverse, source := true, "test_rates"
	if !configured {
		source = "exchange_rates"
		err := tx.QueryRow(ctx, `SELECT rate::text,base_currency_id=$1 FROM exchange_rates
 WHERE ((base_currency_id=$1 AND quote_currency_id=$2) OR (base_currency_id=$2 AND quote_currency_id=$1))
 AND fetched_at BETWEEN (now() AT TIME ZONE 'UTC')::timestamp(0)-interval '1 hour' AND (now() AT TIME ZONE 'UTC')::timestamp(0)
 ORDER BY fetched_at DESC,id DESC LIMIT 1`, wallet, game).Scan(&price, &inverse)
		if errors.Is(err, pgx.ErrNoRows) {
			return "", "", errNoGameRate
		}
		if err != nil {
			return "", "", err
		}
	}
	r, ok := decimalValue(price)
	if !ok || r.Sign() <= 0 {
		return "", "", errNoGameRate
	}
	if inverse {
		r.Inv(r)
	}
	return r.RatString(), source, nil
}

type gameFX struct {
	precision int
	rate      *big.Rat
}

func (f gameFX) balance(n int64) (int64, error) {
	amount, err := scaledAmount(n, f.precision, 2, new(big.Rat).Inv(f.rate))
	if err != nil {
		return 0, err
	}
	// Do not advertise fractions that the game cannot spend.
	whole := new(big.Int).Quo(amount.Num(), amount.Denom())
	if !whole.IsInt64() || whole.Int64() > igsp.MaxMinor {
		return igsp.MaxMinor, nil
	}
	return whole.Int64(), nil
}

func (f gameFX) stake(n int64) (int64, error) {
	amount, err := scaledAmount(n, 2, f.precision, f.rate)
	if err != nil {
		return 0, err
	}
	if amount.Cmp(big.NewRat(1, 1)) < 0 {
		return 0, nil
	}
	return strconv.ParseInt(amount.FloatString(0), 10, 64)
}

// A payout may be smaller than a wallet minor unit. Carry the fractional
// credit until it can be posted, under the same wallet lock as the receipt.
func (f gameFX) win(ctx context.Context, tx pgx.Tx, wallet, n int64) (int64, string, error) {
	amount, err := scaledAmount(n, 2, f.precision, f.rate)
	if err != nil {
		return 0, "", err
	}
	if amount.IsInt() && amount.Num().IsInt64() {
		return amount.Num().Int64(), "", nil
	}
	var previous string
	err = tx.QueryRow(ctx, `SELECT coalesce((SELECT fraction FROM igsp_win_remainders WHERE wallet_id=$1),0)::text`, wallet).Scan(&previous)
	if err != nil {
		return 0, "", err
	}
	carry, ok := decimalValue(previous)
	if !ok {
		return 0, "", slotConflict
	}
	amount.Add(amount, carry)
	rounded, _ := new(big.Rat).SetString(amount.FloatString(18))
	units := new(big.Int).Quo(rounded.Num(), rounded.Denom())
	if !units.IsInt64() {
		return 0, "", slotConflict
	}
	fraction := rounded.Sub(rounded, new(big.Rat).SetInt(units)).FloatString(18)
	_, err = tx.Exec(ctx, `INSERT INTO igsp_win_remainders(wallet_id,fraction) VALUES($1,$2::text::numeric)
 ON CONFLICT(wallet_id) DO UPDATE SET fraction=excluded.fraction`, wallet, fraction)
	return units.Int64(), fraction, err
}
