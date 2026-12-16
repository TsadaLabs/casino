package readapi

import (
	"net/http"
	"strings"
	"unicode/utf8"

	"open-casino/api-go/internal/catalogsql"
)

// Read only the local provider cache. Refresh is tested in the isolated write pilot.
func (api catalog) cpayCurrencies(w http.ResponseWriter, r *http.Request, _ identity) {
	var exists bool
	err := api.db.QueryRow(r.Context(), "SELECT EXISTS(SELECT 1 FROM providers WHERE slug='cpay' AND type='payment')").Scan(&exists)
	if err != nil {
		failure(w, err)
		return
	}
	if !exists {
		notFound(w, "Provider")
		return
	}
	rows, err := api.query(r.Context(), catalogsql.CpayCurrencies)
	if err != nil {
		failure(w, err)
		return
	}
	respond(w, 200, map[string]any{"data": rows})
}

func (api catalog) currencyRoutes(w http.ResponseWriter, r *http.Request, _ identity) {
	p, ok := parseNamedPage(w, r, 100, "network_code", "", 200)
	q := historyQuery{sql: catalogsql.CurrencyRouteSelect}
	if !ok || !api.adminReferenceFilters(w, r, &q, []string{"currency_id", "provider_id"}) {
		return
	}
	query := r.URL.Query()
	if slug := strings.TrimSpace(query.Get("provider_slug")); slug != "" {
		if utf8.RuneCountInString(slug) > 255 {
			invalidField(w, "provider_slug", "The provider slug field must not be greater than 255 characters.")
			return
		}
		var exists bool
		if err := api.db.QueryRow(r.Context(), "SELECT EXISTS(SELECT 1 FROM providers WHERE slug=$1)", slug).Scan(&exists); err != nil {
			failure(w, err)
			return
		}
		if !exists {
			invalidField(w, "provider_slug", "The selected provider slug is invalid.")
			return
		}
		q.sql += " AND p.slug=" + q.bind(slug)
	}
	if query.Has("is_active") {
		raw := strings.TrimSpace(query.Get("is_active"))
		if raw != "" && raw != "0" && raw != "1" {
			invalidField(w, "is_active", "The is active field must be true or false.")
			return
		}
		q.sql += " AND h.is_active=" + q.bind(raw == "1")
	}
	dir, op := " ASC", ">"
	if p.backwards {
		dir, op = " DESC", "<"
	}
	const keys = "h.provider_id,h.currency_id,h.network_code,h.id"
	if p.id != nil {
		q.sql += " AND (" + keys + ")" + op + "(" + q.bind(p.providerID) + "," + q.bind(p.currencyID) + "," + q.bind(p.network) + "," + q.bind(p.id) + ")"
	}
	q.sql += " ORDER BY " + strings.ReplaceAll(keys, ",", dir+",") + dir + " LIMIT " + q.bind(p.size+1)
	rows, err := api.query(r.Context(), q.sql, q.args...)
	if err != nil {
		failure(w, err)
		return
	}
	p.send(w, r, rows)
}
