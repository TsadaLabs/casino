package acceptance

import (
	"context"
	"crypto/hmac"
	"crypto/rand"
	"crypto/sha1"
	"encoding/hex"
	"encoding/json"
	"github.com/jackc/pgx/v5"
	"net/http"
	"net/url"
	"os"
	"strconv"
	"strings"
	"testing"
	"time"
)

func TestSignedGameReceipts(t *testing.T) {
	isolated(t)
	ctx, cancel := context.WithTimeout(t.Context(), 30*time.Second)
	defer cancel()
	db, err := pgx.Connect(ctx, os.Getenv("CASINO_WRITE_DSN"))
	if err != nil {
		t.Fatal("writer unavailable")
	}
	defer db.Close(ctx)
	var player string
	if err = db.QueryRow(ctx, `UPDATE users u SET selected_wallet_id=w.id FROM wallets w WHERE w.user_id=u.id AND w.type='funds' AND u.email='wallet@example.test' RETURNING u.id::text`).Scan(&player); err != nil {
		t.Fatal("player setup")
	}
	deliver := func(action, amount string, ok bool) string {
		t.Helper()
		v := url.Values{"action": {action}, "type": {action}, "amount": {amount}, "transaction_id": {"local-" + action}, "round_id": {"one"}, "player_id": {player}, "currency": {"BTC"}, "game_uuid": {"test-game"}}
		if action == "win" {
			v.Set("finished", "1")
			v.Set("bet_transaction_id", "local-bet")
		}
		r, _ := http.NewRequestWithContext(ctx, "POST", "http://go-api:8080/api/hooks/slotegrator", strings.NewReader(v.Encode()))
		r.Header.Set("Content-Type", "application/x-www-form-urlencoded")
		var nonce [16]byte
		rand.Read(nonce[:])
		for k, value := range map[string]string{"X-Merchant-Id": "local", "X-Timestamp": strconv.FormatInt(time.Now().Unix(), 10), "X-Nonce": hex.EncodeToString(nonce[:])} {
			r.Header.Set(k, value)
			v.Set(k, value)
		}
		mac := hmac.New(sha1.New, []byte(os.Getenv("CASINO_SLOT_KEY")))
		mac.Write([]byte(v.Encode()))
		r.Header.Set("X-Sign", hex.EncodeToString(mac.Sum(nil)))
		res, e := http.DefaultClient.Do(r)
		if e != nil {
			t.Fatal("provider transport")
		}
		defer res.Body.Close()
		var reply struct {
			ID    string `json:"transaction_id"`
			Error string `json:"error_code"`
		}
		if res.StatusCode != 200 || json.NewDecoder(res.Body).Decode(&reply) != nil || (reply.ID != "") != ok || (!ok && reply.Error == "") {
			t.Fatal("unexpected signed receipt response")
		}
		return reply.ID
	}
	for _, action := range []string{"bet", "win"} {
		if deliver(action, "0.01", true) != deliver(action, "0.01", true) {
			t.Fatal("replay returned different posting")
		}
		for {
			var ok bool
			err = db.QueryRow(ctx, `SELECT count(*)=1 FROM bets b JOIN rank_xp_entries x ON b.id=x.bet_id WHERE b.is_closed=$1 AND b.bet_minor=1000000 AND x.awarded_wager_minor=b.bet_minor`, action == "win").Scan(&ok)
			if err != nil {
				t.Fatal("cannot read projections")
			}
			if ok {
				break
			}
			select {
			case <-ctx.Done():
				t.Fatalf("%s projection incomplete", action)
			case <-time.After(100 * time.Millisecond):
			}
		}
	}
	deliver("bet", "0.02", false)
	var same bool
	if db.QueryRow(ctx, `SELECT (SELECT count(*) FROM game_receipts)=2 AND (SELECT count(*) FROM game_bet_links)=2 AND (SELECT count(*) FROM rank_xp_entries)=1`).Scan(&same) != nil || !same {
		t.Fatal("game replay produced extra effects")
	}
}
