package commands

import (
	"context"
	"encoding/json"
	"errors"
	"net/http"
	"strconv"

	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgconn"
	"open-casino/api-go/internal/ledger"
)

// This test-only adapter accepts no data for a posting. The input is a
// fixture prepared by PHPUnit in a table absent from application schemas.
func (s pilot) postFixture(w http.ResponseWriter, r *http.Request) {
	if _, ok := s.adminActor(w, r); !ok {
		return
	}
	id, err := strconv.ParseInt(r.PathValue("fixture"), 10, 64)
	if err != nil || id < 1 {
		w.WriteHeader(404)
		return
	}
	ctx := r.Context()
	var result ledger.Result
	for attempt := 0; attempt < 3; attempt++ {
		err = pgx.BeginFunc(ctx, s.main, func(tx pgx.Tx) error {
			var p ledger.Posting
			err := tx.QueryRow(ctx, `SELECT wallet_id,owner_id,currency_id,wallet_type,kind,amount,request_key,scope
         FROM contract_postings WHERE id=$1 FOR SHARE`, id).Scan(&p.WalletID, &p.UserID, &p.CurrencyID, &p.WalletType, &p.Kind, &p.Amount, &p.Key, &p.Scope)
			if err != nil {
				return err
			}
			p.Meta = map[string]any{"provider": "fixture", "internal": "test-only"}
			if p.Kind == "bonus_issue" {
				ref := "fixture"
				p.ReferenceType = &ref
				p.ReferenceID = &id
			}
			result, err = ledger.Post(ctx, tx, p, recordLedger)
			return err
		})
		var dbErr *pgconn.PgError
		if !errors.As(err, &dbErr) || (dbErr.Code != "40001" && dbErr.Code != "40P01") {
			break
		}
	}
	switch err {
	case nil:
		w.Header().Set("Content-Type", "application/json")
		json.NewEncoder(w).Encode(result)
	case pgx.ErrNoRows:
		w.WriteHeader(404)
	case ledger.ErrMissing, ledger.ErrInsufficient, ledger.ErrInvalid, ledger.ErrOverflow:
		send(w, 422, fields{"error": err.Error()})
	default:
		fail(w, err)
	}
}

func recordLedger(ctx context.Context, tx pgx.Tx, p ledger.Posting, result ledger.Result, direction string) error {
	details, err := json.Marshal(fields{"wallet_id": p.WalletID, "currency_id": p.CurrencyID, "transaction_id": result.TransactionID,
		"transaction_type": p.Kind, "direction": direction, "amount_minor": p.Amount, "balance_after_minor": result.Balance})
	if err != nil {
		return err
	}
	_, err = tx.Exec(ctx, `WITH audit AS (
    INSERT INTO events(event_id,event_type,user_id,timestamp,event_details,source,created_at,updated_at)
    VALUES(gen_random_uuid(),'ledger.entry.created',$1,now(),$2::json,'ledger_service',now(),now()) RETURNING id)
    INSERT INTO event_deliveries(event_id,kind) SELECT id,kind FROM audit CROSS JOIN (VALUES ('broadcast'),('rules')) AS t(kind)`, p.UserID, string(details))
	return err
}
