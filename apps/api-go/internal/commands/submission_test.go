package commands

import (
	"context"
	"errors"
	"os"
	"strconv"
	"strings"
	"sync/atomic"
	"testing"

	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"
	"open-casino/api-go/internal/dbjson"
	"open-casino/api-go/internal/ledger"
)

func TestIsolatedPayout(t *testing.T) {
	if os.Getenv("CASINO_RUN_ACCEPTANCE") != "yes" {
		t.Skip("run scripts/test-go-runtime.sh")
	}
	const dsn = "postgres://casino_writer@go-postgres:5432/casino_main_test?sslmode=disable"
	if os.Getenv("CASINO_WRITE_DSN") != dsn || os.Getenv("CASINO_SLOTS_DATABASE") != "casino_slots_test" {
		t.Fatal("wrong test targets")
	}
	ctx := t.Context()
	check := func(err error) {
		t.Helper()
		if err != nil {
			t.Fatal(err)
		}
	}
	cfg, err := pgxpool.ParseConfig(dsn)
	check(err)
	cfg.AfterConnect = dbjson.AfterConnect
	cfg.ConnConfig.DefaultQueryExecMode = pgx.QueryExecModeExec
	db, err := pgxpool.NewWithConfig(ctx, cfg)
	check(err)
	defer db.Close()
	var user, wallet, cur, target, route, provider int64
	check(pgx.BeginFunc(ctx, db, func(tx pgx.Tx) error {
		for _, step := range []struct {
			out  *int64
			sql  string
			args []any
		}{
			{&user, "INSERT INTO users(email,role) VALUES ('wallet@example.test','player') RETURNING id", nil},
			{&cur, "SELECT id FROM currencies WHERE code='BTC'", nil},
			{&target, "SELECT id FROM currencies WHERE is_default", nil},
			{&wallet, "INSERT INTO wallets(user_id,currency_id) VALUES ($1,$2) RETURNING id", []any{&user, &cur}},
			{&provider, "INSERT INTO providers(name,slug,type,is_active) VALUES ('Local','cpay','payment',true) RETURNING id", nil},
			{&route, "INSERT INTO provider_currency_routes(provider_id,currency_id,provider_currency_code,network_code,cpay_currency_id) VALUES($1,$2,'BTC','BTC','local') RETURNING id", []any{&provider, &cur}},
		} {
			if err := tx.QueryRow(ctx, step.sql, step.args...).Scan(step.out); err != nil {
				return err
			}
		}
		_, err := ledger.Post(ctx, tx, ledger.Posting{WalletID: wallet, CurrencyID: cur, UserID: user, Amount: 100000000, WalletType: "funds", Scope: "cash", Kind: "deposit", Key: "seed", Meta: fields{}}, recordLedger)
		return err
	}))
	exec := func(sql string, args ...any) { t.Helper(); _, err := db.Exec(ctx, sql, args...); check(err) }
	decision := func(currency, amount int64, p int, want bool, reason string) {
		t.Helper()
		check(pgx.BeginFunc(ctx, db, func(tx pgx.Tx) error {
			got, info, err := withdrawalApproval(ctx, tx, currency, amount, p)
			if err == nil && (got != want || info["reason"] != reason) {
				return errors.New("approval mismatch for " + reason)
			}
			return err
		}))
	}
	decision(cur, 1, 8, false, "disabled")
	exec(`UPDATE settings SET payload=CASE WHEN name='manual_approval_enabled' THEN 'true'::json ELSE '50000'::json END WHERE "group"='withdrawal'`)
	decision(cur, 1, 8, true, "missing_rate")
	decision(target, 50000, 2, true, "threshold_reached")
	exec(`INSERT INTO exchange_rates(base_currency_id,quote_currency_id,rate,fetched_at) VALUES($1,$2,'0.0001',now()-interval '2 years')`, target, cur)
	decision(cur, 1000000, 8, false, "below_threshold")
	exec(`INSERT INTO exchange_rates(base_currency_id,quote_currency_id,rate,fetched_at) VALUES($1,$2,20000,now()-interval '3 years'),($1,$2,40000,now()-interval '3 years'),($1,$2,90000,now()+interval '1 day')`, cur, target)
	decision(cur, 1250000, 8, true, "threshold_reached")
	decision(cur, 1249999, 8, false, "below_threshold")
	request := func(key string, replay bool) int64 {
		t.Helper()
		var id int64
		check(pgx.BeginFunc(ctx, db, func(tx pgx.Tx) error {
			configured := context.WithValue(ctx, deliveryContext{}, &Options{Withdrawals: true, PaymentKey: strings.Repeat("x", 32)})
			out, err := paymentCommand(true)(configured, tx, user, 0, fields{"idempotency_key": key, "wallet_id": strconv.FormatInt(wallet, 10), "amount": "0.01", "meta": map[string]any{"to": "local", "provider_currency_route_id": strconv.FormatInt(route, 10)}})
			if err != nil {
				return err
			}
			d := out.body["data"].(fields)
			if d["approval_required"] != false || d["idempotent_replay"] != replay {
				return errors.New("approval changed")
			}
			id = d["withdrawal_request_id"].(int64)
			return nil
		}))
		return id
	}
	var calls atomic.Int32
	for i, state := range []string{"no_response", "rejected", "processing", "confirmed", "processing"} {
		key := "pay-" + strconv.Itoa(i)
		id := request(key, false)
		if i == 0 {
			exec("UPDATE exchange_rates SET rate=90000 WHERE base_currency_id=$1", cur)
			decision(cur, 1000000, 8, true, "threshold_reached")
			if request(key, true) != id {
				t.Fatal("replay changed ID")
			}
			exec("UPDATE exchange_rates SET rate=40000 WHERE base_currency_id=$1", cur)
		}
		var job int64
		check(db.QueryRow(ctx, "SELECT id FROM job_outbox WHERE kind='withdrawal' AND source_id=$1", id).Scan(&job))
		submit := func(_ context.Context, in Submission) Outcome {
			calls.Add(1)
			if in.Amount != "0.01000000" || in.Key != key || in.CurrencyToken != "local" {
				return Outcome{}
			}
			return Outcome{State: state, Order: key}
		}
		done := make(chan error, 2)
		for range 2 {
			go func() { done <- ExecutePayment(ctx, db, job, submit) }()
		}
		check(<-done)
		check(<-done)
		if calls.Load() != int32(i+1) {
			t.Fatal("incorrect submission count")
		}
		fail := func() error {
			return pgx.BeginFunc(ctx, db, func(tx pgx.Tx) error { return finishSubmission(ctx, tx, id, Outcome{State: "rejected", Order: key}) })
		}
		webhook := func() error {
			return pgx.BeginFunc(ctx, db, func(tx pgx.Tx) error {
				_, e := (cpayMessage{Kind: "Withdrawal", Currency: "BTC", Amount: "0.01", System: "Failed", Order: key, Hash: key}).withdrawal(ctx, tx, "{}")
				if errors.Is(e, pgx.ErrNoRows) {
					return nil
				}
				return e
			})
		}
		if i == 2 {
			check(webhook())
		}
		go func() { done <- fail() }()
		go func() { done <- webhook() }()
		check(<-done)
		check(<-done)
		var ok bool
		expected := "failed"
		refunds := 1
		if i == 3 {
			expected = "confirmed"
			refunds = 0
		}
		check(db.QueryRow(ctx, `SELECT q.status=$2 AND p.status=$2 AND t.status=$2 AND q.amount_minor=1000000
 AND q.meta->'approval_decision'->>'equivalent_minor'='40000'
 AND (SELECT count(*) FROM transactions WHERE idempotency_key='wr:webhook-fail:'||q.id::text AND amount=1000000)=$3
 FROM withdrawal_requests q JOIN payments p ON p.id=q.payment_id JOIN transactions t ON t.id=q.transaction_id WHERE q.id=$1`, id, expected, refunds).Scan(&ok))
		if !ok {
			t.Fatalf("incorrect settlement %d", i)
		}
	}
	var balance int64
	check(db.QueryRow(ctx, "SELECT balance_minor FROM wallets WHERE id=$1", wallet).Scan(&balance))
	if balance != 99000000 {
		t.Fatal("unexpected balance")
	}
}
