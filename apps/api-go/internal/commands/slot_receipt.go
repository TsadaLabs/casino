package commands

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"strconv"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/ledger"
)

var slotConflict = errors.New("inconsistent game receipt")

const slotInsufficientDescription = "Not enough money to continue playing"

type slotResult struct {
	Response   json.RawMessage
	Entry      *int64
	Integrator string
	Items      []slotReversal
	Failure    string
	FX         fields
	Posted     int64
}
type slotReversal struct {
	Entry      int64
	Integrator string
	Amount     int64
}

// Record the request on the provider connection first. Store a durable result
// alongside the main posting so an interrupted projection can resume safely.
func (s apiService) settleSlot(ctx context.Context, p slotForm, w slotWallet) (json.RawMessage, error) {
	v := p.Values
	action, external := v["action"], v["transaction_id"]
	payload := fields{}
	for k, value := range v {
		payload[k] = value
	}
	if len(p.Items) > 0 {
		payload["rollback_transactions"] = p.Items
	}
	raw, err := json.Marshal(payload)
	if err != nil {
		return nil, err
	}
	var amount *int64
	if action != "rollback" {
		n, _, e := paymentAmount(v["amount"], w.PayloadPrecision)
		if e != nil {
			return nil, e
		}
		amount = &n
	}
	opts := pgx.TxOptions{AccessMode: pgx.ReadWrite}
	var id int64
	err = pgx.BeginTxFunc(ctx, s.slots, opts, func(tx pgx.Tx) error {
		_, e := tx.Exec(ctx, `INSERT INTO slotegrator_transactions(action,provider_transaction_id,player_id,currency_code,game_uuid,session_id,round_id,transaction_type,raw_amount,amount_minor,bet_transaction_id,status,request_payload,created_at,updated_at)
 SELECT $1::text,$2::text,$3::text,$4::text,$5::text,nullif($6,''),nullif($7,''),nullif($8,''),nullif($9,''),$10::bigint,nullif($11,''),'processing',$12::json,now(),now()
 WHERE NOT EXISTS(SELECT 1 FROM slotegrator_transactions WHERE provider_transaction_id=$2)
 ON CONFLICT(provider_transaction_id) DO NOTHING`, action, external, v["player_id"], w.Payload, v["game_uuid"], v["session_id"], v["round_id"], v["type"], v["amount"], amount, v["bet_transaction_id"], string(raw))
		return e
	})
	if err != nil {
		return nil, err
	}
	var result slotResult
	err = pgx.BeginTxFunc(ctx, s.slots, opts, func(tx pgx.Tx) error {
		var status string
		if e := tx.QueryRow(ctx, `SELECT id,status FROM slotegrator_transactions WHERE provider_transaction_id=$1 AND (request_payload::jsonb-'_fx')=$2::jsonb FOR UPDATE`, external, string(raw)).Scan(&id, &status); e != nil {
			return e
		}
		if status == "processed" || status == "failed" {
			var cached string
			if e := tx.QueryRow(ctx, "SELECT response_payload::text,coalesce(error_code,'') FROM slotegrator_transactions WHERE id=$1", id).Scan(&cached, &result.Failure); e != nil {
				return e
			}
			if (status == "failed") != (result.Failure != "") {
				return slotConflict
			}
			result.Response = json.RawMessage(cached)
			return nil
		}
		if action == "refund" {
			var known bool
			if e := tx.QueryRow(ctx, `SELECT EXISTS(SELECT 1 FROM slotegrator_transactions WHERE provider_transaction_id=$1 AND action='bet' AND status='processed' AND player_id=$2 AND currency_code=$3 AND game_uuid=$4)`, v["bet_transaction_id"], v["player_id"], w.Payload, v["game_uuid"]).Scan(&known); e != nil {
				return e
			}
			if !known {
				balance, e := w.presented()
				if e != nil {
					return e
				}
				result.Integrator = fmt.Sprintf("slotegrator-refund:%d", id)
				result.Response, e = json.Marshal(fields{"transaction_id": result.Integrator, "balance": balance})
				if e != nil {
					return e
				}
				if _, e = tx.Exec(ctx, `UPDATE slotegrator_transactions SET status='pending_resolution',response_payload=$2::json,integrator_transaction_id=$3,processed_at=now(),updated_at=now() WHERE id=$1`, id, string(result.Response), result.Integrator); e != nil {
					return e
				}
				_, e = tx.Exec(ctx, "INSERT INTO projection_jobs(transaction_id,phase) VALUES($1,'pending') ON CONFLICT DO NOTHING", id)
				return e
			}
		}
		if e := pgx.BeginFunc(ctx, s.main, func(main pgx.Tx) error {
			if e := main.QueryRow(ctx, `SELECT w.balance_minor FROM wallets w JOIN users u ON u.id=w.user_id AND u.selected_wallet_id=w.id
 WHERE w.id=$1 AND w.user_id=$2 AND w.currency_id=$3 AND w.type='funds' FOR UPDATE OF w,u`, w.ID, w.User, w.Currency).Scan(&w.Balance); e != nil {
				return e
			}
			var cached string
			e := main.QueryRow(ctx, "SELECT result::text FROM game_receipts WHERE external_id=$1 AND wallet_id=$2 AND request::jsonb=$3::jsonb", external, w.ID, string(raw)).Scan(&cached)
			if e == nil {
				return json.Unmarshal([]byte(cached), &result)
			}
			if !errors.Is(e, pgx.ErrNoRows) {
				return e
			}
			e = pgx.BeginFunc(ctx, main, func(unit pgx.Tx) error {
				return w.applySlot(ctx, unit, p, id, amount, &result)
			})
			if errors.Is(e, ledger.ErrInsufficient) {
				// The posting savepoint rolled back. Commit the refusal and the
				// audit together even if the provider projection fails later.
				result = slotResult{Failure: "INSUFFICIENT_FUNDS"}
				result.Response, _ = json.Marshal(fields{"error_code": result.Failure, "error_description": slotInsufficientDescription})
				e = w.slotEvent(ctx, main, v, result, slotInsufficientDescription)
			}
			if e != nil {
				return e
			}
			data, e := json.Marshal(result)
			if e != nil {
				return e
			}
			_, e = main.Exec(ctx, `INSERT INTO game_receipts(external_id,wallet_id,request,result) VALUES($1,$2,$3::json,$4::json)`, external, w.ID, string(raw), string(data))
			return e
		}); e != nil {
			return e
		}
		if result.Failure != "" {
			_, e := tx.Exec(ctx, `UPDATE slotegrator_transactions SET status='failed',error_code=$2,error_description=$3,response_payload=$4::json,processed_at=now(),updated_at=now() WHERE id=$1`, id, result.Failure, slotInsufficientDescription, string(result.Response))
			return e
		}
		if result.FX != nil {
			fx, e := json.Marshal(result.FX)
			if e != nil {
				return e
			}
			if _, e = tx.Exec(ctx, `UPDATE slotegrator_transactions SET request_payload=jsonb_set(request_payload::jsonb,'{_fx}',$2::jsonb)::json WHERE id=$1`, id, string(fx)); e != nil {
				return e
			}
		}
		for i, item := range result.Items {
			orig := p.Items[i]
			encoded, _ := json.Marshal(orig)
			if _, e := tx.Exec(ctx, `INSERT INTO slotegrator_rollback_items(slotegrator_webhook_transaction_id,provider_transaction_id,action,transaction_type,raw_amount,amount_minor,ledger_entry_id,integrator_transaction_id,status,payload,processed_at,created_at,updated_at)
 VALUES($1,$2,$3,nullif($4,''),$5,$6,$7,$8,'processed',$9::json,now(),now(),now())`, id, orig["transaction_id"], orig["action"], orig["type"], orig["amount"], item.Amount, item.Entry, item.Integrator, string(encoded)); e != nil {
				return e
			}
		}
		if _, e := tx.Exec(ctx, `UPDATE slotegrator_transactions SET status='processed',response_payload=$2::json,ledger_entry_id=$3,integrator_transaction_id=$4,error_code=null,error_description=null,processed_at=now(),updated_at=now() WHERE id=$1`, id, string(result.Response), result.Entry, result.Integrator); e != nil {
			return e
		}
		_, e := tx.Exec(ctx, "INSERT INTO projection_jobs(transaction_id) VALUES($1) ON CONFLICT DO NOTHING", id)
		return e
	})
	if err == nil && action == "bet" && result.Failure == "" {
		// Only previously authenticated receipts for the same player and game.
		// A retry can resume an interrupted sweep even if the bet already settled.
		err = s.resolveSlotRefunds(ctx, w, v)
	}
	return result.Response, err
}

func (w slotWallet) slotEvent(ctx context.Context, tx pgx.Tx, v map[string]string, r slotResult, description string) error {
	details := fields{"action": v["action"], "provider_transaction_id": v["transaction_id"], "game_uuid": v["game_uuid"], "session_id": nil, "round_id": nil}
	for _, k := range []string{"session_id", "round_id"} {
		if v[k] != "" {
			details[k] = v[k]
		}
	}
	event := "slotegrator." + v["action"]
	if r.Failure == "" {
		details["ledger_entry_id"] = *r.Entry
		details["integrator_transaction_id"] = r.Integrator
		return recordAuthEvent(ctx, tx, event+".processed", w.User, "slotegrator_webhook", "slotegrator", nil, details)
	}
	details["description"] = description
	data, _ := json.Marshal(details)
	_, err := tx.Exec(ctx, `WITH audit AS (INSERT INTO events(event_id,event_type,user_id,timestamp,event_details,source,provider_name,error_code,created_at,updated_at)
 VALUES(gen_random_uuid(),$1,$2,now(),$3::json,'slotegrator_webhook','slotegrator',$4,now(),now()) RETURNING id)
 INSERT INTO event_deliveries(event_id,kind) SELECT id,kind FROM audit CROSS JOIN (VALUES ('broadcast'),('rules')) AS t(kind)`, event+".failed", w.User, string(data), r.Failure)
	return err
}
func (w slotWallet) applySlot(ctx context.Context, tx pgx.Tx, p slotForm, id int64, amount *int64, r *slotResult) error {
	v := p.Values
	action := v["action"]
	if e := w.rateFor(ctx, tx, v, r); e != nil {
		return e
	}
	post := func(op, external, kind string, n int64) (ledger.Result, error) {
		meta := fields{"provider": "slotegrator", "slotegrator_action": op, "external_tx_id": external, "game_uuid": v["game_uuid"], "round_id": v["round_id"], "session_id": v["session_id"]}
		if op == "refund" {
			meta["refund_bet_transaction_id"] = v["bet_transaction_id"]
		}
		for k, value := range r.FX {
			meta[k] = value
		}
		if op == "bet" || op == "win" {
			if r.FX != nil {
				var e error
				n, e = slotConvert(n, w.PayloadPrecision, w.Precision, r.FX["fx_rate"].(string))
				if e != nil {
					return ledger.Result{}, e
				}
			}
			r.Posted = n
		} else {
			n = r.Posted
		}
		res, e := ledger.Post(ctx, tx, ledger.Posting{WalletID: w.ID, UserID: w.User, CurrencyID: w.Currency, WalletType: "funds", Amount: n, Kind: kind, Scope: "game", Key: "slotegrator:" + op + ":" + external, Meta: meta}, recordLedger)
		if e != nil {
			return res, e
		}
		if res.Replay {
			return res, slotConflict
		}
		w.Balance = res.Balance
		return res, nil
	}
	// A refund and a rollback cannot both reverse the same source.
	reverse := func(source, op string, n int64) error {
		var pinned string
		e := tx.QueryRow(ctx, `UPDATE game_receipts SET reversed_by=$1 WHERE wallet_id=$2 AND external_id=$3 AND request->>'action'=$4 AND request->>'game_uuid'=$5 AND (request->>'amount')::numeric=$6::numeric AND upper(request->>'currency')=$7 AND coalesce(result->>'Failure','')='' AND reversed_by IS NULL RETURNING (result->>'Posted')::bigint,coalesce(result->'FX'->>'fx_rate','')`, v["transaction_id"], w.ID, source, op, v["game_uuid"], slotWallet{Precision: w.PayloadPrecision, Balance: n}.display().String(), w.Payload).Scan(&r.Posted, &pinned)
		if e != nil {
			return e
		}
		if r.FX != nil {
			r.FX["fx_rate"] = pinned
			r.FX["fx_pinned"] = true
		}
		if r.Posted <= 0 {
			return slotConflict
		}
		return nil
	}
	response := fields{}
	if action == "rollback" {
		ids := []string{}
		for _, item := range p.Items {
			op, source := item["action"], item["transaction_id"]
			n, _, e := paymentAmount(item["amount"], w.PayloadPrecision)
			if e != nil {
				return e
			}
			kind := "withdrawal"
			switch op {
			case "bet":
				kind = "deposit"
			case "win", "refund":
			default:
				return slotConflict
			}
			if e = reverse(source, op, n); e != nil {
				return e
			}
			res, e := post("rollback:"+op, source, kind, n)
			if e != nil {
				return e
			}
			name := "wallet-tx:" + strconv.FormatInt(res.TransactionID, 10)
			ids = append(ids, name)
			r.Items = append(r.Items, slotReversal{res.EntryID, name, n})
		}
		response["rollback_transactions"] = ids
		r.Integrator = fmt.Sprintf("slotegrator-rollback:%d", id)
	} else {
		kind := "deposit"
		if action == "bet" {
			kind = "withdrawal"
		}
		if action == "refund" {
			if e := reverse(v["bet_transaction_id"], "bet", *amount); e != nil {
				return e
			}
		}
		res, e := post(action, v["transaction_id"], kind, *amount)
		if e != nil {
			return e
		}
		r.Entry = &res.EntryID
		r.Integrator = "wallet-tx:" + strconv.FormatInt(res.TransactionID, 10)
		if e = w.slotEvent(ctx, tx, v, *r, ""); e != nil {
			return e
		}
	}
	balance, err := w.presented()
	if err != nil {
		return err
	}
	response["balance"] = balance
	response["transaction_id"] = r.Integrator
	data, e := json.Marshal(response)
	r.Response = data
	return e
}

func (s apiService) resolveSlotRefunds(ctx context.Context, w slotWallet, bet map[string]string) error {
	rows, err := s.slots.Query(ctx, `SELECT request_payload::text FROM slotegrator_transactions WHERE status='pending_resolution' AND action='refund'
 AND bet_transaction_id=$1 AND player_id=$2 AND currency_code=$3 AND game_uuid=$4 ORDER BY id LIMIT 100`, bet["transaction_id"], bet["player_id"], w.Payload, bet["game_uuid"])
	if err != nil {
		return err
	}
	requests, err := pgx.CollectRows(rows, pgx.RowTo[string])
	if err != nil {
		return err
	}
	for _, raw := range requests {
		var p slotForm
		if json.Unmarshal([]byte(raw), &p.Values) != nil || p.Values["action"] != "refund" || p.Values["bet_transaction_id"] != bet["transaction_id"] {
			return slotConflict
		}
		if _, err = s.settleSlot(ctx, p, w); err != nil && !errors.Is(err, pgx.ErrNoRows) && !errors.Is(err, slotConflict) {
			return err
		}
	}
	return nil
}
