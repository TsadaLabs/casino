// Package commands contains HTTP handlers for the Go service.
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
	"open-casino/api-go/internal/access"
	"open-casino/api-go/internal/routeaudit"
	"strconv"
	"strings"
	"time"
	"unicode/utf8"
)

type routeMux = routeaudit.Mux

type apiService struct {
	main, slots *pgxpool.Pool
	runtime     *Options
}
type fields map[string]any

type launchRequest struct {
	provider         string
	user             *int64
	email            *string
	currency         string
	WalletCurrencyID *int64 `json:"wallet_currency_id"`
	GameID           int64  `json:"game_id"`
	CurrencyID       int64  `json:"currency_id"`
	SessionType      string `json:"session_type"`
	Language         string `json:"language"`
	Device           string `json:"device"`
	ReturnURL        string `json:"return_url"`
	EntryPoint       string `json:"entry_point"`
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

func (s apiService) launch(w http.ResponseWriter, r *http.Request) {
	var in launchRequest
	if r.URL.Path == "/api/player/sessions" {
		actor, ok := s.playerAccess(w, r)
		if !ok {
			return
		}
		if actor.Role != "player" {
			send(w, 403, fields{"message": "Forbidden."})
			return
		}
		in.user = &actor.ID
		in.email = actor.Email
	} else {
		// The static lobby cannot enforce access to anonymous demo launches.
		geo, err := access.CountryDecision(s.main, r, "country_blocked_")
		if err != nil {
			fail(w, err)
			return
		}
		if geo["is_allowed"] == false {
			delete(geo, "is_allowed")
			send(w, 451, geo)
			return
		}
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
	if in.WalletCurrencyID != nil && (in.SessionType != "real" || *in.WalletCurrencyID <= 0) {
		invalid(w, "wallet_currency_id", "Select a valid funds wallet for wallet play.")
		return
	}
	if in.user != nil {
		var active, funds bool
		err = s.main.QueryRow(ctx, `SELECT g.is_active,c.code,EXISTS(SELECT 1 FROM wallets WHERE user_id=$3 AND currency_id=coalesce($4::bigint,c.id) AND type='funds') FROM games g CROSS JOIN currencies c WHERE g.id=$1 AND c.id=$2`, in.GameID, in.CurrencyID, *in.user, in.WalletCurrencyID).Scan(&active, &in.currency, &funds)
		if err != nil {
			fail(w, err)
			return
		}
		if !active {
			send(w, 404, fields{"message": `No query results for model [App\Models\Game] ` + strconv.FormatInt(in.GameID, 10)})
			return
		}
		if in.SessionType == "real" && !funds {
			field := "currency_id"
			if in.WalletCurrencyID != nil {
				field = "wallet_currency_id"
			}
			invalid(w, field, "User has no funds wallet for selected currency.")
			return
		}
	}
	var active bool
	if err = s.main.QueryRow(ctx, "SELECT is_active FROM games WHERE id=$1", in.GameID).Scan(&active); err != nil || !active {
		send(w, 404, fields{"message": "Game unavailable."})
		return
	}
	var rgs bool
	if err = s.main.QueryRow(ctx, `SELECT EXISTS(SELECT FROM igsp_games WHERE game_id=$1) OR EXISTS(SELECT FROM games g JOIN providers p ON p.id=g.provider_id WHERE g.id=$1 AND p.slug='tsada-rgs')`, in.GameID).Scan(&rgs); err != nil {
		fail(w, err)
		return
	}
	if rgs {
		s.launchRGS(w, r, in)
		return
	}
	if in.WalletCurrencyID != nil {
		invalid(w, "wallet_currency_id", "This provider does not accept a separate wallet selection.")
		return
	}
	key, err := s.slotKey(ctx)
	if len(s.runtime.LaunchOrigins) == 0 || err != nil || key == "" {
		invalid(w, "game_id", "Slotegrator provider config is not available.")
		return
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

func (s apiService) registerLocal(mux *routeMux) {
	mux.HandleFunc("PUT /api/admin/settings/security", s.editSettings)
	mux.HandleFunc("PUT /api/admin/settings/general", s.editSettings)
	mux.HandleFunc("PUT /api/admin/settings/lobby", s.editSettings)
	mux.HandleFunc("PUT /api/admin/settings/appearance", s.saveAppearance)
	mux.HandleFunc("PUT /api/admin/settings/maintenance", s.saveMaintenance)
	mux.HandleFunc("PUT /api/admin/settings/withdrawals", s.editThreshold)
	s.registerSessions(mux)
	s.registerDefinitions(mux)
	s.registerTags(mux)
	s.registerFooter(mux)
	s.registerCatalog(mux)
	mux.HandleFunc("POST /api/admin/countries", s.country)
	mux.HandleFunc("PUT /api/player/wallets/{wallet}/select", s.selectWallet)
	mux.HandleFunc("PUT /api/admin/currencies/{currency}/wallet-provisioning", s.setWalletProvisioning)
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
