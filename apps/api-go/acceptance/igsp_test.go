package acceptance

import (
	"bytes"
	"context"
	"crypto/rand"
	"encoding/json"
	"fmt"
	"net/http"
	"net/http/httptest"
	"sync"
	"testing"
	"time"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/commands"
	"open-casino/api-go/internal/igsp"
	"open-casino/api-go/internal/ledger"
	"open-casino/api-go/internal/readapi"
)

type testNonce struct{}

func (testNonce) Claim(context.Context, string, string, string, time.Time) error { return nil }

func (original *suite) testRGS(t *testing.T) {
	ctx := t.Context()
	s := suite{db: original.db}
	op := "test-casino"
	makeProfile := func(direction string) igsp.Profile {
		k := make([]byte, 64)
		rand.Read(k)
		return igsp.Profile{Tag: "sandbox." + op + "." + direction, Keys: map[string][]byte{"key": k}}
	}
	inbound, outbound := makeProfile("launch"), makeProfile("wallet")
	const api = "https://games.example.test"
	const lobby = "https://casino.example.test/"
	const player = "https://play.example.test"
	launches := make(chan map[string]any, 4)
	provider := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.Header.Get("X-Operator-ID") != op || inbound.Verify(r, testNonce{}) != nil {
			t.Error("bad launch signature")
			w.WriteHeader(401)
			return
		}
		switch r.URL.Path {
		case "/igsp/v1/providers", "/igsp/v1/games":
			card := object{"id": "studio", "name": "Cats", "status": "active", "currencies": []string{"USD"}}
			if r.URL.Path == "/igsp/v1/games" {
				card = object{"id": "game", "name": "Cats test", "provider_id": "studio", "status": "active", "currencies": []string{"USD"}, "has_demo": true, "has_bonus_buy": true, "rtp": "1.00000000", "categories": []string{"slots"}, "thumbnail": api + "/covers/test", "restricted_countries": []string{"US"}, "devices": []string{"desktop"}}
			}
			json.NewEncoder(w).Encode(object{"data": []object{card}, "cursor": object{"next": nil}, "meta": object{"has_more": false, "returned": 1, "as_of": time.Now()}})
		case "/igsp/v1/sessions":
			var in map[string]any
			if json.NewDecoder(r.Body).Decode(&in) != nil || r.Header.Get("Idempotency-Key") == "" || in["lobby_url"] != lobby || in["game_id"] != "game" || in["currency"] != "USD" {
				t.Error("bad launch payload")
				w.WriteHeader(400)
				return
			}
			launches <- in
			w.WriteHeader(201)
			json.NewEncoder(w).Encode(object{"url": api + "/launch/synthetic", "session_ref": rand.Text(), "expires_in": 60, "presentation": "iframe"})
		case "/igsp/v1/rounds/104":
			json.NewEncoder(w).Encode(object{"round_id": "104", "status": "CLOSED", "transactions": []object{{"action": "bet", "transaction_id": "loss", "status": "applied", "currency": "USD", "amount": "0.50"}}})
		default:
			w.WriteHeader(404)
		}
	}))
	defer provider.Close()
	c, e := igsp.New(igsp.Config{Operator: op, KeyID: "key", LaunchKey: inbound.Keys["key"], WalletKey: outbound.Keys["key"], Endpoint: provider.URL, API: api, Player: player, Lobby: lobby, TestWallet: true}, provider.Client().Transport)
	if e != nil {
		t.Fatal(e)
	}
	commands.Register(&s.m, s.db, contractDB(t, "writer", "slots"), commands.Options{RGS: c})
	readapi.RegisterWithProviders(&s.m, contractDB(t, "reader", "main"), nil, nil, op, true)
	var user, admin, wallet, currency, game int64
	row := func(query string, args ...any) int64 {
		t.Helper()
		var id int64
		if e := s.db.QueryRow(ctx, query, args...).Scan(&id); e != nil {
			t.Fatal(e)
		}
		return id
	}
	user = row("INSERT INTO users(role,email_verified_at) VALUES('player',now()) RETURNING id")
	admin = row("INSERT INTO users(role,email_verified_at) VALUES('admin',now()) RETURNING id")
	s.admin = s.extraSession(t, admin)
	s.player = s.extraSession(t, user)
	currency = row(`INSERT INTO currencies(name,code,precision,is_enabled) VALUES('US Dollar','USD',2,true) ON CONFLICT(code) DO UPDATE SET is_enabled=true,precision=2 RETURNING id`)
	wallet = row("INSERT INTO wallets(user_id,currency_id,type) VALUES($1,$2,'funds') RETURNING id", user, currency)
	e = pgx.BeginFunc(ctx, s.db, func(tx pgx.Tx) error {
		_, err := ledger.Post(ctx, tx, ledger.Posting{UserID: user, WalletID: wallet, CurrencyID: currency, Amount: 1000, Kind: "deposit", Scope: "cash", WalletType: "funds", Key: "synthetic-funding"}, func(context.Context, pgx.Tx, ledger.Posting, ledger.Result, string) error { return nil })
		return err
	})
	if e != nil {
		t.Fatal(e)
	}
	const path = "/api/admin/providers/tsada-rgs/"
	s.request(t, "POST", path+"sync", s.player, nil, 403)
	s.request(t, "POST", path+"test", s.admin, nil, 200)
	s.request(t, "POST", path+"sync", s.admin, nil, 200)
	game = row("SELECT game_id FROM igsp_games WHERE external_id='game'")
	publish := object{"game_ids": []int64{game}}
	in := object{"game_id": game, "currency_id": currency, "session_type": "demo", "return_url": "https://untrusted.invalid/"}
	s.request(t, "POST", "/api/public/sessions", "", in, 404)
	s.request(t, "POST", path+"publish", s.admin, publish, 200)
	s.request(t, "POST", path+"sync", s.admin, nil, 200)
	modes := s.request(t, "GET", "/api/public/games/rgs-test-casino-game", "", nil, 200)["data"].(object)["rgs"].(object)
	if modes["test_wallet"] != true || modes["has_demo"] != true || modes["has_bonus_buy"] != true || modes["rtp"] != "1.00000000" {
		t.Fatal("missing game modes")
	}
	s.request(t, "POST", "/api/public/sessions", "", in, 201)
	if d := <-launches; d["is_demo"] != true || d["player_id"] != nil {
		t.Fatal("demo identity leaked")
	}
	favorite := fmt.Sprintf("/api/player/favorites/%d", game)
	s.request(t, "PUT", favorite, s.player, nil, 200)
	s.exec(t, `UPDATE igsp_games SET available=false WHERE game_id=$1`, game)
	s.request(t, "PUT", favorite, s.player, nil, 404)
	if len(s.request(t, "GET", "/api/player/favorites", s.player, nil, 200)["data"].([]any)) != 0 {
		t.Fatal("paused game surfaced")
	}
	s.exec(t, `UPDATE igsp_games SET available=true WHERE game_id=$1`, game)
	in["entry_point"] = "lobby_favorites"
	in["session_type"] = "real"
	out := s.request(t, "POST", "/api/player/sessions", s.player, in, 201)["data"].(object)
	if out["player_origin"] != player || out["presentation"] != "iframe" {
		t.Fatal("invalid player origin")
	}
	if row(`SELECT count(*) FROM events WHERE user_id=$1 AND event_type='game.launch.success'
 AND event_details->>'is_favorite'='true' AND event_details->>'entry_point'='lobby_favorites'`, user) != 1 {
		t.Fatal("wrong favorite launch attribution")
	}
	real := <-launches
	if real["country"] != "DE" || real["is_demo"] != false || real["email"] != nil {
		t.Fatal("bad player binding")
	}
	if row("SELECT count(*) FROM game_sessions WHERE game_id=$1 AND redirect_url<>''", game) != 0 {
		t.Fatal("stored launch URL")
	}
	base := igsp.Request{Player: real["player_id"].(string), Session: real["session_id"].(string), Action: "balance", Game: "game", Currency: "USD"}
	call := func(q igsp.Request, code int) igsp.Receipt {
		raw, _ := json.Marshal(q)
		req := httptest.NewRequest("POST", "https://casino.example.test/igsp/v1/wallet", bytes.NewReader(raw))
		req.Header.Set("X-Operator-ID", op)
		req.Header.Set("Content-Type", "application/json")
		if err := outbound.Sign(req, "key"); err != nil {
			t.Error(err)
			return igsp.Receipt{}
		}
		w := httptest.NewRecorder()
		s.m.ServeHTTP(w, req)
		if w.Code != code {
			t.Errorf("%s %s got %d expected %d", q.Action, q.ID, w.Code, code)
		}
		var r igsp.Receipt
		json.Unmarshal(w.Body.Bytes(), &r)
		return r
	}
	if call(base, 200).Balance != "10.00" {
		t.Fatal("initial balance")
	}
	raw, _ := json.Marshal(base)
	replay := httptest.NewRequest("POST", "https://casino.example.test/igsp/v1/wallet", bytes.NewReader(raw))
	replay.Header.Set("X-Operator-ID", op)
	replay.Header.Set("Content-Type", "application/json")
	if err := outbound.Sign(replay, "key"); err != nil {
		t.Fatal(err)
	}
	for _, expected := range []int{200, 401} {
		req := httptest.NewRequest("POST", "https://casino.example.test/igsp/v1/wallet", bytes.NewReader(raw))
		req.Header = replay.Header.Clone()
		w := httptest.NewRecorder()
		s.m.ServeHTTP(w, req)
		if w.Code != expected {
			t.Fatalf("signature replay: got %d expected %d", w.Code, expected)
		}
	}
	bad := base
	bad.Player = rand.Text()
	call(bad, 403)
	debit := base
	debit.ID = "debit"
	debit.Round = "101"
	debit.Action = "bet"
	debit.Type = "bet"
	debit.Amount = "4.00"
	var wg sync.WaitGroup
	for i := 0; i < 6; i++ {
		wg.Add(1)
		go func() {
			defer wg.Done()
			if call(debit, 200).Balance != "6.00" {
				t.Error("duplicate debit")
			}
		}()
	}
	wg.Wait()
	bad = debit
	bad.Amount = "3.00"
	call(bad, 409)
	refused := debit
	refused.ID = "refused"
	refused.Round = "102"
	refused.Amount = "8.00"
	decline := call(refused, 200)
	if decline.Reason != "INSUFFICIENT_FUNDS" {
		t.Fatal("missing refusal")
	}
	win := debit
	win.Bet = debit.ID
	win.Action = "win"
	win.Type = "win"
	win.ID = "win"
	win.Amount = "5.00"
	s.request(t, "POST", path+"pause", s.admin, publish, 200)
	s.request(t, "POST", path+"sync", s.admin, nil, 200)
	s.request(t, "POST", "/api/player/sessions", s.player, in, 404)
	s.request(t, "POST", "/api/admin/catalog/clear", s.admin, object{"confirm": true}, 409)
	if call(win, 200).Balance != "11.00" || call(win, 200).Balance != "11.00" {
		t.Fatal("win after pause")
	}
	if call(refused, 200) != decline {
		t.Fatal("refusal changed")
	}
	refund := debit
	refund.Action = "refund"
	refund.Bet = debit.ID
	refund.ID = "rollback"
	call(refund, 409)
	s.request(t, "POST", path+"publish", s.admin, publish, 200)
	debit.ID = "second"
	debit.Round = "103"
	call(debit, 200)
	refund.Round = "103"
	refund.Bet = "second"
	refund.ID = "reverse"
	if call(refund, 200).Balance != "11.00" {
		t.Fatal("refund")
	}
	debit.ID = "loss"
	debit.Round = "104"
	debit.Amount = "0.50"
	call(debit, 200)
	worker, cancel := context.WithCancel(ctx)
	defer cancel()
	go commands.ReconcileRGS(worker, s.db, c)
	for i := 0; i < 70 && row("SELECT count(*) FROM bets WHERE player_id=$1 AND is_closed", user) != 3; i++ {
		time.Sleep(100 * time.Millisecond)
	}
	if row("SELECT count(*) FROM bets WHERE player_id=$1 AND is_closed", user) != 3 || row("SELECT balance_minor FROM wallets WHERE id=$1", wallet) != 1050 {
		t.Fatal("settlement mismatch")
	}
	id := row("SELECT bet_id FROM igsp_receipts WHERE external_id='win'")
	detail := s.request(t, "GET", fmt.Sprintf("/api/player/bets/%d", id), s.player, nil, 200)
	if len(detail["transactions"].([]any)) != 2 {
		t.Fatal("missing history")
	}
}
