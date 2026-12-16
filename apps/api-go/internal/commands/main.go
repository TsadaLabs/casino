// Package commands contains shared HTTP handlers and an isolated contract entry point.
package commands

import (
	"context"
	"encoding/json"
	"errors"
	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"
	"io"
	"log"
	"net/http"
	"net/url"
	"open-casino/api-go/internal/dbjson"
	"open-casino/api-go/internal/routeaudit"
	"strconv"
	"strings"
	"time"
	"unicode/utf8"
)

type routeMux = routeaudit.Mux

type pilot struct {
	main, slots *pgxpool.Pool
	runtime     *Options
}
type fields map[string]any

func connect(database string) *pgxpool.Pool {
	cfg, err := pgxpool.ParseConfig("")
	if err != nil || cfg.ConnConfig.Host != "postgres-test" || cfg.ConnConfig.Database != "tsada_test" {
		log.Fatal("unexpected test database")
	}
	cfg.ConnConfig.Database = database
	cfg.ConnConfig.DefaultQueryExecMode = pgx.QueryExecModeExec
	cfg.AfterConnect = dbjson.AfterConnect
	cfg.ConnConfig.RuntimeParams["statement_timeout"] = "4000"
	if database == "tsada_test_slotegrator" {
		cfg.ConnConfig.RuntimeParams["default_transaction_read_only"] = "on"
	}
	pool, err := pgxpool.NewWithConfig(context.Background(), cfg)
	if err != nil {
		log.Fatal("could not initialize test database")
	}
	return pool
}
func RunPilot() {
	s := pilot{main: connect("tsada_test"), slots: connect("tsada_test_slotegrator")}
	defer s.main.Close()
	defer s.slots.Close()
	mux := routeaudit.New("write")
	s.registerFinancial(mux)
	mux.HandleFunc("GET /api/player/oauth/{provider}/redirect", s.oauth)
	mux.HandleFunc("GET /api/player/oauth/{provider}/callback", s.oauth)
	mux.HandleFunc("POST /api/player/oauth/exchange", s.oauth)
	for _, action := range []string{"login", "register", "verify-otp", "resend-otp"} {
		mux.HandleFunc("POST /api/admin/"+action, s.adminAuth)
	}
	for _, action := range []string{"start", "resend", "verify"} {
		mux.HandleFunc("POST /api/player/auth/"+action, s.passwordless)
	}
	mux.HandleFunc("POST /api/player/email-verification/request", s.playerEmail)
	mux.HandleFunc("POST /api/player/email-verification/verify", s.playerEmail)
	mux.HandleFunc("GET /api/admin/settings/updates", s.updateStatus)
	mux.HandleFunc("POST /api/admin/settings/updates/{action}", s.updateStatus)
	mux.HandleFunc("POST /api/admin/catalog/clear", s.clearCatalog)
	mux.HandleFunc("POST /api/admin/media/images/presign", s.media)
	mux.HandleFunc("POST /api/admin/media/images/complete", s.media)
	s.registerSyncCommands(mux)
	s.registerSlotTools(mux)
	mux.HandleFunc("POST /api/admin/providers/cpay/currencies/refresh", s.refreshCpay)
	mux.HandleFunc("POST /api/admin/settings/exchange-rates/sync", s.syncRates)
	mux.HandleFunc("POST /api/admin/currency-routes", s.editCurrencyRoute)
	mux.HandleFunc("PUT /api/admin/currency-routes/{id}", s.editCurrencyRoute)
	mux.HandleFunc("DELETE /api/admin/currency-routes/{id}", s.editCurrencyRoute)
	mux.HandleFunc("POST /contracts/project-transactions/{id}", s.projectBet)
	mux.HandleFunc("POST /contracts/ledger-fixtures/{fixture}", s.postFixture)
	mux.HandleFunc("POST /contracts/recorded-events/{event}", s.processRecordedEvent)
	mux.HandleFunc("GET /api/admin/settings/email-sender", s.editSettings)
	mux.HandleFunc("PUT /api/admin/settings/email-sender", s.editSettings)
	mux.HandleFunc("GET /up", func(w http.ResponseWriter, r *http.Request) {
		if s.main.Ping(r.Context()) != nil || s.slots.Ping(r.Context()) != nil {
			w.WriteHeader(503)
		}
	})
	mux.HandleFunc("POST /api/broadcasting/auth", s.authorizePrivateChannel)
	mux.HandleFunc("POST /api/public/sessions", s.launch)
	mux.HandleFunc("POST /api/player/sessions", s.launch)
	mux.HandleFunc("POST /api/internal/frontend-tracking/bootstrap", s.tracking)
	s.registerLocal(mux)
	if mux.Listing() {
		return
	}
	server := http.Server{Addr: ":8091", Handler: mux, ReadTimeout: 5 * time.Second, WriteTimeout: 12 * time.Second}
	log.Fatal(server.ListenAndServe())
}

type launchRequest struct {
	user        *int64
	email       *string
	currency    string
	GameID      int64  `json:"game_id"`
	CurrencyID  int64  `json:"currency_id"`
	SessionType string `json:"session_type"`
	Language    string `json:"language"`
	Device      string `json:"device"`
	ReturnURL   string `json:"return_url"`
}

func send(w http.ResponseWriter, status int, data fields) {
	w.Header().Set("Content-Type", "application/json")
	w.WriteHeader(status)
	json.NewEncoder(w).Encode(data)
}
func invalid(w http.ResponseWriter, key, message string) {
	send(w, 422, fields{"message": message, "errors": fields{key: []string{message}}})
}
func fail(w http.ResponseWriter, err error) {
	var pgErr interface{ SQLState() string }
	if errors.As(err, &pgErr) {
		log.Printf("write contract SQL error %s", pgErr.SQLState())
	}
	send(w, 500, fields{"message": "Server Error"})
}

func (s pilot) launch(w http.ResponseWriter, r *http.Request) {
	var in launchRequest
	if r.URL.Path == "/api/player/sessions" {
		actor, ok := s.playerAccess(w, r)
		if !ok {
			return
		}
		if s.runtime != nil && actor.Role != "player" {
			send(w, 403, fields{"message": "Forbidden."})
			return
		}
		in.user = &actor.ID
		in.email = actor.Email
	}
	raw, err := readJSON(w, r)
	if err != nil || json.Unmarshal(raw, &in) != nil {
		send(w, 422, fields{"message": "Invalid request."})
		return
	}
	if in.SessionType != "demo" && (in.user == nil || in.SessionType != "real") {
		invalid(w, "session_type", "The selected session type is invalid.")
		return
	}
	if in.Device == "" {
		in.Device = "desktop"
	}
	if in.Language == "" {
		in.Language = "en"
	}
	if in.Device != "desktop" && in.Device != "mobile" {
		invalid(w, "device", "The selected device is invalid.")
		return
	}
	if utf8.RuneCountInString(in.Language) > 16 {
		invalid(w, "language", "The language field must not be greater than 16 characters.")
		return
	}
	if in.ReturnURL != "" {
		u, err := url.ParseRequestURI(in.ReturnURL)
		if err != nil || u.Host == "" || (u.Scheme != "http" && u.Scheme != "https") || utf8.RuneCountInString(in.ReturnURL) > 2048 {
			invalid(w, "return_url", "The return url field must be a valid URL.")
			return
		}
	}
	ctx := r.Context()
	var exists, enabled, available bool
	err = s.main.QueryRow(ctx, `SELECT EXISTS(SELECT 1 FROM games WHERE id=$1), is_enabled,
    EXISTS(SELECT 1 FROM game_currency WHERE game_id=$1 AND currency_id=$2)
    FROM currencies WHERE id=$2`, in.GameID, in.CurrencyID).Scan(&exists, &enabled, &available)
	if errors.Is(err, pgx.ErrNoRows) {
		invalid(w, "currency_id", "The selected currency id is invalid.")
		return
	}
	if err != nil {
		fail(w, err)
		return
	}
	if !exists {
		invalid(w, "game_id", "The selected game id is invalid.")
		return
	}
	if !enabled {
		invalid(w, "currency_id", "Selected currency is disabled.")
		return
	}
	if !available {
		invalid(w, "currency_id", "Selected currency is not available for this game.")
		return
	}
	if in.user != nil {
		var active, funds bool
		err = s.main.QueryRow(ctx, `SELECT g.is_active,c.code,EXISTS(SELECT 1 FROM wallets WHERE user_id=$3 AND currency_id=c.id AND type='funds') FROM games g CROSS JOIN currencies c WHERE g.id=$1 AND c.id=$2`, in.GameID, in.CurrencyID, *in.user).Scan(&active, &in.currency, &funds)
		if err != nil {
			fail(w, err)
			return
		}
		if !active {
			send(w, 404, fields{"message": `No query results for model [App\Models\Game] ` + strconv.FormatInt(in.GameID, 10)})
			return
		}
		if in.SessionType == "real" && !funds {
			invalid(w, "currency_id", "User has no funds wallet for selected currency.")
			return
		}
	}
	if s.runtime != nil {
		var active bool
		if err = s.main.QueryRow(ctx, "SELECT is_active FROM games WHERE id=$1", in.GameID).Scan(&active); err != nil || !active {
			send(w, 404, fields{"message": "Game unavailable."})
			return
		}
		if len(s.runtime.LaunchOrigins) == 0 || s.runtime.SlotURL == "" {
			invalid(w, "game_id", "Slotegrator provider config is not available.")
			return
		}
	}
	var id int64
	err = s.main.QueryRow(ctx, `INSERT INTO game_sessions(game_id,currency_id,session_type,redirect_url,status,created_at,updated_at,user_id)
     VALUES($1,$2,$3,'','pending',now(),now(),$4) RETURNING id`, in.GameID, in.CurrencyID, in.SessionType, in.user).Scan(&id)
	if err != nil {
		fail(w, err)
		return
	}
	var uuid string
	err = s.slots.QueryRow(ctx, `SELECT uuid FROM slotegrator_games WHERE game_id=$1 AND is_active ORDER BY id DESC LIMIT 1`, in.GameID).Scan(&uuid)
	// Match the existing pending row when there is no active provider link.
	if errors.Is(err, pgx.ErrNoRows) {
		invalid(w, "game_id", "Selected game is not linked to an active game provider.")
		return
	}
	if err != nil {
		fail(w, err)
		return
	}
	key, err := s.slotFixtureKey(ctx)
	if errors.Is(err, pgx.ErrNoRows) || (err == nil && key == "") {
		invalid(w, "game_id", "Slotegrator provider config is not available.")
		return
	}
	if err != nil {
		fail(w, err)
		return
	}
	result := s.launchProvider(ctx, strings.TrimSpace(uuid), id, in, key)
	// Finish the local records even if the HTTP caller has disconnected.
	finish, cancel := context.WithTimeout(context.WithoutCancel(ctx), 5*time.Second)
	defer cancel()
	incident, err := s.finish(finish, id, in, result)
	if err != nil {
		fail(w, err)
		return
	}
	if result.code != "" {
		send(w, result.status, fields{"message": result.message, "error_code": result.code, "error_id": incident})
		return
	}
	send(w, 201, fields{"data": fields{"redirect_url": result.redirect}})
}

func readJSON(w http.ResponseWriter, r *http.Request) (json.RawMessage, error) {
	var raw json.RawMessage
	decoder := json.NewDecoder(http.MaxBytesReader(w, r.Body, 16384))
	if err := decoder.Decode(&raw); err != nil {
		return nil, err
	}
	if err := decoder.Decode(new(json.RawMessage)); err != io.EOF {
		return nil, errors.New("expected a single JSON document")
	}
	return raw, nil
}

func (s pilot) registerLocal(mux *routeMux) {
	mux.HandleFunc("PUT /api/admin/settings/security", s.editSettings)
	mux.HandleFunc("PUT /api/admin/settings/general", s.editSettings)
	mux.HandleFunc("PUT /api/admin/settings/withdrawals", s.editThreshold)
	s.registerDefinitions(mux)
	s.registerTags(mux)
	s.registerFooter(mux)
	s.registerCatalog(mux)
	mux.HandleFunc("POST /api/admin/countries", s.country)
	mux.HandleFunc("PUT /api/player/wallets/{wallet}/select", s.selectWallet)
	for _, resource := range []defaultResource{languages, currencies} {
		handler := func(w http.ResponseWriter, r *http.Request) { s.saveDefaultResource(w, r, resource) }
		path := "/api/admin/" + resource.table
		mux.HandleFunc("POST "+path, handler)
		for _, method := range []string{"PATCH", "PUT", "DELETE"} {
			mux.HandleFunc(method+" "+path+"/{id}", handler)
		}
	}
	for _, method := range []string{"PATCH", "PUT", "DELETE"} {
		mux.HandleFunc(method+" /api/admin/countries/{country}", s.country)
	}
	mux.HandleFunc("GET /api/player/me", s.profile)
	mux.HandleFunc("GET /api/player/ranks/me", s.profile)
}
