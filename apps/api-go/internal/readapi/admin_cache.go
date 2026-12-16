package readapi

import (
	"context"
	"fmt"
	"net/http"
	"strings"
	"unicode/utf8"
)

const cacheFields = `SELECT id,to_char(synced_at,` + historyDate + `) AS synced_at,`
const gamingFields = cacheFields + `uuid::text,name,slug,is_active,to_char(source_updated_at,` + historyDate + `) AS source_updated_at,`
const slotFields = cacheFields + `to_char(created_at,` + historyDate + `) AS created_at,to_char(updated_at,` + historyDate + `) AS updated_at,`

type providerCache struct {
	sql, search, resource string
	partial               []string
	exact                 string
}

func (api catalog) registerProviderCache(mux *routeMux) {
	for path, v := range map[string]providerCache{
		"gamingdbx/studios": {sql: gamingFields + `publisher_id,about,website_url,logo_url,logo_background_color,social_links FROM gamingdbx_studios`, search: "uuid name slug"},
		"gamingdbx/games":   {sql: gamingFields + `studio_uuid::text,game_id,public_slug,description,game_type,image_url,vertical_image_url,vertical_image_variants FROM gamingdbx_games`, search: "uuid name public_slug", exact: "game_type"},
		"slotegrator/tags":  {sql: slotFields + "code,label,category FROM slotegrator_tags", search: "code label", resource: "tags", partial: []string{"code", "label"}},
		"slotegrator/games": {sql: slotFields + `game_id,uuid,name,image,type,provider,technology,has_lobby,is_mobile,has_freespins,has_tables,
    freespin_valid_until_full_day,label,parameters,is_active FROM slotegrator_games`, resource: "games", search: "uuid name provider", partial: []string{"uuid", "name", "provider"}, exact: "type"},
	} {
		mux.HandleFunc("GET /api/admin/providers/"+path, api.protected(true, func(w http.ResponseWriter, r *http.Request, _ identity) { api.providerRows(w, r, v) }))
	}
}

func (api catalog) providerRows(w http.ResponseWriter, r *http.Request, v providerCache) {
	p, ok := parsePage(w, r, 50, "id")
	if !ok {
		return
	}
	q := historyQuery{sql: v.sql + " WHERE true"}
	query := r.URL.Query()
	for _, key := range append([]string{"search", v.exact}, v.partial...) {
		value := strings.TrimSpace(query.Get(key))
		if key == "" || value == "" {
			continue
		}
		max := 255
		if key == "game_type" {
			max = 64
		}
		if utf8.RuneCountInString(value) > max {
			invalidField(w, key, fmt.Sprintf("The %s field must not be greater than %d characters.", strings.ReplaceAll(key, "_", " "), max))
			return
		}
		switch key {
		case "search":
			q.adminSearch(value, v.search, "")
		case v.exact:
			q.sql += " AND " + key + "=" + q.bind(value)
		default:
			q.sql += " AND " + key + " ILIKE " + q.bind("%"+value+"%")
		}
	}
	if v.resource != "tags" && query.Has("is_active") {
		switch strings.TrimSpace(query.Get("is_active")) {
		case "":
			q.sql += " AND is_active IS NULL"
		case "0":
			q.sql += " AND NOT is_active"
		case "1":
			q.sql += " AND is_active"
		default:
			invalidField(w, "is_active", "The is active field must be true or false.")
			return
		}
	}
	dir, op := " ASC", ">"
	if p.backwards {
		dir, op = " DESC", "<"
	}
	if p.id != nil {
		q.sql += " AND id" + op + q.bind(p.id)
	}
	q.sql += " ORDER BY id" + dir + " LIMIT " + q.bind(p.size+1)
	pool := api.db
	if v.resource != "" {
		pool = api.slots
		sync := slotHistory(v.resource)
		runs, err := queryPool(r.Context(), pool, sync.sql+" ORDER BY h.id DESC LIMIT 1", sync.args...)
		if err != nil {
			failure(w, err)
			return
		}
		p.providerSync, p.duplicatePrev, p.duplicateNext = true, true, true
		if len(runs) > 0 {
			p.latestRun = runs[0]
		}
	}
	rows, err := queryPool(r.Context(), pool, q.sql, q.args...)
	if err == nil && v.resource == "games" {
		err = api.linkGameNames(r.Context(), rows)
	}
	if err != nil {
		failure(w, err)
		return
	}
	p.send(w, r, rows)
}

// The game relation lives on the main connection. Fetch all labels at once.
func (api catalog) linkGameNames(ctx context.Context, rows []map[string]any) error {
	var ids []int64
	for _, row := range rows {
		row["game_name"] = nil
		if id, ok := row["game_id"].(int64); ok {
			ids = append(ids, id)
		}
	}
	if len(ids) == 0 {
		return nil
	}
	games, err := api.query(ctx, "SELECT id,name FROM games WHERE id=ANY($1::bigint[])", ids)
	if err != nil {
		return err
	}
	names := make(map[any]any, len(games))
	for _, game := range games {
		names[game["id"]] = game["name"]
	}
	for _, row := range rows {
		row["game_name"] = names[row["game_id"]]
	}
	return nil
}
