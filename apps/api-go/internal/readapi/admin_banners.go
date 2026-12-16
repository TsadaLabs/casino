package readapi

import (
	"net/http"
	"slices"
	"strconv"
	"strings"
	"unicode/utf8"

	"open-casino/api-go/internal/catalogsql"
)

func (api catalog) registerBanners(mux *routeMux) {
	mux.HandleFunc("GET /api/admin/banners", api.protected(true, api.adminBanners))
	mux.HandleFunc("GET /api/admin/banners/{id}", api.adminDetail("Banner", catalogsql.BannerDetail))
	mux.HandleFunc("GET /api/admin/banner-placements", api.protected(true, api.adminPlacements))
	mux.HandleFunc("GET /api/admin/banner-placements/{id}", api.adminDetail("BannerPlacement", catalogsql.PlacementSelect+" WHERE p.id=$1"))
	mux.HandleFunc("GET /api/admin/banner-placements/{id}/banners", api.protected(true, api.adminPlacementBanners))
}

func (api catalog) adminBanners(w http.ResponseWriter, r *http.Request, _ identity) {
	p, ok := parsePage(w, r, 20, "id")
	if !ok {
		return
	}
	query := r.URL.Query()
	search := strings.TrimSpace(query.Get("search"))
	if utf8.RuneCountInString(search) > 255 {
		invalidField(w, "search", "The search field must not be greater than 255 characters.")
		return
	}
	p.filters = catalogsql.BannerOptions()
	q := historyQuery{sql: catalogsql.BannerList}
	for _, key := range []string{"status", "audience", "link_type"} {
		v := strings.TrimSpace(query.Get(key))
		if v == "" {
			continue
		}
		if !slices.Contains(p.filters[key+"_options"], v) {
			invalidField(w, key, "The selected "+strings.ReplaceAll(key, "_", " ")+" is invalid.")
			return
		}
		q.sql += " AND b." + key + "=" + q.bind(v)
	}
	if search != "" {
		term := q.bind("%" + search + "%")
		q.sql += " AND (b.image_url ILIKE " + term + " OR b.mobile_image_url ILIKE " + term + " OR b.link_target ILIKE " + term + " OR b.title::text ILIKE " + term
		if n, err := strconv.ParseUint(search, 10, 63); err == nil {
			q.sql += " OR b.id=" + q.bind(int64(n))
		}
		q.sql += ")"
	}
	direction, op := " DESC", "<"
	if p.backwards {
		direction, op = " ASC", ">"
	}
	if p.id != nil {
		q.sql += " AND b.id" + op + q.bind(p.id)
	}
	q.sql += " ORDER BY b.id" + direction + " LIMIT " + q.bind(p.size+1)
	rows, err := api.query(r.Context(), q.sql, q.args...)
	if err != nil {
		failure(w, err)
		return
	}
	p.send(w, r, rows)
}

func (api catalog) adminPlacements(w http.ResponseWriter, r *http.Request, _ identity) {
	p, ok := parsePage(w, r, 50, "key")
	if !ok {
		return
	}
	direction, op := " ASC", ">"
	if p.backwards {
		direction, op = " DESC", "<"
	}
	q := historyQuery{sql: catalogsql.PlacementSelect}
	if p.placementKey != "" {
		q.sql += " WHERE p.key" + op + q.bind(p.placementKey)
	}
	q.sql += " ORDER BY p.key" + direction + " LIMIT " + q.bind(p.size+1)
	rows, err := api.query(r.Context(), q.sql, q.args...)
	if err != nil {
		failure(w, err)
		return
	}
	p.send(w, r, rows)
}

func (api catalog) adminPlacementBanners(w http.ResponseWriter, r *http.Request, _ identity) {
	raw := r.PathValue("id")
	id, err := strconv.ParseInt(raw, 10, 64)
	var rows []map[string]any
	if err == nil {
		rows, err = api.query(r.Context(), `SELECT COALESCE((SELECT json_agg(items ORDER BY items.sort_order,items.id)
      FROM (`+catalogsql.ItemSelect+` WHERE i.placement_id=p.id) items),'[]'::json) AS data FROM banner_placements p WHERE p.id=$1`, id)
		if err != nil {
			failure(w, err)
			return
		}
	}
	if len(rows) == 0 {
		respond(w, 404, map[string]string{"message": `No query results for model [App\Models\BannerPlacement] ` + raw})
		return
	}
	respond(w, 200, rows[0])
}
