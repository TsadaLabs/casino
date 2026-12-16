package commands

import (
	"context"
	"errors"
	"fmt"
	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"
	"strings"
	"time"
)

// HTTP credentials and the destination never enter Redis or the job log.
type Submission struct{ Key, Address, CurrencyToken, Comment, Amount string }
type Outcome struct{ State, Order string }
type Submit func(context.Context, Submission) Outcome

// ExecutePayment claims in a separate transaction before contacting the
// provider. A process crash after claim must never re-submit the payout.
func ExecutePayment(ctx context.Context, db *pgxpool.Pool, job int64, submit Submit) error {
	var qid int64
	var in Submission
	var claimed bool
	err := pgx.BeginFunc(ctx, db, func(tx pgx.Tx) error {
		err := tx.QueryRow(ctx, `SELECT source_id FROM job_outbox WHERE id=$1 AND kind='withdrawal' AND version=1 AND completed_at IS NULL AND failed_at IS NULL AND available_at<=now() FOR UPDATE`, job).Scan(&qid)
		if errors.Is(err, pgx.ErrNoRows) {
			return nil
		}
		if err != nil {
			return err
		}
		var state string
		var pay, amount int64
		var precision int
		var eligible bool
		err = tx.QueryRow(ctx, `SELECT q.status,p.id,q.idempotency_key,coalesce(q.requested_to,''),coalesce(q.requested_comment,''),coalesce(r.cpay_currency_id,''),q.amount_minor,c.precision,
 v.slug='cpay' AND v.is_active AND v.type='payment' AND r.is_active AND r.direction IN ('withdraw','both') AND r.provider_id=v.id AND r.currency_id=c.id AND c.is_enabled
 AND p.status IN ('pending','processing') AND t.status='pending' AND p.provider_payment_id IS NULL AND p.provider_transaction_id IS NULL
 AND p.user_id=q.user_id AND p.wallet_id=q.wallet_id AND p.currency_id=c.id AND p.amount_minor=q.amount_minor AND p.provider_id=v.id
 AND p.provider_currency_route_id=r.id AND p.idempotency_key=q.idempotency_key AND p.to_address=q.requested_to AND p.type='withdrawal'
 AND t.type='withdrawal' AND t.transaction_scope='cash' AND t.user_id=q.user_id AND t.currency_id=c.id AND t.wallet_id=q.wallet_id AND t.amount=q.amount_minor
 AND EXISTS(SELECT 1 FROM ledger_entries l WHERE l.transaction_id=t.id AND l.wallet_id=t.wallet_id AND l.direction='debit' AND l.amount_minor=t.amount)
 FROM withdrawal_requests q JOIN payments p ON p.id=q.payment_id JOIN transactions t ON t.id=q.transaction_id JOIN providers v ON v.id=q.provider_id
 JOIN currencies c ON c.id=q.currency_id JOIN provider_currency_routes r ON r.id=q.provider_currency_route_id WHERE q.id=$1 FOR UPDATE OF q,p,t`, qid).Scan(&state, &pay, &in.Key, &in.Address, &in.Comment, &in.CurrencyToken, &amount, &precision, &eligible)
		if err != nil {
			return err
		}
		switch state {
		case "confirmed", "failed", "rejected":
			_, err = tx.Exec(ctx, "UPDATE job_outbox SET completed_at=now() WHERE id=$1", job)
			return err
		case "approved_manual", "approved_auto":
		default:
			eligible = false
		}
		if submit == nil || !eligible || precision < 0 || precision > 18 || amount < 1 || in.Address == "" || in.CurrencyToken == "" || strings.ContainsAny(in.Key, "\r\n\x00") {
			_, err = tx.Exec(ctx, "UPDATE job_outbox SET failed_at=now(),failure_code='review_required' WHERE id=$1", job)
			return err
		}
		digits := fmt.Sprintf("%0*d", precision+1, amount)
		in.Amount = digits
		if precision > 0 {
			i := len(digits) - precision
			in.Amount = digits[:i] + "." + digits[i:]
		}
		if _, err = tx.Exec(ctx, "UPDATE withdrawal_requests SET status='processing',updated_at=now() WHERE id=$1", qid); err != nil {
			return err
		}
		if _, err = tx.Exec(ctx, "UPDATE payments SET status='processing',updated_at=now() WHERE id=$1", pay); err != nil {
			return err
		}
		if _, err = tx.Exec(ctx, "UPDATE job_outbox SET attempts=attempts+1,available_at=now()+interval '2 minutes' WHERE id=$1", job); err != nil {
			return err
		}
		claimed = true
		return nil
	})
	if err != nil || !claimed {
		return err
	}
	// Do not turn a shutdown signal into a "no response" failure.
	finish, cancel := context.WithTimeout(context.WithoutCancel(ctx), 45*time.Second)
	defer cancel()
	result := submit(finish, in)
	return pgx.BeginFunc(finish, db, func(tx pgx.Tx) error {
		if err := finishSubmission(finish, tx, qid, result); err != nil {
			return err
		}
		_, err := tx.Exec(finish, "UPDATE job_outbox SET completed_at=now() WHERE id=$1", job)
		return err
	})
}
func finishSubmission(ctx context.Context, tx pgx.Tx, id int64, out Outcome) error {
	var payment, transaction, user, wallet, cur, amount int64
	err := tx.QueryRow(ctx, `SELECT p.id,t.id,q.user_id,q.wallet_id,q.currency_id,q.amount_minor
 FROM withdrawal_requests q JOIN payments p ON p.id=q.payment_id AND p.provider_id=q.provider_id
 JOIN providers v ON v.id=q.provider_id AND v.slug='cpay'
 JOIN transactions t ON t.id=q.transaction_id AND t.user_id=q.user_id AND t.wallet_id=q.wallet_id AND t.currency_id=q.currency_id
 WHERE q.id=$1 AND q.status='processing' AND p.type='withdrawal' AND p.status='processing' AND p.wallet_id=q.wallet_id AND p.user_id=q.user_id AND p.currency_id=q.currency_id
 AND t.type='withdrawal' AND t.status='pending' AND t.amount=q.amount_minor AND p.amount_minor=q.amount_minor
 AND (p.provider_payment_id IS NULL OR p.provider_payment_id=$2) FOR UPDATE OF q,p,t`, id, out.Order).Scan(&payment, &transaction, &user, &wallet, &cur, &amount)
	if errors.Is(err, pgx.ErrNoRows) {
		var final bool
		if err = tx.QueryRow(ctx, "SELECT status IN ('failed','confirmed','rejected') FROM withdrawal_requests WHERE id=$1", id).Scan(&final); err == nil && final {
			return nil
		}
		return reconcileCpay
	}
	if err != nil {
		return err
	}
	status := out.State
	switch status {
	case "rejected", "no_response":
		status = "failed"
	case "processing", "confirmed":
		if out.Order == "" {
			return reconcileCpay
		}
	default:
		return reconcileCpay
	}
	_, err = resolvePayout(ctx, tx, id, payment, transaction, user, wallet, cur, amount, status, out.State, out.Order, "")
	return err
}
