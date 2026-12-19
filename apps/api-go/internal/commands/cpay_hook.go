package commands

import (
	"context"
	"crypto/sha256"
	"encoding/json"
	"errors"
	"fmt"
	"net"
	"net/http"
	"strings"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/ledger"
)

var unmatchedCpay = errors.New("Wallet address not found.")
var reconcileCpay = errors.New("CPAY reconciliation required.")

// Commit receipt independently. A process exit before settlement leaves a
// pending receipt. Retrying locks it and commits result and ledger together.
func (s apiService) receiveCpay(r *http.Request, m cpayMessage, raw string) error {
	ctx := r.Context()
	bit := "0"
	if m.Status == true {
		bit = "1"
	}
	dedup := sha256.Sum256([]byte(strings.Join([]string{"cpay", m.Order, m.Kind, m.external(), bit, strings.ToLower(m.System)}, "\n")))
	host, _, _ := net.SplitHostPort(r.RemoteAddr)
	var id int64
	err := s.main.QueryRow(ctx, `INSERT INTO webhook_inbox_events(provider,deduplication_key,external_event_id,event_type,external_wallet_id,provider_transaction_id,payload,source_ip,user_agent,first_received_at,last_received_at,created_at,updated_at)
 VALUES('cpay',$1,$2,$3,$4,nullif($5,''),$6::json,$7,$8,now(),now(),now(),now())
 ON CONFLICT(provider,deduplication_key) DO UPDATE SET receipt_count=webhook_inbox_events.receipt_count+1,last_received_at=now(),updated_at=now()
 RETURNING id`, fmt.Sprintf("%x", dedup), m.Order, m.Kind, m.Wallet.ID, m.external(), raw, host, r.UserAgent()).Scan(&id)
	if err != nil {
		return err
	}
	return pgx.BeginFunc(ctx, s.main, func(tx pgx.Tx) error {
		var status string
		var same bool
		if err := tx.QueryRow(ctx, "SELECT status,payload::jsonb=$2::jsonb FROM webhook_inbox_events WHERE id=$1 FOR UPDATE", id, raw).Scan(&status, &same); err != nil {
			return err
		}
		if !same || status == "processed" || status == "unmatched" {
			return nil
		}
		var result fields
		err := pgx.BeginFunc(ctx, tx, func(unit pgx.Tx) error {
			var e error
			if m.Kind == "Replenishment" || m.Kind == "InitialReplenishmentDetect" {
				result, e = m.deposit(ctx, unit, raw, host, r.UserAgent())
			} else {
				result, e = m.withdrawal(ctx, unit, raw)
			}
			return e
		})
		status = "processed"
		var reason any
		if err != nil {
			result = nil
			status = "failed"
			reason = reconcileCpay.Error()
			if errors.Is(err, unmatchedCpay) {
				status = "unmatched"
				reason = unmatchedCpay.Error()
			}
			if !errors.Is(err, reconcileCpay) && !errors.Is(err, unmatchedCpay) && !errors.Is(err, pgx.ErrNoRows) {
				return err
			}
		}
		var encoded any
		if result != nil {
			data, e := json.Marshal(result)
			if e != nil {
				return e
			}
			encoded = string(data)
		}
		_, err = tx.Exec(ctx, `UPDATE webhook_inbox_events SET status=$2,last_error=$3,result=$4::json,processing_attempts=processing_attempts+1,processing_started_at=now(),processed_at=now(),updated_at=now() WHERE id=$1`, id, status, reason, encoded)
		return err
	})
}
func (m cpayMessage) deposit(ctx context.Context, tx pgx.Tx, raw, ip, agent string) (fields, error) {
	var address, provider, route, wallet, user, cur, payment int64
	var precision int
	var dest, code string
	rows, err := tx.Query(ctx, `SELECT a.id,p.id,r.id,w.id,w.user_id,c.id,c.precision,a.address,c.code
 FROM wallet_addresses a JOIN providers p ON p.id=a.provider_id AND p.slug='cpay' AND p.is_active
 JOIN wallets w ON w.id=a.wallet_id AND w.type='funds' JOIN currencies c ON c.id=w.currency_id
 JOIN provider_currency_routes r ON r.id=a.provider_currency_route_id AND r.provider_id=p.id AND r.currency_id=c.id AND r.direction IN ('deposit','both')
 WHERE a.reference=$1 FOR UPDATE OF a,w`, m.Wallet.ID)
	if err != nil {
		return nil, err
	}
	_, err = pgx.CollectExactlyOneRow(rows, func(row pgx.CollectableRow) (bool, error) {
		return true, row.Scan(&address, &provider, &route, &wallet, &user, &cur, &precision, &dest, &code)
	})
	if errors.Is(err, pgx.ErrNoRows) {
		return nil, unmatchedCpay
	}
	if errors.Is(err, pgx.ErrTooManyRows) {
		return nil, reconcileCpay
	}
	if err != nil {
		return nil, err
	}
	amount, major, err := paymentAmount(m.Amount, precision)
	if err != nil || !strings.EqualFold(code, m.Currency) {
		return nil, reconcileCpay
	}
	stable := m.Incoming
	if stable == "" {
		stable = m.Hash
	}
	if stable == "" {
		stable = m.Order
	}
	key := "cpay:deposit:" + strings.TrimSpace(stable)
	status := "failed"
	switch {
	case m.Kind == "InitialReplenishmentDetect":
		status = "processing"
	case m.Status == true && strings.EqualFold(m.System, "Done"):
		status = "confirmed"
	case strings.EqualFold(m.System, "Pending"):
		status = "pending"
	}
	meta, err := json.Marshal(fields{"provider": "cpay", "system_status": m.System, "status": m.Status, "type_transaction": m.Kind})
	if err != nil {
		return nil, err
	}
	// The wallet and address locks serialize updates for this reference.
	err = tx.QueryRow(ctx, `UPDATE payments SET
 status=CASE WHEN status IN ('confirmed','failed') AND $7::text<>'confirmed' THEN status ELSE $7 END,
 provider_transaction_id=nullif($8,''),tx_hash=nullif($8,''),callback_payload=$9::json,meta=$10::json,
 confirmed_at=coalesce(confirmed_at,CASE WHEN $7='confirmed' THEN now() END),
 failed_at=coalesce(failed_at,CASE WHEN $7='failed' AND status<>'confirmed' THEN now() END),updated_at=now()
 WHERE provider_id=$1 AND type='deposit' AND idempotency_key=$2 AND wallet_id=$3 AND wallet_address_id=$4 AND amount_minor=$5 AND provider_payment_id=$6
 RETURNING id`, provider, key, wallet, address, amount, m.Order, status, m.external(), raw, string(meta)).Scan(&payment)
	if errors.Is(err, pgx.ErrNoRows) {
		err = tx.QueryRow(ctx, `INSERT INTO payments(provider_id,type,idempotency_key,wallet_id,user_id,currency_id,wallet_address_id,provider_currency_route_id,status,amount,amount_minor,provider_payment_id,provider_transaction_id,requested_network_code,tx_hash,from_address,to_address,callback_payload,meta,confirmed_at,failed_at,created_at,updated_at)
 VALUES($1,'deposit',$2,$3,$4,$5,$6,$7,$8::text,$9,$10,$11,nullif($12,''),nullif($13,''),nullif($12,''),nullif($14,''),$15,$16::json,$17::json,CASE WHEN $8='confirmed' THEN now() END,CASE WHEN $8='failed' THEN now() END,now(),now())
 ON CONFLICT(provider_id,type,idempotency_key) DO NOTHING RETURNING id`, provider, key, wallet, user, cur, address, route, status, major, amount, m.Order, m.external(), strings.ToUpper(m.Network), m.Payer, dest, raw, string(meta)).Scan(&payment)
	}
	if err != nil {
		return nil, err
	}
	if _, err = tx.Exec(ctx, "UPDATE wallet_addresses SET last_used_at=now(),updated_at=now() WHERE id=$1", address); err != nil {
		return nil, err
	}
	result := fields{"payment_id": payment, "ledger_transaction_id": nil}
	if status == "confirmed" {
		ref := "payment"
		posted, err := ledger.Post(ctx, tx, ledger.Posting{WalletID: wallet, CurrencyID: cur, UserID: user, WalletType: "funds", Amount: amount, Kind: "deposit", Scope: "cash", Key: key, ReferenceType: &ref, ReferenceID: &payment, Meta: fields{"provider": "cpay", "ip": ip, "user_agent": agent, "external_tx_id": m.external(), "payment_id": payment, "wallet_address_id": address, "blockchain": m.Network, "payer": m.Payer}}, recordLedger)
		if err != nil {
			return nil, err
		}
		if posted.Replay {
			var matches bool
			if err = tx.QueryRow(ctx, "SELECT reference_type='payment' AND reference_id=$2 AND amount_minor=$3 FROM ledger_entries WHERE id=$1", posted.EntryID, payment, amount).Scan(&matches); err != nil || !matches {
				return nil, reconcileCpay
			}
		}
		result["ledger_transaction_id"] = posted.TransactionID
	}
	return result, nil
}
