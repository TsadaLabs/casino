package readapi

import (
	"encoding/json"
	"net/http"
	"sync"
	"time"
)

// The provider configuration contains private fields. Select only the public tag
// and the explicit fields exposed by PublicBootstrapController.
const trackingSQL = `SELECT (
    SELECT CASE WHEN jsonb_typeof(config::jsonb #> '{google_tag,tag_id}')='string'
        THEN NULLIF(btrim(config #>> '{google_tag,tag_id}'),'') END
    FROM providers WHERE slug='google-tag' AND type='tracking' AND is_active LIMIT 1
)`

const paymentCatalogSQL = `
    SELECT p.id,p.display_name,p.deposit_description,p.withdrawal_description,p.display_icon,p.sort_order,
       CASE p.slug WHEN 'cpay' THEN 'crypto-wallet' WHEN 'dummy' THEN 'test-payment' END AS flow,
       json_agg(row_to_json(c) ORDER BY c.is_default DESC,c.sort_order,c.id) AS currencies
    FROM providers p
    JOIN LATERAL (
        SELECT u.id,u.code,u.name,u.symbol,u.precision,u.is_default,u.sort_order,
            json_agg(json_build_object(
                'id',r.id,'currency_id',r.currency_id,'provider_currency_code',r.provider_currency_code,
                'network_code',r.network_code,'network_label',r.network_label,'direction',r.direction
            ) ORDER BY r.network_code,r.id) AS routes
        FROM provider_currency_routes r JOIN currencies u ON u.id=r.currency_id
        WHERE r.provider_id=p.id AND r.is_active AND u.is_enabled
        GROUP BY u.id
    ) c ON true
    WHERE p.type='payment' AND p.is_active AND p.slug IN ('cpay','dummy') AND p.display_name<>''
    GROUP BY p.id ORDER BY p.sort_order,p.id`

type bootstrapKey struct {
	locale, audience, scope string
}
type bootstrapEntry struct {
	until   time.Time
	payload json.RawMessage
}
type bootstrapCache struct {
	mu      sync.Mutex
	entries map[bootstrapKey]bootstrapEntry
}

func (c *bootstrapCache) get(key bootstrapKey) json.RawMessage {
	c.mu.Lock()
	defer c.mu.Unlock()
	entry := c.entries[key]
	if time.Now().Before(entry.until) {
		return entry.payload
	}
	return nil
}

func (c *bootstrapCache) put(key bootstrapKey, payload json.RawMessage) {
	c.mu.Lock()
	defer c.mu.Unlock()
	if c.entries == nil || len(c.entries) >= 128 {
		c.entries = make(map[bootstrapKey]bootstrapEntry)
	}
	c.entries[key] = bootstrapEntry{time.Now().Add(time.Minute), payload}
}

func (api catalog) bootstrap(w http.ResponseWriter, r *http.Request) {
	params, ok := contentRequest(w, r)
	if !ok {
		return
	}
	scope := r.URL.Query().Get("scope")
	switch scope {
	case "", "site", "lobby", "payments":
	default:
		respond(w, 422, map[string]string{"message": "Invalid bootstrap scope."})
		return
	}
	key := bootstrapKey{locale: params.locale, audience: params.audience, scope: scope}
	payload := api.cache.get(key)
	if payload == nil {
		built, err := api.buildBootstrap(r, params, scope)
		if err != nil {
			failure(w, err)
			return
		}
		payload = built
		api.cache.put(key, payload)
	}
	w.Header().Set("Cache-Control", "max-age=60, public")
	respond(w, 200, payload)
}

// Keep the original response for clients that do not request a scope.
func (api catalog) buildBootstrap(r *http.Request, params contentParams, scope string) (json.RawMessage, error) {
	data := map[string]any{}
	if scope != "payments" {
		var tag *string
		if err := api.db.QueryRow(r.Context(), trackingSQL).Scan(&tag); err != nil {
			return nil, err
		}
		data["tracking"] = map[string]any{"google_tag_id": tag}
	}
	if scope == "site" || scope == "lobby" {
		var branding json.RawMessage
		err := api.db.QueryRow(r.Context(), `SELECT json_object_agg(name, payload)
			FROM settings WHERE "group"='general' AND name IN ('name','horizontal_logo_url','square_logo_url')`).Scan(&branding)
		if err != nil {
			return nil, err
		}
		data["branding"] = branding
	}
	if scope == "" || scope == "lobby" {
		query := placementSQL + " WHERE is_active AND include_in_bootstrap"
		if scope == "lobby" {
			query += " AND key='home_carousel'"
		}
		rows, err := api.query(r.Context(), query+" ORDER BY id")
		if err != nil {
			return nil, err
		}
		placements := map[string]any{}
		for _, placement := range rows {
			items, err := api.placementBanners(r, params, placement)
			if err != nil {
				return nil, err
			}
			placements[placement["key"].(string)] = items
		}
		data["banners"] = map[string]any{"placements": placements}
	}
	if scope == "" || scope == "payments" {
		providers, err := api.query(r.Context(), paymentCatalogSQL)
		if err != nil {
			return nil, err
		}
		data["payments"] = map[string]any{"providers": providers}
	}
	return json.Marshal(map[string]any{"data": data})
}
