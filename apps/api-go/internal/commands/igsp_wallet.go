package commands

import (
	"context"
	"crypto/sha256"
	"encoding/json"
	"errors"
	"fmt"
	"math/big"
	"net/http"
	"strconv"
	"time"

	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"
	"open-casino/api-go/internal/igsp"
	"open-casino/api-go/internal/ledger"
)

type nonceDB struct{ pool *pgxpool.Pool }

func (n nonceDB) Claim(ctx context.Context, tag, kid, nonce string, expires time.Time) error {
	res, err := n.pool.Exec(ctx, "INSERT INTO igsp_nonces VALUES($1,$2,$3,$4) ON CONFLICT DO NOTHING", tag, kid, nonce, expires)
	if err != nil {
		return err
	}
	if res.RowsAffected() != 1 {
		return igsp.ErrInvalid
	}
	return nil
}

func (s apiService) rgsWallet(w http.ResponseWriter, r *http.Request) {
	w.Header().Set("Cache-Control", "no-store")
	c := s.runtime.RGS
	if c == nil || r.Header.Get("Origin") != "" {
		w.WriteHeader(404)
		return
	}
	r.Body = http.MaxBytesReader(w, r.Body, 8192)
	err := c.Verify(r, nonceDB{s.main})
	if errors.Is(err, igsp.ErrInvalid) {
		w.WriteHeader(401)
		return
	}
	if err != nil {
		w.WriteHeader(503)
		return
	}
	q, n, ok := igsp.Parse(r.Body)
	if !ok {
		w.WriteHeader(400)
		return
	}
	var out igsp.Receipt
	err = pgx.BeginFunc(r.Context(), s.main, func(tx pgx.Tx) error {
		return rgsPosting(r.Context(), tx, c, q, n, &out)
	})
	switch {
	case errors.Is(err, igsp.ErrPeer):
		w.WriteHeader(409)
	case errors.Is(err, pgx.ErrNoRows):
		w.WriteHeader(403)
	case err != nil:
		w.WriteHeader(503)
	default:
		w.Header().Set("Content-Type", "application/json")
		json.NewEncoder(w).Encode(out)
	}
}

// Lock identities before checking the durable reply. Two distinct transaction
// IDs cannot both settle one round, even when they arrive on different replicas.
func rgsPosting(ctx context.Context, tx pgx.Tx, c *igsp.Client, q igsp.Request, n int64, out *igsp.Receipt) error {
	op := c.Operator
	raw, _ := json.Marshal(q)
	if q.Action != "balance" {
		if _, e := tx.Exec(ctx, `SELECT pg_advisory_xact_lock(7111,hashtext($1))`, op+":"+q.ID); e != nil {
			return e
		}
		var same bool
		var reply []byte
		err := tx.QueryRow(ctx, `SELECT request=$3::jsonb,response::text FROM igsp_receipts WHERE operator=$1 AND external_id=$2`, op, q.ID, string(raw)).Scan(&same, &reply)
		if err == nil {
			if !same {
				return igsp.ErrPeer
			}
			return json.Unmarshal(reply, out)
		}
		if !errors.Is(err, pgx.ErrNoRows) {
			return err
		}
		if _, e := tx.Exec(ctx, `SELECT pg_advisory_xact_lock(7112,hashtext($1))`, op+":"+q.Round); e != nil {
			return e
		}
	}
	var session, user, game, provider, wallet, currency, balance int64
	var enabled bool
	var fx gameFX
	var ratio, walletCode, rateSource string
	err := tx.QueryRow(ctx, `SELECT x.session_id,s.user_id,s.game_id,i.provider_id,w.id,w.currency_id,w.balance_minor,x.wallet_precision,x.wallet_per_game,wc.code,x.rate_source,
 x.expires>now() AND g.is_active AND p.is_active AND g.provider_id=i.provider_id AND p.slug='tsada-rgs'
 AND i.available AND wc.is_enabled AND cur.is_enabled AND i.card->'currencies' ? x.currency AND u.role='player' AND NOT (i.card->'restricted_countries' ? x.country)
 AND NOT EXISTS(SELECT FROM countries WHERE code=x.country AND is_restricted)
 AND EXISTS(SELECT FROM game_currency WHERE game_id=g.id AND currency_id=s.currency_id)
 FROM igsp_sessions x JOIN game_sessions s ON s.id=x.session_id
 JOIN igsp_players a ON a.external_id=x.player_id AND a.user_id=s.user_id AND a.operator=x.operator
 AND a.wallet_scope=CASE WHEN x.rate_source='identity' THEN 0 ELSE x.wallet_id END
 JOIN users u ON u.id=s.user_id JOIN igsp_games i ON i.operator=x.operator AND i.external_id=x.game AND i.game_id=s.game_id
 JOIN games g ON g.id=i.game_id JOIN providers p ON p.id=i.provider_id
 JOIN wallets w ON w.id=x.wallet_id AND w.user_id=s.user_id AND w.type='funds'
 JOIN currencies wc ON wc.id=w.currency_id AND wc.precision=x.wallet_precision AND (w.currency_id=s.currency_id OR x.rate_source<>'identity')
 JOIN currencies cur ON cur.id=s.currency_id AND cur.code=x.currency AND cur.precision=2
 WHERE x.operator=$1 AND x.external_id::text=$2 AND x.player_id::text=$3 AND x.game=$4 AND x.currency=$5
 AND s.status='success' AND s.session_type='real' AND x.session_ref IS NOT NULL FOR UPDATE OF w`, op, q.Session, q.Player, q.Game, q.Currency).
		Scan(&session, &user, &game, &provider, &wallet, &currency, &balance, &fx.precision, &ratio, &walletCode, &rateSource, &enabled)
	if err != nil {
		return err
	}
	if balance < 0 || (rateSource == "identity" && balance > igsp.MaxMinor) {
		return ledger.ErrOverflow
	}
	var valid bool
	fx.rate, valid = new(big.Rat).SetString(ratio)
	if !valid || fx.rate.Sign() <= 0 {
		return igsp.ErrPeer
	}
	shown, err := fx.balance(balance)
	if err != nil {
		return err
	}
	if q.Action == "balance" {
		if !enabled || !c.TestWallet {
			return pgx.ErrNoRows
		}
		*out = igsp.Receipt{Currency: q.Currency, Balance: igsp.Format(shown)}
		return nil
	}
	var betID, entryID *int64
	var posted int64
	var remainder string
	out.ID = q.ID
	if q.Action == "bet" {
		var exists bool
		if e := tx.QueryRow(ctx, `SELECT EXISTS(SELECT FROM igsp_receipts WHERE operator=$1 AND round_id=$2 AND action='bet')`, op, q.Round).Scan(&exists); e != nil {
			return e
		}
		if exists {
			return igsp.ErrPeer
		}
		if !enabled || !c.TestWallet {
			out.Reason = "SESSION_CLOSED"
		} else if n > shown {
			out.Reason = "INSUFFICIENT_FUNDS"
		} else if posted, err = fx.stake(n); err != nil || posted > balance {
			out.Reason = "INSUFFICIENT_FUNDS"
		} else if posted == 0 {
			out.Reason = "STAKE_TOO_SMALL"
		}
		if out.Reason != "" {
			out.Status = "rejected"
		} else {
			if e := tx.QueryRow(ctx, `INSERT INTO bets(player_id,provider_id,game_id,currency_id,session_id,bet_minor,started_at,last_transaction_at,created_at,updated_at,meta)
 VALUES($1,$2,$3,$4,$5,$6,now(),now(),now(),now(),json_build_object('round_id',$7::text)) RETURNING id`, user, provider, game, currency, session, posted, q.Round).Scan(&betID); e != nil {
				return e
			}
		}
	} else {
		// Credits remain deliverable after a pause or expiry. The exact accepted
		// debit, session, game, player and currency must still agree.
		var debit int64
		err = tx.QueryRow(ctx, `SELECT h.bet_id,h.amount_minor,b.bet_minor FROM igsp_receipts h JOIN bets b ON b.id=h.bet_id
 WHERE h.operator=$1 AND h.external_id=$2 AND h.session_id=$3 AND h.round_id=$4 AND h.action='bet'
 AND b.currency_id=$5 AND h.entry_id IS NOT NULL AND NOT b.is_closed FOR UPDATE OF b`, op, q.Bet, session, q.Round, currency).Scan(&betID, &debit, &posted)
		if errors.Is(err, pgx.ErrNoRows) || err == nil && q.Action == "refund" && debit != n {
			return igsp.ErrPeer
		}
		if err != nil {
			return err
		}
		if rateSource == "identity" && n > igsp.MaxMinor-balance {
			return ledger.ErrOverflow
		}
		// Refund the original debit exactly, even if the quote has expired.
		reason := "refund"
		if q.Action == "win" {
			reason = "win"
			posted, remainder, err = fx.win(ctx, tx, wallet, n)
			if err != nil {
				return err
			}
		}
		if _, err = tx.Exec(ctx, `UPDATE bets SET is_closed=true,status='closed',payout_minor=$2,close_reason=$3,last_transaction_at=now(),closed_at=now(),updated_at=now() WHERE id=$1`, *betID, posted, reason); err != nil {
			return err
		}
	}
	if out.Status == "rejected" {
		posted = 0
	}
	if out.Status != "rejected" && posted == 0 {
		// Fractional credit only. The receipt is the unique reference until a whole unit accrues.
		out.Status = "applied"
		out.Reference = "fraction-" + strconv.FormatInt(*betID, 10)
		out.Currency = q.Currency
		out.Balance = igsp.Format(shown)
	} else if out.Status != "rejected" {
		kind := "withdrawal"
		if q.Action != "bet" {
			kind = "deposit"
		}
		ref := "bet"
		result, e := ledger.Post(ctx, tx, ledger.Posting{UserID: user, WalletID: wallet, CurrencyID: currency, Amount: posted, WalletType: "funds", Kind: kind, Scope: "game",
			Key: fmt.Sprintf("igsp:%s:%x", op, sha256.Sum256([]byte(q.ID))), ReferenceType: &ref, ReferenceID: betID,
			Meta: map[string]any{"provider": rgsSlug, "external_tx_id": q.ID, "action": q.Action, "round_id": q.Round, "game_currency": q.Currency, "game_amount_minor": n, "wallet_per_game": ratio, "rate_source": rateSource}}, recordLedger)
		if e != nil {
			return e
		}
		if result.Replay {
			return igsp.ErrPeer
		}
		entryID = &result.EntryID
		out.Status = "applied"
		shown, err = fx.balance(result.Balance)
		if err != nil {
			return err
		}
		out.Balance = igsp.Format(shown)
		out.Currency = q.Currency
		out.Reference = strconv.FormatInt(result.TransactionID, 10)
	}
	resp, _ := json.Marshal(out)
	if _, err = tx.Exec(ctx, `INSERT INTO igsp_receipts(operator,external_id,session_id,round_id,action,original,amount_minor,request,response,bet_id,entry_id,wallet_amount_minor)
 VALUES($1,$2,$3,$4,$5,nullif($6,''),$7,$8::jsonb,$9::jsonb,$10,$11,$12)`, op, q.ID, session, q.Round, q.Action, q.Bet, n, string(raw), string(resp), betID, entryID, posted); err != nil {
		return err
	}
	details, _ := json.Marshal(fields{"game_id": game, "bet_id": betID, "amount_minor": n, "currency": q.Currency, "provider_transaction_id": q.ID, "round_id": q.Round, "reason": out.Reason, "wallet_currency": walletCode, "wallet_amount_minor": posted, "wallet_per_game": ratio, "rate_source": rateSource, "win_remainder_minor": remainder})
	_, err = tx.Exec(ctx, `WITH audit AS (INSERT INTO events(event_id,event_type,user_id,timestamp,event_details,source,provider_name,created_at,updated_at)
 VALUES(gen_random_uuid(),$1,$2,now(),$3::json,'igsp_wallet','tsada-rgs',now(),now()) RETURNING id)
 INSERT INTO event_deliveries(event_id,kind) SELECT id,kind FROM audit CROSS JOIN (VALUES('broadcast'),('rules')) AS t(kind)`, "igsp."+q.Action+"."+out.Status, user, string(details))
	return err
}

// ReconcileRGS claims a short lease before contacting the peer. Keep open or
// unavailable rounds pending. No wallet mutation is driven by history reads.
func ReconcileRGS(ctx context.Context, pool *pgxpool.Pool, c *igsp.Client) {
	tick := time.NewTicker(4 * time.Second)
	defer tick.Stop()
	for {
		select {
		case <-ctx.Done():
			return
		case <-tick.C:
		}
		_, _ = pool.Exec(ctx, "DELETE FROM igsp_nonces WHERE expires<now()-interval '1 minute'")
		for i := 0; i < 32; i++ {
			if !checkLoss(ctx, pool, c) {
				break
			}
		}
	}
}
func checkLoss(ctx context.Context, pool *pgxpool.Pool, c *igsp.Client) bool {
	var bet, amount int64
	var round, id, currency string
	err := pool.QueryRow(ctx, `WITH pending AS (
 SELECT r.id FROM igsp_receipts r JOIN bets b ON b.id=r.bet_id
 WHERE r.operator=$1 AND r.action='bet' AND r.entry_id IS NOT NULL AND NOT b.is_closed
 AND (r.checked_at IS NULL OR r.checked_at<now()-interval '30 seconds')
 ORDER BY r.checked_at NULLS FIRST,r.id LIMIT 1 FOR UPDATE OF r SKIP LOCKED)
 UPDATE igsp_receipts r SET checked_at=now() FROM pending WHERE pending.id=r.id
 RETURNING r.bet_id,r.amount_minor,r.round_id,r.external_id,r.request->>'currency'`, c.Operator).Scan(&bet, &amount, &round, &id, &currency)
	if err != nil {
		return false
	}
	if c.Lost(ctx, round, id, igsp.Format(amount), currency) {
		_, err = pool.Exec(ctx, `UPDATE bets SET is_closed=true,status='closed',close_reason='loss',closed_at=now(),updated_at=now() WHERE id=$1 AND NOT is_closed AND payout_minor=0`, bet)
	}
	return err == nil
}
