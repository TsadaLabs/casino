package commands

import (
	"context"
	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/ledger"
	"strconv"
)

const reviewSQL = `SELECT h.id,to_char(h.created_at,` + resourceTime + `) AS created_at, h.user_id,h.wallet_id,h.currency_id,h.provider_id,h.provider_currency_route_id,h.transaction_id,h.payment_id,
 h.status,h.amount_minor,h.idempotency_key,
 h.requires_manual_approval,h.requested_to,h.requested_comment,h.approved_by,h.rejected_by,h.rejection_reason,
 CASE WHEN jsonb_typeof(h.meta::jsonb)='object' THEN (h.meta::jsonb-'approval_decision')::json ELSE h.meta END AS meta,
 to_char(h.approved_at,` + resourceTime + `) AS approved_at,to_char(h.rejected_at,` + resourceTime + `) AS rejected_at,
 to_char(h.processed_at,` + resourceTime + `) AS processed_at,to_char(h.updated_at,` + resourceTime + `) AS updated_at,json_build_object('id',u.id,'email',u.email) AS "user",
 CASE WHEN w.id IS NOT NULL THEN json_build_object('id',w.id,'type',w.type,'balance_minor',w.balance_minor) END AS wallet,
 CASE WHEN c.id IS NOT NULL THEN json_build_object('id',c.id,'code',c.code,'name',c.name,'symbol',c.symbol) END AS currency,
 CASE WHEN p.id IS NOT NULL THEN json_build_object('id',p.id,'name',p.name,'slug',p.slug) END AS provider,
 CASE WHEN a.id IS NOT NULL THEN json_build_object('id',a.id,'status',a.status,'provider_payment_id',a.provider_payment_id,'provider_transaction_id',a.provider_transaction_id) END AS payment,
 CASE WHEN t.id IS NOT NULL THEN json_build_object('id',t.id,'status',t.status,'type',t.type,'amount',t.amount) END AS transaction
 FROM withdrawal_requests h LEFT JOIN users u ON u.id=h.user_id LEFT JOIN currencies c ON c.id=h.currency_id LEFT JOIN wallets w ON w.id=h.wallet_id
 LEFT JOIN providers p ON p.id=h.provider_id LEFT JOIN payments a ON a.id=h.payment_id LEFT JOIN transactions t ON t.id=h.transaction_id WHERE h.id=$1`

func reviewWithdrawal(approve bool) financialCommand {
	return func(ctx context.Context, tx pgx.Tx, admin, id int64, in fields) (emailResult, error) {
		var zero emailResult
		var reason string
		var err error
		if !approve {
			reason, err = textField(in, "reason", 1000, true)
			if err != nil {
				return zero, err
			}
		}
		var user, cur, wallet, payment, transaction, amount int64
		var slug, status, current string
		err = tx.QueryRow(ctx, `SELECT q.user_id,q.currency_id,q.wallet_id,q.payment_id,q.transaction_id,q.amount_minor,p.slug,q.status,a.status
 FROM withdrawal_requests q JOIN providers p ON p.id=q.provider_id JOIN payments a ON a.id=q.payment_id
 JOIN transactions t ON t.id=q.transaction_id WHERE q.id=$1 AND t.wallet_id=q.wallet_id AND t.user_id=q.user_id AND t.amount=q.amount_minor
 AND a.wallet_id=q.wallet_id AND a.user_id=q.user_id AND a.amount_minor=q.amount_minor AND a.type='withdrawal' AND t.type='withdrawal' FOR UPDATE OF q,a,t`, id).Scan(&user, &cur, &wallet, &payment, &transaction, &amount, &slug, &status, &current)
		if err != nil {
			return zero, err
		}
		info := fields{"withdrawal_request_id": id, "payment_id": payment, "transaction_id": transaction}
		var message, event string
		if approve {
			if options, _ := ctx.Value(deliveryContext{}).(*Options); options != nil && (slug != "cpay" || !options.Withdrawals || len(options.PaymentKey) < 32) {
				return zero, badCommand(409, "Withdrawals unavailable.")
			}
			if status != "pending_approval" || current != "pending" {
				return zero, badCommand(422, "Withdrawal request is not pending approval.")
			}
			_, err = tx.Exec(ctx, "UPDATE withdrawal_requests SET status='approved_manual',approved_by=$2,approved_at=now(),updated_at=now() WHERE id=$1", id, admin)
			if err != nil {
				return zero, err
			}
			if _, err = tx.Exec(ctx, "UPDATE payments SET status='processing',updated_at=now() WHERE id=$1", payment); err != nil {
				return zero, err
			}
			if _, err = tx.Exec(ctx, "INSERT INTO withdrawal_jobs VALUES($1)", id); err != nil {
				return zero, err
			}
			info["approved_by"] = admin
			info["status"] = "approved_manual"
			message = "Withdrawal request approved."
			event = "withdrawal.request.approved_manual"
		} else {
			if status != "pending_approval" && status != "approved_manual" {
				return zero, badCommand(422, "Withdrawal request cannot be rejected in current state.")
			}
			// An approved job must still be held locally. Never refund a dispatched payout.
			if status == "approved_manual" {
				tag, err := tx.Exec(ctx, "DELETE FROM withdrawal_jobs WHERE request_id=$1", id)
				if err != nil {
					return zero, err
				}
				if tag.RowsAffected() != 1 || current != "processing" {
					return zero, badCommand(409, "Withdrawal requires reconciliation.")
				}
			} else if current != "pending" {
				return zero, badCommand(409, "Withdrawal requires reconciliation.")
			}
			posting := ledger.Posting{WalletID: wallet, UserID: user, CurrencyID: cur, WalletType: "funds", Kind: "deposit", Scope: "cash", Amount: amount, Key: "wr:reject:" + strconv.FormatInt(id, 10), Meta: fields{"provider": slug, "reason": "admin_reject", "withdrawal_request_id": id}}
			res, err := ledger.Post(ctx, tx, posting, recordLedger)
			if err != nil {
				return zero, err
			}
			if res.Replay {
				return zero, badCommand(409, "Withdrawal requires reconciliation.")
			}
			if _, err = tx.Exec(ctx, "UPDATE withdrawal_requests SET status='rejected',rejected_by=$2,rejected_at=now(),rejection_reason=$3,processed_at=now(),updated_at=now() WHERE id=$1", id, admin, reason); err != nil {
				return zero, err
			}
			if _, err = tx.Exec(ctx, "UPDATE payments SET status='cancelled',failed_at=now(),updated_at=now() WHERE id=$1", payment); err != nil {
				return zero, err
			}
			if _, err = tx.Exec(ctx, "UPDATE transactions SET status='failed',updated_at=now() WHERE id=$1", transaction); err != nil {
				return zero, err
			}
			info["status"] = "rejected"
			info["rejected_by"] = admin
			info["reason"] = reason
			message = "Withdrawal request rejected."
			event = "withdrawal.request.rejected"
		}
		if err = recordAuthEvent(ctx, tx, event, user, "admin.withdrawal", slug, nil, info); err != nil {
			return zero, err
		}
		row, err := commandRow(ctx, tx, reviewSQL, id)
		return emailResult{200, fields{"message": message, "data": row}}, err
	}
}
