package commands

import (
	"bytes"
	"context"
	"encoding/json"
	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"
	"net/http/httptest"
	"open-casino/api-go/internal/dbjson"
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
	Register(&mux, db, nil, Options{SendCode: func(_ context.Context, _, _ string, b []byte) error { code = string(b); return nil }})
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
	if token == "" || request("GET", "me", token, nil).status != 200 {
		t.Fatal("new player cannot sign in")
	}
	_, err = db.Exec(ctx, `UPDATE personal_access_tokens SET expires_at=now()-interval '1 minute' WHERE tokenable_id=(SELECT id FROM users WHERE email='new@example.test')`)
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
	for range 2 {
		if err = pgx.BeginFunc(ctx, db, func(tx pgx.Tx) error { return DeliverRules(ctx, tx, event) }); err != nil {
			t.Fatal("bonus delivery failed")
		}
	}
	var count int
	if err = db.QueryRow(ctx, "SELECT count(*) FROM user_bonuses WHERE source_type='rule' AND status='offered'").Scan(&count); err != nil || count != 1 {
		t.Fatal("incorrect bonus count")
	}
}
