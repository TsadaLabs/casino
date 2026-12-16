// The catalog pilot runs only on the private Compose test network.
package readapi

import (
	"context"
	"encoding/json"
	"errors"
	"log"
	"net/http"
	"time"

	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"
	"open-casino/api-go/internal/dbjson"
	"open-casino/api-go/internal/routeaudit"
)

type routeMux = routeaudit.Mux

type catalog struct {
	db, slots *pgxpool.Pool
	cache     *bootstrapCache
}

func RunPilot() {
	cfg, err := pgxpool.ParseConfig("")
	if err != nil || cfg.ConnConfig.Host != "postgres-test" || cfg.ConnConfig.Database != "tsada_test" {
		log.Fatal("catalog pilot requires the isolated test database")
	}
	cfg.ConnConfig.RuntimeParams["default_transaction_read_only"] = "on"
	cfg.ConnConfig.RuntimeParams["statement_timeout"] = "4000"
	// The PHP fixture runner recreates tables between cases.
	cfg.ConnConfig.DefaultQueryExecMode = pgx.QueryExecModeExec
	cfg.AfterConnect = dbjson.AfterConnect
	db, err := pgxpool.NewWithConfig(context.Background(), cfg)
	if err != nil {
		log.Fatal("cannot initialize catalog pool")
	}
	defer db.Close()
	slotConfig := cfg.Copy()
	slotConfig.ConnConfig.Database = "tsada_test_slotegrator"
	slots, err := pgxpool.NewWithConfig(context.Background(), slotConfig)
	if err != nil {
		log.Fatal("cannot initialize provider test pool")
	}
	defer slots.Close()
	api := catalog{db: db, slots: slots, cache: &bootstrapCache{}}
	mux := routeaudit.New("read")
	mux.HandleFunc("GET /up", func(w http.ResponseWriter, r *http.Request) {
		if db.Ping(r.Context()) != nil || slots.Ping(r.Context()) != nil {
			w.WriteHeader(http.StatusServiceUnavailable)
			return
		}
		w.WriteHeader(http.StatusOK)
	})
	api.register(mux)
	if mux.Listing() {
		return
	}
	server := &http.Server{Addr: ":8080", Handler: mux, ReadHeaderTimeout: 5 * time.Second, WriteTimeout: 10 * time.Second}
	log.Fatal(server.ListenAndServe())
}

func respond(w http.ResponseWriter, status int, value any) {
	body, err := json.Marshal(value)
	if err != nil {
		status, body = 500, []byte(`{"message":"Server Error"}`)
	}
	w.Header().Set("Content-Type", "application/json")
	w.WriteHeader(status)
	_, _ = w.Write(body)
}

func failure(w http.ResponseWriter, err error) {
	var pgErr interface{ SQLState() string }
	if errors.As(err, &pgErr) {
		log.Printf("catalog SQL error %s", pgErr.SQLState())
	}
	respond(w, 500, map[string]string{"message": "Server Error"})
}

func (api catalog) languages(w http.ResponseWriter, r *http.Request) {
	languages, err := api.query(r.Context(), `
        SELECT id, code, name, native_name, locale, is_default, is_enabled, sort_order
        FROM languages WHERE is_enabled ORDER BY is_default DESC, sort_order, id`)
	if err != nil {
		failure(w, err)
		return
	}
	respond(w, 200, map[string]any{"data": languages})
}

func Register(mux *routeMux, db, slots *pgxpool.Pool) {
	api := catalog{db: db, slots: slots, cache: &bootstrapCache{}}
	api.register(mux)
}

func (api catalog) register(mux *routeMux) {
	mux.HandleFunc("GET /api/public/languages", api.languages)
	mux.HandleFunc("GET /api/public/games", api.games)
	mux.HandleFunc("GET /api/public/games/{slug}", api.show("Game", "SELECT "+gameFields+gameCategories+gameTables+" AND g.slug=$1"))
	mux.HandleFunc("GET /api/public/home", api.home)
	api.registerCollections(mux)
	api.registerPublic(mux)
	api.registerPrivate(mux)
	mux.HandleFunc("GET /api/public/bootstrap", api.bootstrap)
}
