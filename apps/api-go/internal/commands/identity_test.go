package commands

import (
	"bytes"
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"
	"net/http/httptest"
	"open-casino/api-go/internal/dbjson"
	"open-casino/api-go/internal/ledger"
	"open-casino/api-go/internal/routeaudit"
	"os"
	"testing"
)

func TestIsolatedIdentity(t *testing.T) {
	if os.Getenv("CASINO_RUN_ACCEPTANCE") != "yes" {
		t.Skip("run scripts/test-go-runtime.sh")
	}
	const dsn = "postgres://casino_writer@go-postgres:5432/casino_main_test?sslmode=disable"
	if os.Getenv("CASINO_WRITE_DSN") != dsn || os.Getenv("CASINO_SLOTS_DATABASE") != "casino_slots_test" {
		t.Fatal("wrong test targets")
	}
	ctx := t.Context()
	cfg, err := pgxpool.ParseConfig(dsn)
	if err != nil {
		t.Fatal("invalid db config")
	}
	cfg.AfterConnect = dbjson.AfterConnect
	cfg.ConnConfig.DefaultQueryExecMode = pgx.QueryExecModeExec
	db, err := pgxpool.NewWithConfig(ctx, cfg)
	if err != nil {
		t.Fatal("db unavailable")
	}
	defer db.Close()
	var code string
	var mux routeaudit.Mux
	Register(&mux, db, nil, Options{SendCode: func(_ context.Context, _, _ string, b []byte, _ string) error { code = string(b); return nil }})
	type result struct {
		status int
		data   fields
	}
	request := func(method, path, token string, body fields) result {
		b, _ := json.Marshal(body)
		req := httptest.NewRequest(method, "/api/player/"+path, bytes.NewReader(b))
		req.Header.Set("CF-IPCountry", "DE")
		req.Header.Set("Content-Type", "application/json")
		req.Header.Set("Authorization", "Bearer "+token)
		w := httptest.NewRecorder()
		mux.ServeHTTP(w, req)
		var response struct{ Data fields }
		json.Unmarshal(w.Body.Bytes(), &response)
		return result{w.Code, response.Data}
	}
	if request("GET", "me", "1|old-installation", nil).status != 401 {
		t.Fatal("invalid token accepted")
	}
	if _, err := db.Exec(ctx, "INSERT INTO currencies(name,code,precision,is_enabled) VALUES('Game only','XGAME',2,true)"); err != nil {
		t.Fatal(err)
	}
	first := request("POST", "auth/start", "", fields{"identifier": "new@example.test", "intent": "register", "terms_accepted": true})
	if first.status != 200 || code == "" {
		t.Fatalf("challenge creation returned %d", first.status)
	}
	answers := make(chan result, 2)
	for range 2 {
		go func() {
			answers <- request("POST", "auth/verify", "", fields{"challenge_id": first.data["challenge_id"], "code": code})
		}()
	}
	a, b := <-answers, <-answers
	if b.status == 200 {
		a, b = b, a
	}
	if a.status != 200 || b.status != 422 {
		t.Fatalf("unexpected concurrent verification results %d %d", a.status, b.status)
	}
	token, _ := a.data["token"].(string)
	if len(token) != 43 || request("GET", "me", token, nil).status != 200 {
		t.Fatal("new player cannot sign in")
	}
	var selected string
	var gameWallets int
	err = db.QueryRow(ctx, `SELECT c.code,(SELECT count(*) FROM wallets w JOIN currencies x ON x.id=w.currency_id
 WHERE w.user_id=u.id AND x.code='XGAME') FROM users u JOIN wallets w ON u.selected_wallet_id=w.id
 JOIN currencies c ON c.id=w.currency_id WHERE u.email='new@example.test'`).Scan(&selected, &gameWallets)
	if err != nil || selected != "USDT" || gameWallets != 0 {
		t.Fatalf("registration wallets: default=%s game wallets=%d err=%v", selected, gameWallets, err)
	}
	var validTTL bool
	if err := db.QueryRow(ctx, "SELECT expires_at-created_at=interval '168 hours' FROM access_tokens WHERE user_id=(SELECT id FROM users WHERE email='new@example.test')").Scan(&validTTL); err != nil || !validTTL {
		t.Fatal("player token lifetime")
	}
	_, err = db.Exec(ctx, `UPDATE access_tokens SET expires_at=now()-interval '1 minute' WHERE user_id=(SELECT id FROM users WHERE email='new@example.test')`)
	if err != nil || request("GET", "me", token, nil).status != 401 {
		t.Fatal("expired token accepted")
	}

	var event int64
	err = db.QueryRow(ctx, `WITH b AS (
 INSERT INTO bonuses(code,name,type,status,currency_id,amount_minor,is_claimable,wagering_multiplier)
 SELECT 'offer','Offer','fixed','active',id,100,true,1 FROM currencies WHERE is_default RETURNING id),
 r AS (INSERT INTO rules(code,name,event_type,conditions_json,outcome_type,outcome_payload_json)
 SELECT 'offer','Offer','test.offer','{"id":"channel","type":"event_field","enabled":true,"negate":false,"params":{"field":"event_details.channel","operator":"in","value":["app"]}}','create_bonus_candidate',json_build_object('bonus_id',id) FROM b)
 INSERT INTO events(event_id,event_type,user_id,timestamp,event_details,source)
 SELECT gen_random_uuid(),'test.offer',id,now(),'{"channel":"app"}','test' FROM users WHERE email='new@example.test' RETURNING id`).Scan(&event)
	if err != nil {
		t.Fatal("bonus setup failed")
	}
	_, err = db.Exec(ctx, `WITH tags AS (INSERT INTO tags(code,name,is_active) VALUES ('live','Live',true),('off','Off',false) RETURNING id)
 INSERT INTO rule_tag_outcomes(rule_id,tag_id,operation) SELECT rules.id,tags.id,'assign' FROM rules CROSS JOIN tags WHERE rules.code='offer'`)
	if err != nil {
		t.Fatal(err)
	}
	_, err = db.Exec(ctx, `INSERT INTO rules(code,name,event_type,conditions_json,priority) VALUES('invalid','Invalid','test.offer','{}',0)`)
	if err != nil {
		t.Fatal(err)
	}
	_, err = db.Exec(ctx, `WITH r AS (
 INSERT INTO rules(code,name,event_type,conditions_json,priority,outcome_type,outcome_payload_json)
 SELECT 'broken','Broken',event_type,conditions_json,0,'create_bonus_candidate','{"bonus_id":9999999}' FROM rules WHERE code='offer' RETURNING id),
 t AS (INSERT INTO tags(code,name) VALUES ('rollback','Rollback') RETURNING id)
 INSERT INTO rule_tag_outcomes(rule_id,tag_id,operation) SELECT r.id,t.id,'assign' FROM r,t`)
	if err != nil {
		t.Fatal(err)
	}
	for range 2 {
		if err = pgx.BeginFunc(ctx, db, func(tx pgx.Tx) error { return DeliverRules(ctx, tx, event) }); err != nil {
			t.Fatal("bonus delivery failed")
		}
	}
	var count int
	if err = db.QueryRow(ctx, "SELECT count(*) FROM user_bonuses WHERE source_type='rule' AND status='offered'").Scan(&count); err != nil || count != 1 {
		t.Fatal("incorrect bonus count")
	}

	var applied, failed, invalid, assigned int
	err = db.QueryRow(ctx, `SELECT sum((context_json#>>'{tag_outcomes,applied_count}')::int),
 sum((context_json#>>'{tag_outcomes,failed_count}')::int),count(*) FILTER(WHERE status='failed'),
 (SELECT count(*) FROM user_tags WHERE removed_at IS NULL AND user_id=(SELECT user_id FROM events WHERE id=$1))
 FROM rule_executions WHERE event_id=$1`, event).Scan(&applied, &failed, &invalid, &assigned)
	if err != nil || applied != 2 || failed != 1 || invalid != 2 || assigned != 1 {
		t.Fatalf("rule results %d %d %d %d %v", applied, failed, invalid, assigned, err)
	}
	t.Run("favorite rollback and history", func(t *testing.T) { checkFavoriteRollback(t, db) })
	t.Run("sandbox", func(t *testing.T) { checkSandbox(t, db) })
	t.Run("posting", func(t *testing.T) { checkPosting(t, db) })
}
func checkPosting(t *testing.T, db *pgxpool.Pool) {
	ctx := t.Context()
	p := ledger.Posting{WalletType: "funds", Kind: "deposit", Scope: "cash", Amount: 137, Key: "synthetic-deposit"}
	err := db.QueryRow(ctx, `SELECT id FROM users WHERE email='new@example.test'`).Scan(&p.UserID)
	if err != nil {
		t.Fatal(err)
	}
	err = db.QueryRow(ctx, `SELECT id FROM currencies WHERE is_default`).Scan(&p.CurrencyID)
	if err != nil {
		t.Fatal(err)
	}
	_, err = db.Exec(ctx, `INSERT INTO wallets(user_id,currency_id,type) VALUES ($1,$2,'funds') ON CONFLICT DO NOTHING`, p.UserID, p.CurrencyID)
	if err != nil {
		t.Fatal(err)
	}
	err = db.QueryRow(ctx, `SELECT id FROM wallets WHERE user_id=$1 AND currency_id=$2 AND type='funds'`, p.UserID, p.CurrencyID).Scan(&p.WalletID)
	if err != nil {
		t.Fatal(err)
	}
	type response struct {
		ledger.Result
		err error
	}
	post := func(p ledger.Posting, record ledger.Recorder) (r response) {
		r.err = pgx.BeginFunc(ctx, db, func(tx pgx.Tx) error { var err error; r.Result, err = ledger.Post(ctx, tx, p, record); return err })
		return
	}
	answers := make(chan response, 4)
	for range 4 {
		go func() { answers <- post(p, recordLedger) }()
	}
	var id int64
	originals := 0
	for range 4 {
		r := <-answers
		if r.err != nil || r.Balance != 137 || r.EntryID <= 0 || r.TransactionID <= 0 || id != 0 && id != r.TransactionID {
			t.Fatalf("concurrent posting %+v", r)
		}
		id = r.TransactionID
		if !r.Replay {
			originals++
		}
	}
	if originals != 1 {
		t.Fatal("duplicate posting")
	}
	other := p
	other.UserID++
	if !errors.Is(post(other, recordLedger).err, ledger.ErrMissing) {
		t.Fatal("wrong owner")
	}
	p.Kind = "withdrawal"
	p.Amount = 138
	if !errors.Is(post(p, recordLedger).err, ledger.ErrInsufficient) {
		t.Fatal("overdraft")
	}
	p.Amount = 5
	abort := errors.New("audit unavailable")
	if !errors.Is(post(p, func(context.Context, pgx.Tx, ledger.Posting, ledger.Result, string) error { return abort }).err, abort) {
		t.Fatal("audit error lost")
	}
	if r := post(p, recordLedger); r.err != nil || r.Balance != 132 || r.Replay {
		t.Fatalf("audit rollback %+v", r)
	}
	var bal, entries, events, deliveries int
	err = db.QueryRow(ctx, `SELECT balance_minor,
 (SELECT count(*) FROM ledger_entries WHERE wallet_id=$1),
 (SELECT count(*) FROM events WHERE event_type='ledger.entry.created' AND event_details->>'wallet_id'=$1::bigint::text),
 (SELECT count(*) FROM event_deliveries d JOIN events e ON d.event_id=e.id WHERE e.event_type='ledger.entry.created' AND e.event_details->>'wallet_id'=$1::bigint::text)
 FROM wallets WHERE id=$1`, p.WalletID).Scan(&bal, &entries, &events, &deliveries)
	if err != nil || bal != 132 || entries != 2 || events != 2 || deliveries != 4 {
		t.Fatalf("ledger %d %d %d %d %v", bal, entries, events, deliveries, err)
	}
}

func checkSandbox(t *testing.T, db *pgxpool.Pool) {
	ctx := t.Context()
	// Exercise the posting path in a transaction that never reaches other fixtures.
	tx, err := db.Begin(ctx)
	if err != nil {
		t.Fatal(err)
	}
	defer tx.Rollback(ctx)
	var user, cur, route int64
	err = tx.QueryRow(ctx, `WITH p AS (UPDATE providers SET is_active=true WHERE slug='dummy' RETURNING id),
 c AS (SELECT id FROM currencies WHERE code='BTC'),
 u AS (SELECT id FROM users WHERE email='new@example.test'),
 w AS (INSERT INTO wallets(user_id,currency_id,type) SELECT u.id,c.id,'funds' FROM u,c ON CONFLICT DO NOTHING),
 r AS (INSERT INTO provider_currency_routes(provider_id,currency_id,provider_currency_code,network_code) SELECT p.id,c.id,'BTC','TEST' FROM p,c RETURNING id)
 SELECT u.id,c.id,r.id FROM u,c,r`).Scan(&user, &cur, &route)
	if err != nil {
		t.Fatal(err)
	}
	in := fields{"idempotency_key": "test-deposit", "currency_id": fmt.Sprint(cur), "amount": "0.00000001", "meta": map[string]any{"provider_currency_route_id": fmt.Sprint(route)}}
	run := func(o Options) (emailResult, error) {
		return paymentCommand(false)(context.WithValue(ctx, deliveryContext{}, &o), tx, user, 0, in)
	}
	for _, o := range []Options{{}, {SandboxDeposits: true, Withdrawals: true}, {SandboxDeposits: true, SlotURL: "https://example.test"}} {
		if _, err := run(o); err == nil {
			t.Fatal("unisolated deposit accepted")
		}
	}
	for _, want := range []int{201, 200} {
		out, err := run(Options{SandboxDeposits: true})
		if err != nil || out.status != want {
			t.Fatalf("deposit expected %d got %d %v", want, out.status, err)
		}
	}
	in["amount"] = "0.02"
	if _, err = run(Options{SandboxDeposits: true}); err == nil {
		t.Fatal("changed replay accepted")
	}
	var bal int64
	if err = tx.QueryRow(ctx, "SELECT balance_minor FROM wallets WHERE user_id=$1 AND currency_id=$2 AND type='funds'", user, cur).Scan(&bal); err != nil || bal != 1 {
		t.Fatalf("balance %d %v", bal, err)
	}
}

func checkFavoriteRollback(t *testing.T, db *pgxpool.Pool) {
	ctx := t.Context()
	tx, err := db.Begin(ctx)
	if err != nil {
		t.Fatal(err)
	}
	defer tx.Rollback(ctx)
	var user, game int64
	if err := tx.QueryRow(ctx, `WITH p AS (INSERT INTO publishers(name,slug) VALUES('Fixture','favorite-fixture') RETURNING id),
 g AS (INSERT INTO games(name,slug,publisher_id) SELECT 'Game','favorite-game',id FROM p RETURNING id),
 u AS (INSERT INTO users(role) VALUES('player') RETURNING id)
 SELECT u.id,g.id FROM u,g`).Scan(&user, &game); err != nil {
		t.Fatal(err)
	}
	abort := errors.New("abort favorite")
	err = pgx.BeginFunc(ctx, tx, func(inner pgx.Tx) error {
		s := apiService{runtime: &Options{}}
		if err := s.setFavorite(ctx, inner, user, game, true, "game_details", "DE"); err != nil {
			return err
		}
		if _, err := inner.Exec(ctx, `INSERT INTO events(event_id,event_type,user_id,timestamp,source)
 VALUES(gen_random_uuid(),'favorites.viewed',$1,now(),'favorites_ui'),
 (gen_random_uuid(),'favorites.see_all.clicked',$1,now(),'favorites_ui')`, user); err != nil {
			return err
		}
		for _, kind := range []string{"", "game.favorite.added", "favorites.viewed"} {
			history, err := eventHistory(ctx, inner, user, kind, 3600, "")
			if err != nil || history.Sign() != 0 {
				t.Fatalf("favorite counted as rule activity: %v", err)
			}
		}
		return abort
	})
	if !errors.Is(err, abort) {
		t.Fatal(err)
	}
	var clean bool
	if err := tx.QueryRow(ctx, `SELECT NOT EXISTS(SELECT FROM player_game_favorites WHERE user_id=$1)
 AND NOT EXISTS(SELECT FROM events WHERE user_id=$1)`, user).Scan(&clean); err != nil || !clean {
		t.Fatalf("bookmark or event survived rollback: %v", err)
	}
}
