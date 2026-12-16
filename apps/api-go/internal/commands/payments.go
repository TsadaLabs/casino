package commands

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/ledger"
	"strconv"
	"strings"
)

const resourceTime = `'YYYY-MM-DD"T"HH24:MI:SS.US"Z"'`

func paymentAmount(raw any, precision int) (int64, string, error) {
	value := strings.TrimSpace(fmt.Sprint(raw))
	if raw == nil || value == "" {
		return 0, "", validationError("amount", "The amount field is required.")
	}
	if !unsignedDecimal.MatchString(value) {
		return 0, "", validationError("amount", "The amount field must be a valid positive decimal number.")
	}
	whole, frac, _ := strings.Cut(value, ".")
	if len(frac) > precision {
		return 0, "", validationError("amount", fmt.Sprintf("The amount field must not have more than %d decimal places.", precision))
	}
	amount, err := thresholdMinor(value, precision)
	if err != nil || amount <= 0 {
		return 0, "", validationError("amount", "The amount field must be greater than 0.")
	}
	whole = strings.TrimLeft(whole, "0")
	if whole == "" {
		whole = "0"
	}
	if frac = strings.TrimRight(frac, "0"); frac != "" {
		whole += "." + frac
	}
	return amount, whole, nil
}

func paymentCommand(withdraw bool) financialCommand {
	return func(ctx context.Context, tx pgx.Tx, user, _ int64, in fields) (emailResult, error) {
		var zero emailResult
		key, err := textField(in, "idempotency_key", 128, true)
		if err != nil {
			return zero, err
		}
		// A caller-supplied key must never occupy a refund or provider posting.
		if strings.HasPrefix(key, "wr:") || strings.HasPrefix(key, "cpay:deposit:") {
			return zero, validationError("idempotency_key", "The idempotency key is reserved.")
		}
		if in["wallet_type"] != nil {
			return zero, validationError("wallet_type", "The wallet type field is prohibited.")
		}
		meta, ok := in["meta"].(map[string]any)
		if !ok || len(meta) == 0 {
			return zero, validationError("meta", "The meta field is required.")
		}
		kind := "deposit"
		field := "from"
		maxComment := 255
		wallet, cur := commandNumber(in["wallet_id"]), commandNumber(in["currency_id"])
		var precision int
		if withdraw {
			kind = "withdrawal"
			field = "to"
			maxComment = 1000
			if in["currency_id"] != nil {
				return zero, validationError("currency_id", "The currency id field is prohibited.")
			}
			err = tx.QueryRow(ctx, `SELECT c.id,c.precision FROM wallets w JOIN currencies c ON c.id=w.currency_id WHERE w.id=$1 AND w.user_id=$2 AND w.type='funds'`, wallet, user).Scan(&cur, &precision)
			if errors.Is(err, pgx.ErrNoRows) {
				return zero, validationError("wallet_id", "The selected wallet id is invalid.")
			}
		} else {
			err = tx.QueryRow(ctx, `SELECT w.id,c.precision FROM wallets w JOIN currencies c ON c.id=w.currency_id WHERE c.id=$1 AND w.user_id=$2 AND w.type='funds'`, cur, user).Scan(&wallet, &precision)
			if errors.Is(err, pgx.ErrNoRows) {
				return zero, ledger.ErrMissing
			}
		}
		if err != nil {
			return zero, err
		}
		amount, major, err := paymentAmount(in["amount"], precision)
		if err != nil {
			return zero, err
		}
		address, err := textField(meta, field, 255, false)
		if err != nil {
			return zero, err
		}
		comment, err := textField(meta, "comment", maxComment, false)
		if err != nil {
			return zero, err
		}
		requested, err := textField(meta, "provider", 64, false)
		if err != nil {
			return zero, err
		}
		route := commandNumber(meta["provider_currency_route_id"])
		var provider int64
		var slug, direction, network string
		var enabled bool
		err = tx.QueryRow(ctx, `SELECT p.id,p.slug,r.direction,coalesce(r.network_code,''),p.is_active AND p.type='payment'
 FROM provider_currency_routes r JOIN providers p ON p.id=r.provider_id WHERE r.id=$1 AND r.currency_id=$2 AND r.is_active FOR SHARE`, route, cur).Scan(&provider, &slug, &direction, &network, &enabled)
		const routeField = "meta.provider_currency_route_id"
		if errors.Is(err, pgx.ErrNoRows) {
			return zero, validationError(routeField, "The selected provider route is invalid.")
		}
		if err != nil {
			return zero, err
		}
		if direction != "both" && ((withdraw && direction != "withdraw") || (!withdraw && direction != "deposit")) {
			return zero, validationError(routeField, "The selected provider route does not support "+kind+"s.")
		}
		if !enabled {
			return zero, validationError(routeField, "The selected provider is not available for "+kind+"s.")
		}
		if requested != "" && !strings.EqualFold(requested, slug) {
			return zero, validationError("meta.provider", "Provider does not match selected route.")
		}
		if options, _ := ctx.Value(deliveryContext{}).(*Options); !withdraw && (slug != "dummy" || options != nil) {
			return zero, validationError(routeField, "This payment method does not support player-created deposit requests.")
		}
		if options, _ := ctx.Value(deliveryContext{}).(*Options); options != nil && withdraw {
			var available bool
			if err := tx.QueryRow(ctx, `SELECT coalesce(trim(r.cpay_currency_id),'')<>'' AND c.is_enabled FROM provider_currency_routes r JOIN currencies c ON c.id=r.currency_id WHERE r.id=$1 FOR SHARE`, route).Scan(&available); err != nil {
				return zero, err
			}
			if slug != "cpay" || !options.Withdrawals || len(options.PaymentKey) < 32 || !available {
				return zero, badCommand(409, "Withdrawals unavailable.")
			}
		}
		if withdraw && slug == "cpay" && address == "" {
			return zero, validationError("meta.to", "Wallet address is required for this withdrawal method.")
		}
		if withdraw && slug != "cpay" && slug != "dummy" {
			return zero, badCommand(409, "Unsupported test provider.")
		}
		meta["provider"] = slug
		delete(meta, "external_tx_id")
		post := ledger.Posting{WalletID: wallet, UserID: user, CurrencyID: cur, Amount: amount, WalletType: "funds", Kind: kind, Scope: "cash", Key: key, Meta: meta}
		posted, err := ledger.Post(ctx, tx, post, recordLedger)
		if err != nil {
			return zero, err
		}
		var payment, id int64
		var status, created string
		var approval bool
		const mismatch = "Conflicting payment idempotency key."
		if posted.Replay {
			table := "deposit_requests"
			flag := "false"
			destination := "q.requested_from"
			if withdraw {
				table = "withdrawal_requests"
				flag = "q.requires_manual_approval"
				destination = "q.requested_to"
			}
			err = tx.QueryRow(ctx, `SELECT q.payment_id,q.id,q.status,to_char(t.created_at,`+resourceTime+`),`+flag+` FROM `+table+` q JOIN transactions t ON t.id=q.transaction_id
 WHERE t.id=$1 AND q.user_id=$2 AND q.provider_currency_route_id=$3 AND q.amount_minor=$4 AND t.amount=$4 AND q.provider_id=$5 AND coalesce(`+destination+`,'')=$6`, posted.TransactionID, user, route, amount, provider, address).Scan(&payment, &id, &status, &created, &approval)
			if errors.Is(err, pgx.ErrNoRows) {
				return zero, badCommand(409, mismatch)
			}
			if err != nil {
				return zero, err
			}
		} else {
			payStatus, payAmount := "confirmed", major
			info := fields{"provider": slug, "request_type": "deposit_request"}
			if withdraw {
				var decision fields
				approval, decision, err = withdrawalApproval(ctx, tx, cur, amount, precision)
				if err != nil {
					return zero, err
				}
				payStatus = "pending"
				payAmount = strconv.FormatInt(amount, 10)
				info = fields{"provider": slug, "approval_required": approval, "approval_decision": decision}
				if _, err = tx.Exec(ctx, "UPDATE transactions SET status='pending' WHERE id=$1", posted.TransactionID); err != nil {
					return zero, err
				}
			}
			payload, _ := json.Marshal(info)
			err = tx.QueryRow(ctx, `INSERT INTO payments(provider_id,type,idempotency_key,wallet_id,user_id,currency_id,provider_currency_route_id,status,amount,amount_minor,requested_network_code,to_address,confirmed_at,meta,created_at,updated_at)
 VALUES($1,$2::text,$3,$4,$5,$6,$7,$8,$9,$10,$11,CASE WHEN $2='withdrawal' THEN nullif($12,'') END,CASE WHEN $2='deposit' THEN now() END,$13::json,now(),now())
 ON CONFLICT(provider_id,type,idempotency_key) DO NOTHING RETURNING id`, provider, kind, key, wallet, user, cur, route, payStatus, payAmount, amount, network, address, string(payload)).Scan(&payment)
			if errors.Is(err, pgx.ErrNoRows) {
				return zero, badCommand(409, mismatch)
			}
			if err != nil {
				return zero, err
			}
			args := []any{user, wallet, cur, provider, route, payment, posted.TransactionID, amount, key, address, comment, slug}
			if !withdraw {
				status = "confirmed"
				err = tx.QueryRow(ctx, `INSERT INTO deposit_requests(user_id,wallet_id,currency_id,provider_id,provider_currency_route_id,payment_id,transaction_id,amount_minor,idempotency_key,requested_from,requested_comment,meta,status,processed_at,created_at,updated_at)
 VALUES($1,$2,$3,$4,$5,$6,$7,$8,$9,nullif($10,''),nullif($11,''),json_build_object('provider',$12::text),'confirmed',now(),now(),now())
 RETURNING id,to_char(created_at,`+resourceTime+`)`, args...).Scan(&id, &created)
			} else {
				status = "approved_auto"
				if approval {
					status = "pending_approval"
				}
				err = tx.QueryRow(ctx, `INSERT INTO withdrawal_requests(user_id,wallet_id,currency_id,provider_id,provider_currency_route_id,payment_id,transaction_id,amount_minor,idempotency_key,requested_to,requested_comment,meta,status,requires_manual_approval,created_at,updated_at)
 VALUES($1,$2,$3,$4,$5,$6,$7,$8,$9,nullif($10,''),nullif($11,''),json_build_object('provider',$12::text,'approval_decision',($15::json)->'approval_decision'),$13,$14,now(),now()) RETURNING id,to_char(created_at,`+resourceTime+`)`, append(args, status, approval, string(payload))...).Scan(&id, &created)
				if err != nil {
					return zero, err
				}
				if !approval {
					if _, err = tx.Exec(ctx, "INSERT INTO withdrawal_jobs VALUES($1)", id); err != nil {
						return zero, err
					}
				}
				err = recordAuthEvent(ctx, tx, "withdrawal.request.created", user, "withdrawal_service", slug, nil, fields{"withdrawal_request_id": id, "payment_id": payment, "transaction_id": posted.TransactionID, "status": status, "approval_required": approval, "amount_minor": amount, "currency_id": cur})
			}
			if err != nil {
				return zero, err
			}
		}
		body := fields{"user_id": user, "wallet_id": wallet, "currency_id": cur, "transaction_id": posted.TransactionID, "balance_after_minor": posted.Balance, "idempotent_replay": posted.Replay, "created_at": created, kind + "_request_id": id, kind + "_status": status}
		if withdraw {
			body["ledger_entry_id"] = posted.EntryID
			body["wallet_type"] = "funds"
			body["approval_required"] = approval
			body["amount"] = json.Number(major)
			body["transaction_scope"] = "cash"
			body["type"] = kind
		} else {
			body["payment_id"] = payment
		}
		httpStatus := 201
		if posted.Replay {
			httpStatus = 200
		}
		return emailResult{httpStatus, fields{"data": body}}, nil
	}
}
