package readapi

import (
	"encoding/json"
	"net/http"
	"open-casino/api-go/internal/access"
	"strings"
)

func (api catalog) registerPublic(mux *routeMux) {
	mux.HandleFunc("GET /api/public/countries", api.countries)
	mux.HandleFunc("GET /api/public/countries/supported", api.countries)
	mux.HandleFunc("GET /api/public/country-access", api.countryAccess)
	mux.HandleFunc("GET /api/public/auth/config", api.authConfig)
	mux.HandleFunc("GET /api/public/footer", api.footer)
	mux.HandleFunc("GET /api/public/banners", api.banners)
	mux.HandleFunc("GET /api/public/bonuses", api.bonuses)
}

func (api catalog) countries(w http.ResponseWriter, r *http.Request) {
	supported := strings.HasSuffix(r.URL.Path, "/supported")
	rows, err := api.query(r.Context(), `
        SELECT id, code, name, phone_code, is_restricted, is_enabled, sort_order
        FROM countries WHERE is_enabled AND (NOT $1 OR NOT is_restricted)
        ORDER BY sort_order, id`, supported)
	if err != nil {
		failure(w, err)
		return
	}
	respond(w, 200, map[string]any{"data": rows})
}

func (api catalog) countryAccess(w http.ResponseWriter, r *http.Request) {
	w.Header().Set("Cache-Control", "private, no-store")
	data, err := access.CountryDecision(api.db, r, "country_access_blocked_")
	if err != nil {
		failure(w, err)
		return
	}
	// Deliver colors before the first paint, including direct links and notices.
	// With no saved overrides the existing dark CSS remains the fallback.
	var page, appearance json.RawMessage
	err = api.db.QueryRow(r.Context(), `SELECT
 CASE WHEN theme->'dark' = defaults->'dark' THEN theme - 'dark' ELSE theme END,
 CASE WHEN $1 THEN (SELECT json_build_object('mode',payload->>'mode','headline',payload->>'headline',
 'accent',payload->>'accent','message',payload->>'message','footer',payload->>'footer',
 'branding',(SELECT json_object_agg(name,payload) FROM settings WHERE "group"='general'
 AND name IN ('name','horizontal_logo_url','square_logo_url')))
 FROM settings WHERE "group"='site' AND name='maintenance'
 AND payload->>'mode' IN ('coming_soon','maintenance')) END
 FROM (SELECT coalesce(`+savedAppearance+`,`+defaultAppearance+`)::jsonb AS theme,
              `+defaultAppearance+`::jsonb AS defaults) appearance`, data["is_allowed"]).Scan(&appearance, &page)
	if err != nil {
		failure(w, err)
		return
	}
	data["appearance"] = appearance
	if len(page) > 0 && string(page) != "null" {
		data["maintenance"] = page
	}
	respond(w, 200, map[string]any{"data": data})
}

func (api catalog) authConfig(w http.ResponseWriter, r *http.Request) {
	var flow string
	err := api.db.QueryRow(r.Context(), `SELECT payload #>> '{}' FROM settings
        WHERE "group"='security' AND name='registration_flow'`).Scan(&flow)
	if err != nil {
		failure(w, err)
		return
	}
	respond(w, 200, map[string]any{"data": map[string]string{"registration_flow": flow}})
}

func (api catalog) bonuses(w http.ResponseWriter, r *http.Request) {
	p, ok := parsePage(w, r, 24, "id")
	if !ok {
		return
	}
	api.list(w, r, p, `SELECT b.id,b.code,b.name,b.description,b.type,b.status,
       (SELECT row_to_json(cur) FROM (SELECT id,code,name,symbol FROM currencies WHERE id=b.currency_id) cur) AS currency,
       b.amount_minor,trim_scale(b.percentage) AS percentage,b.max_bonus_amount_minor,b.min_deposit_amount_minor,trim_scale(b.wagering_multiplier) AS wagering_multiplier,
       b.validity_hours,b.wallet_mode,b.bonus_mode,b.win_mode,b.completion_mode,b.is_claimable,b.bonus_config_json
       FROM bonuses b WHERE b.status='active' AND b.deleted_at IS NULL`, "b.id")
}
