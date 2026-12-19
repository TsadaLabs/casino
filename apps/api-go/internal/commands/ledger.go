package commands

import (
	"context"
	"encoding/json"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/ledger"
)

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
