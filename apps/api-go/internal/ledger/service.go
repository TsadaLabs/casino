// Package ledger posts integer amounts to a locked wallet.
// It makes no provider requests. Callers must supply a transaction-bound
// recorder so a posting cannot commit without its audit and delivery intents.
package ledger

import (
	"context"
	"encoding/json"
	"errors"
	"math"
	"strings"

	"github.com/jackc/pgx/v5"
)

var (
	ErrMissing      = errors.New("WALLET_NOT_FOUND")
	ErrInsufficient = errors.New("INSUFFICIENT_FUNDS")
	ErrInvalid      = errors.New("INVALID_POSTING")
	ErrOverflow     = errors.New("AMOUNT_OVERFLOW")
)

type Posting struct {
	UserID, WalletID, CurrencyID, Amount int64
	WalletType, Kind, Scope, Key         string
	ReferenceType                        *string
	ReferenceID                          *int64
	UserBonusID                          *int64
	Meta                                 map[string]any
}

type Result struct {
	TransactionID int64 `json:"transaction_id"`
	EntryID       int64 `json:"entry_id"`
	Balance       int64 `json:"balance_after_minor"`
	Replay        bool  `json:"idempotent_replay"`
}

type Recorder func(context.Context, pgx.Tx, Posting, Result, string) error

func balanceAfter(before, amount int64, direction string) (int64, error) {
	if before < 0 || amount <= 0 {
		return 0, ErrInvalid
	}
	switch direction {
	case "credit":
		if before > math.MaxInt64-amount {
			return 0, ErrOverflow
		}
		return before + amount, nil
	case "debit":
		if before < amount {
			return 0, ErrInsufficient
		}
		return before - amount, nil
	default:
		return 0, ErrInvalid
	}
}

func (p Posting) direction() (string, error) {
	if p.UserID <= 0 || p.CurrencyID <= 0 || p.WalletID <= 0 || p.Amount <= 0 || strings.TrimSpace(p.Key) == "" || len(p.Key) > 191 {
		return "", ErrInvalid
	}
	if (p.ReferenceID == nil) != (p.ReferenceType == nil) {
		return "", ErrInvalid
	}
	switch {
	case p.WalletType == "funds" && (p.Scope == "cash" || p.Scope == "adjustment" || (p.Scope == "game" && (strings.HasPrefix(p.Key, "slotegrator:") || strings.HasPrefix(p.Key, "igsp:")))):
		if p.Kind == "deposit" {
			return "credit", nil
		}
		if p.Kind == "withdrawal" {
			return "debit", nil
		}
	case (p.WalletType == "bonus" || p.WalletType == "bonus_available" || p.WalletType == "bonus_locked") && p.Scope == "bonus":
		if p.Kind == "bonus_forfeit" {
			return "debit", nil
		}
		if p.WalletType == "bonus_locked" {
			return "", ErrInvalid
		}
		if p.Kind == "bonus_issue" {
			return "credit", nil
		}
		if p.Kind == "withdrawal" {
			return "debit", nil
		}
	}
	return "", ErrInvalid
}

// Post requires a pgx transaction. The caller must roll back on every error.
// The locked wallet, idempotency lookup, append, balance and audit share it.
func Post(ctx context.Context, tx pgx.Tx, p Posting, record Recorder) (Result, error) {
	var zero, result Result
	direction, err := p.direction()
	if err != nil || record == nil {
		return zero, ErrInvalid
	}
	var before int64
	err = tx.QueryRow(ctx, `SELECT balance_minor FROM wallets
 WHERE id=$1 AND user_id=$2 AND currency_id=$3 AND type=$4 FOR UPDATE`, p.WalletID, p.UserID, p.CurrencyID, p.WalletType).Scan(&before)
	if errors.Is(err, pgx.ErrNoRows) {
		return zero, ErrMissing
	}
	if err != nil {
		return zero, err
	}
	// A transaction missing its ledger entry is inconsistent. A LEFT JOIN
	// makes this a scan error instead of silently attempting another posting.
	err = tx.QueryRow(ctx, `SELECT t.id,l.id,l.balance_after_minor FROM transactions t
 LEFT JOIN ledger_entries l ON l.transaction_id=t.id AND l.wallet_id=t.wallet_id AND l.currency_id=t.currency_id
 WHERE t.wallet_id=$1 AND t.type=$2 AND t.transaction_scope=$3 AND t.idempotency_key=$4`,
		p.WalletID, p.Kind, p.Scope, p.Key).Scan(&result.TransactionID, &result.EntryID, &result.Balance)
	if err == nil {
		result.Replay = true
		return result, nil
	}
	if !errors.Is(err, pgx.ErrNoRows) {
		return zero, err
	}
	result.Balance, err = balanceAfter(before, p.Amount, direction)
	if err != nil {
		return zero, err
	}
	meta, err := json.Marshal(p.Meta)
	if err != nil {
		return zero, err
	}
	entryMeta := map[string]any{}
	for _, key := range []string{"provider", "ip", "user_agent", "external_tx_id"} {
		if v, ok := p.Meta[key]; ok {
			entryMeta[key] = v
		}
	}
	encoded, err := json.Marshal(entryMeta)
	if err != nil {
		return zero, err
	}
	if len(entryMeta) == 0 {
		encoded = []byte("[]")
	}
	err = tx.QueryRow(ctx, `INSERT INTO transactions(user_id,wallet_id,currency_id,transaction_scope,type,status,amount,idempotency_key,meta,created_at,updated_at)
 VALUES($1,$2,$3,$4,$5,'confirmed',$6,$7,$8::json,now(),now()) RETURNING id`,
		p.UserID, p.WalletID, p.CurrencyID, p.Scope, p.Kind, p.Amount, p.Key, string(meta)).Scan(&result.TransactionID)
	if err != nil {
		return zero, err
	}
	err = tx.QueryRow(ctx, `INSERT INTO ledger_entries(wallet_id,transaction_id,user_bonus_id,direction,entry_type,reference_type,reference_id,
 amount_minor,balance_before_minor,balance_after_minor,currency_id,meta,created_at,updated_at)
 VALUES($1,$2,$3,$4,$5,$6,$7,$8,$9,$10,$11,$12::json,now(),now()) RETURNING id`,
		p.WalletID, result.TransactionID, p.UserBonusID, direction, p.Kind, p.ReferenceType, p.ReferenceID, p.Amount, before, result.Balance, p.CurrencyID, string(encoded)).Scan(&result.EntryID)
	if err != nil {
		return zero, err
	}
	updated, err := tx.Exec(ctx, `UPDATE wallets SET balance_minor=$1,updated_at=now() WHERE id=$2 AND balance_minor=$3`, result.Balance, p.WalletID, before)
	if err != nil {
		return zero, err
	}
	if updated.RowsAffected() != 1 {
		return zero, errors.New("locked balance changed")
	}
	if err = record(ctx, tx, p, result, direction); err != nil {
		return zero, err
	}
	return result, nil
}
