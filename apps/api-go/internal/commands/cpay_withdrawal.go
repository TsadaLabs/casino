package commands

import (
	"context"
	"strconv"
	"strings"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/ledger"
)

func (m cpayMessage) withdrawal(ctx context.Context, tx pgx.Tx, raw string) (fields, error) {
	if m.Kind != "Withdrawal" {
		return nil, reconcileCpay
	}
	var request, payment, transaction, user, wallet, cur, amount int64
	var precision int
	// Only a dispatched and still pending debit with an exact external order
	// reference can settle. A conflicting outcome goes to reconciliation.
	err := tx.QueryRow(ctx, `SELECT q.id,p.id,t.id,q.user_id,q.wallet_id,q.currency_id,q.amount_minor,c.precision
 FROM withdrawal_requests q JOIN payments p ON p.id=q.payment_id AND p.provider_id=q.provider_id
 JOIN providers v ON v.id=p.provider_id AND v.slug='cpay'
 JOIN currencies c ON c.id=q.currency_id AND upper(c.code)=upper($2)
 JOIN transactions t ON t.id=q.transaction_id AND t.user_id=q.user_id AND t.wallet_id=q.wallet_id AND t.currency_id=q.currency_id
 WHERE p.type='withdrawal' AND p.provider_payment_id=$1 AND p.wallet_id=q.wallet_id AND p.user_id=q.user_id AND p.currency_id=q.currency_id
 AND (p.provider_transaction_id IS NULL OR p.provider_transaction_id=$3)
 AND p.status='processing' AND q.status='processing' AND t.type='withdrawal' AND t.status='pending'
 AND p.amount_minor=q.amount_minor AND t.amount=q.amount_minor
 AND (SELECT count(*) FROM payments WHERE provider_id=p.provider_id AND type='withdrawal' AND provider_payment_id=$1)=1
 FOR UPDATE OF q,p,t`, m.Order, m.Currency, m.external()).Scan(&request, &payment, &transaction, &user, &wallet, &cur, &amount, &precision)
	if err != nil {
		return nil, err
	}
	minor, _, err := paymentAmount(m.Amount, precision)
	if err != nil || minor != amount {
		return nil, reconcileCpay
	}
	status := "processing"
	switch strings.ToLower(m.System) {
	case "done":
		if m.Status != true {
			return nil, reconcileCpay
		}
		status = "confirmed"
	case "failed", "error", "rejected", "cancelled", "canceled":
		status = "failed"
	case "pending":
	default:
		return nil, reconcileCpay
	}
	return resolvePayout(ctx, tx, request, payment, transaction, user, wallet, cur, amount, status, m.System, m.external(), raw)
}

// Both paths hold the request, payment and debit locks. Keep the existing
// webhook refund key so a single posting wins across all provider outcomes.
func resolvePayout(ctx context.Context, tx pgx.Tx, request, payment, transaction, user, wallet, cur, amount int64, status, reason, external, raw string) (fields, error) {
	var err error
	var refunded bool
	if err = tx.QueryRow(ctx, `SELECT EXISTS(SELECT 1 FROM transactions WHERE wallet_id=$1 AND type='deposit' AND transaction_scope='cash'
 AND idempotency_key IN ('wr:reject:'||$2::text,'wr:provider-fail:'||$2::text,'wr:webhook-fail:'||$2::text))`, wallet, strconv.FormatInt(request, 10)).Scan(&refunded); err != nil {
		return nil, err
	}
	if refunded {
		return nil, reconcileCpay
	}

	src, event, refund, code := "cpay.webhook", "withdrawal.request.webhook_"+status, "cpay_webhook_fail", "cpay_webhook_withdrawal_failed"
	if raw == "" {
		src, event, refund, code = "withdrawal_execution", "withdrawal.request."+status, "provider_failed", "withdrawal_provider_failed"
		_, err = tx.Exec(ctx, `UPDATE payments SET status=$2::text,provider_payment_id=nullif($3,''),failed_at=CASE WHEN $2='failed' THEN now() END,confirmed_at=CASE WHEN $2='confirmed' THEN now() END,updated_at=now() WHERE id=$1`, payment, status, external)
	} else {
		_, err = tx.Exec(ctx, `UPDATE payments SET status=$2::text,provider_transaction_id=nullif($3,''),tx_hash=nullif($3,''),callback_payload=$4::json,
 confirmed_at=CASE WHEN $2='confirmed' THEN now() END,failed_at=CASE WHEN $2='failed' THEN now() END,updated_at=now() WHERE id=$1`, payment, status, external, raw)
	}
	result := fields{"payment_id": payment, "ledger_transaction_id": nil}
	if err != nil || status == "processing" {
		return result, err
	}
	if _, err = tx.Exec(ctx, `UPDATE withdrawal_requests SET status=$2::text,processed_at=now(),updated_at=now(),
 meta=CASE WHEN $2='failed' THEN (coalesce(meta::jsonb,'{}')||jsonb_build_object('failure_reason',$3::text))::json ELSE meta END WHERE id=$1`, request, status, reason); err != nil {
		return nil, err
	}
	if _, err = tx.Exec(ctx, "UPDATE transactions SET status=$2,updated_at=now() WHERE id=$1", transaction, status); err != nil {
		return nil, err
	}
	var incident any
	if status == "failed" {
		var uuid string
		if err = tx.QueryRow(ctx, "SELECT gen_random_uuid()::text").Scan(&uuid); err != nil {
			return nil, err
		}
		incident = uuid
	}
	info := fields{"withdrawal_request_id": request, "payment_id": payment, "transaction_id": transaction, "provider_transaction_id": external, "system_status": reason}
	if err = recordAuthEvent(ctx, tx, event, user, src, "cpay", incident, info); err != nil {
		return nil, err
	}
	if status == "failed" {
		if _, err = tx.Exec(ctx, "UPDATE events SET error_code=$2 WHERE incident_id=$1", incident, code); err != nil {
			return nil, err
		}
		posted, err := ledger.Post(ctx, tx, ledger.Posting{WalletID: wallet, CurrencyID: cur, UserID: user, WalletType: "funds", Amount: amount, Kind: "deposit", Scope: "cash", Key: "wr:webhook-fail:" + strconv.FormatInt(request, 10), Meta: fields{"provider": "cpay", "reason": refund, "withdrawal_request_id": request, "system_status": reason}}, recordLedger)
		if err != nil {
			return nil, err
		}
		if posted.Replay {
			return nil, reconcileCpay
		}
		result["ledger_transaction_id"] = posted.TransactionID
		if err = recordAuthEvent(ctx, tx, "withdrawal.request.refund_issued", user, src, "cpay", nil, fields{"withdrawal_request_id": request, "amount_minor": amount, "ledger_transaction_id": posted.TransactionID, "reason": refund}); err != nil {
			return nil, err
		}
	}
	return result, nil
}
