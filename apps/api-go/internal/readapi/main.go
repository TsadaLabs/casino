package readapi

import (
	"encoding/json"
	"errors"
	"log"
	"net/http"

	"github.com/jackc/pgx/v5/pgxpool"
	"open-casino/api-go/internal/catalogsql"
	"open-casino/api-go/internal/routeaudit"
)

type routeMux = routeaudit.Mux

type catalog struct {
	providers   catalogsql.ProviderDefaults
	rgsOperator string
	testWallet  bool
	db, slots   *pgxpool.Pool
	cache       *bootstrapCache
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
	RegisterWithProviders(mux, db, slots, nil, "", false)
}

func RegisterWithProviders(mux *routeMux, db, slots *pgxpool.Pool, providers catalogsql.ProviderDefaults, operator string, testWallet bool) {
	api := catalog{db: db, slots: slots, cache: &bootstrapCache{}, providers: providers, rgsOperator: operator, testWallet: testWallet}
	api.register(mux)
}

func (api catalog) register(mux *routeMux) {
	mux.HandleFunc("GET /api/public/languages", api.languages)
	mux.HandleFunc("GET /api/public/games", api.games)
	mux.HandleFunc("GET /api/public/games/{slug}", api.show("Game", "SELECT "+gameFields+gameCategories+`, (SELECT json_build_object(
 'has_demo', i.operator=$2 AND i.available AND pr.is_active AND (i.card->>'has_demo')::boolean,
 'rtp',i.card->>'rtp','volatility',i.card->>'volatility','has_bonus_buy',i.card->'has_bonus_buy',
 'has_freespins',i.card->'has_freespins','has_jackpot',i.card->'has_jackpot',
 'max_win_multiplier',i.card->>'max_win_multiplier','languages',i.card->'languages',
 'test_wallet', i.operator=$2 AND i.available AND pr.is_active AND $3::boolean)
 FROM igsp_games i JOIN providers pr ON pr.id=i.provider_id WHERE i.game_id=g.id) AS rgs`+gameTables+" AND g.slug=$1", api.rgsOperator, api.testWallet))
	mux.HandleFunc("GET /api/public/home", api.home)
	api.registerCollections(mux)
	api.registerPublic(mux)
	api.registerPrivate(mux)
	mux.HandleFunc("GET /api/public/bootstrap", api.bootstrap)
}
