package commands

import (
	"fmt"
	"net/http"
	"net/http/httptest"
	"os"
	"strconv"
	"strings"
	"testing"

	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"
	"open-casino/api-go/internal/dbjson"
)

func TestIsolatedFeeds(t *testing.T) {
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
	// Match the worker so JSON parameters are encoded without prepared statement metadata.
	cfg, e := pgxpool.ParseConfig(dsn)
	check(e)
	cfg.ConnConfig.DefaultQueryExecMode = pgx.QueryExecModeExec
	cfg.AfterConnect = dbjson.AfterConnect
	main, e := pgxpool.NewWithConfig(ctx, cfg)
	check(e)
	defer main.Close()
	slots, e := pgxpool.New(ctx, "postgres://casino_writer@go-postgres:5432/casino_slots_test?sslmode=disable")
	check(e)
	defer slots.Close()
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "application/json")
		switch r.URL.Path {
		case "/manifest":
			if r.Header.Get("Authorization") != "Bearer test" {
				t.Error("missing environment fallback")
			}
			fmt.Fprint(w, `{"data":{"snapshot_cursor":"s","games_count":1,"studios_count":1}}`)
		case "/studios":
			if r.Header.Get("Authorization") != "Bearer test" {
				t.Error("manifest and studios must use the same snapshot")
			}
			fmt.Fprint(w, `{"data":[{"uuid":"00000000-0000-4000-8000-000000000001","name":"Studio","slug":"studio","logo_url":"https://cdn.test/studio.svg","about":"Studio profile","social_links":{"x":null,"instagram":"https://social.test/studio"},"updated_at":"2026-12-21T10:00:00.000000Z"}]}`)
		case "/games":
			if r.Header.Get("X-Sign") == "" && r.Header.Get("Authorization") != "Bearer rotated" {
				t.Error("worker did not reload rotated key between pages")
			}
			if r.Header.Get("X-Sign") != "" {
				fmt.Fprint(w, `{"items":[{"uuid":"test-game","name":"Card","provider":"Studio"}],"_meta":{"currentPage":1,"totalCount":1,"pageCount":1}}`)
			} else {
				fmt.Fprint(w, `{"data":[{"uuid":"00000000-0000-4000-8000-000000000002","studio_uuid":"00000000-0000-4000-8000-000000000001","name":"Card","slug":"card","description":"Imported game","game_type":"slot","updated_at":"2026-12-21T10:00:00.000000Z","covers":{"2:3":{"url":"https://cdn.test/cover.webp","variants":[{"width":300,"height":450,"url":"https://cdn.test/small.webp"}]},"1:1":{"url":"https://cdn.test/square.webp"}}}]}`)
			}
		case "/changes":
			if r.URL.Query().Get("cursor") == "c" {
				fmt.Fprint(w, `{"data":[],"meta":{"next_cursor":"d","has_more":false}}`)
				return
			}
			if r.URL.Query().Get("cursor") != "s" {
				t.Error("wrong snapshot cursor")
			}
			if r.Header.Get("Authorization") != "Bearer rotated" {
				t.Error("wrong credential on changes page")
			}
			fmt.Fprint(w, `{"data":[],"meta":{"next_cursor":"c","has_more":false}}`)
		case "/game-tags":
			fmt.Fprint(w, `{"items":[{"code":"one","label":"First"}],"_meta":{"currentPage":1,"totalCount":1,"pageCount":1}}`)
		case "/self-validate":
			fmt.Fprint(w, `{"success":true}`)
		case "/api/v3/ticker/price":
			fmt.Fprint(w, `[{"symbol":"ETHUSDT","price":"55000"}]`)
		default:
			http.NotFound(w, r)
		}
	}))
	defer srv.Close()
	cipher, e := ProviderCipher(strings.Repeat("cd", 32))
	check(e)
	opts := Options{ProviderCipher: cipher, GamingURL: srv.URL, SlotURL: srv.URL, GamingKey: "test", MerchantID: "local", MerchantKey: "local"}
	_, e = SyncRates(ctx, main, srv.URL)
	check(e)
	_, e = main.Exec(ctx, "UPDATE providers SET is_active=true WHERE slug='gamingdbx'")
	check(e)
	step := func(db *pgxpool.Pool, kind string, id int64, page int) {
		t.Helper()
		check(pgx.BeginFunc(ctx, db, func(tx pgx.Tx) error {
			phase := strconv.Itoa(page)
			if err := opts.FeedPage(ctx, tx, main, kind, id, phase); err != nil {
				return fmt.Errorf("%s page %d: %w", kind, page, err)
			}
			tag, e := tx.Exec(ctx, "UPDATE job_outbox SET completed_at=now() WHERE kind=$1 AND source_id=$2 AND phase=$3 AND completed_at IS NULL", kind, id, phase)
			if tag.RowsAffected() != 1 && e == nil {
				return invalidPage
			}
			return e
		}))
	}
	var id int64
	var providerID int64
	check(main.QueryRow(ctx, "SELECT id FROM providers WHERE slug='gamingdbx'").Scan(&providerID))
	for range 2 {
		check(main.QueryRow(ctx, `INSERT INTO catalog_sync_runs(provider_id,status,mode) SELECT id,'queued','full' FROM providers WHERE slug='gamingdbx' RETURNING id`).Scan(&id))
		_, e = main.Exec(ctx, "INSERT INTO catalog_jobs VALUES($1)", id)
		check(e)
		for i := 1; i <= 3; i++ {
			step(main, "catalog", id, i)
			if i == 1 {
				var first bool
				check(main.QueryRow(ctx, `SELECT total_items=2 AND processed_items=1 AND status='running' FROM catalog_sync_runs WHERE id=$1`, id).Scan(&first))
				if !first {
					t.Fatal("incorrect initial progress")
				}
				p := providerSettings{id: providerID, slug: "gamingdbx", base: srv.URL, secret: "rotated"}
				_, e = main.Exec(ctx, `UPDATE providers SET config=json_build_object('gamingdbx',json_build_object('base_url',$1::text)) WHERE id=$2`, srv.URL, providerID)
				check(e)
				_, e = main.Exec(ctx, `INSERT INTO provider_credentials(provider_id,name,value) VALUES($1,'api_key',$2)`, providerID, p.seal(cipher))
				check(e)
			}
		}
		_, e = main.Exec(ctx, "DELETE FROM provider_credentials WHERE provider_id=$1", providerID)
		check(e)
	}
	checkCatalogImport(t, main, id)
	check(main.QueryRow(ctx, `INSERT INTO catalog_sync_runs(provider_id,status,mode) VALUES($1,'queued','incremental') RETURNING id`, providerID).Scan(&id))
	_, e = main.Exec(ctx, "INSERT INTO catalog_jobs VALUES($1)", id)
	check(e)
	step(main, "catalog", id, 1)
	var resumed bool
	check(main.QueryRow(ctx, `SELECT committed_cursor='d' AND status='completed' AND meta->>'full_import_done'='true' FROM catalog_sync_runs WHERE id=$1`, id).Scan(&resumed))
	if !resumed {
		t.Fatal("incremental run lost the full import")
	}
	_, e = main.Exec(ctx, "UPDATE providers SET is_active=true WHERE slug='slotegrator'")
	check(e)
	for _, resource := range []string{"games", "games", "tags", "catalog-link", "validation", "tags"} {
		check(slots.QueryRow(ctx, `INSERT INTO slotegrator_sync_runs(status,resource,meta) VALUES('queued',$1,'{}') RETURNING id`, resource).Scan(&id))
		_, e = slots.Exec(ctx, "INSERT INTO slot_sync_jobs VALUES($1,$2)", id, resource)
		check(e)
		if id == 6 {
			_, e = slots.Exec(ctx, "UPDATE slotegrator_sync_runs SET status='cancelling' WHERE id=$1", id)
			check(e)
		}
		step(slots, "slotsync", id, 1)
	}
	var ok bool
	check(main.QueryRow(ctx, `SELECT (SELECT count(*) FROM games)=1 AND (SELECT count(*) FROM publishers)=1 AND (SELECT count(*) FROM catalog_sync_runs WHERE committed_cursor='c' AND status='completed')=2`).Scan(&ok))
	if !ok {
		t.Fatal("duplicate catalog or cursor mismatch")
	}
	check(slots.QueryRow(ctx, `SELECT (SELECT count(*) FROM slotegrator_games WHERE game_id IS NOT NULL)=1 AND (SELECT count(*) FROM slotegrator_tags)=1 AND (SELECT count(*) FROM slotegrator_sync_runs WHERE status='cancelled')=1`).Scan(&ok))
	if !ok {
		t.Fatal("slot link or cancellation failed")
	}
}
