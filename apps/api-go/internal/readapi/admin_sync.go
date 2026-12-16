package readapi

import (
	"errors"
	"net/http"
	"strconv"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/catalogsql"
)

func slotHistory(resource string) historyQuery {
	return historyQuery{sql: catalogsql.SlotRuns + " WHERE " + catalogsql.SlotFilter(resource), args: []any{resource}}
}

func (api catalog) registerSyncHistory(mux *routeMux) {
	for suffix, resource := range map[string]string{
		"gamingdbx/sync-runs":           "catalog",
		"slotegrator/sync-runs":         "games",
		"slotegrator/tags/sync-runs":    "tags",
		"slotegrator/catalog-link-runs": "catalog-link",
	} {
		path := "GET /api/admin/providers/" + suffix
		handler := api.protected(true, func(w http.ResponseWriter, r *http.Request, _ identity) { api.syncHistory(w, r, resource) })
		mux.HandleFunc(path, handler)
		mux.HandleFunc(path+"/{run}", handler)
	}
}

func (api catalog) syncHistory(w http.ResponseWriter, r *http.Request, resource string) {
	raw := r.PathValue("run")
	var p page
	if raw == "" {
		var ok bool
		p, ok = parsePage(w, r, 20, "id")
		if !ok {
			return
		}
	}
	pool, model, table := api.slots, "SlotegratorSyncRun", "slotegrator_sync_runs"
	q := slotHistory(resource)
	if resource == "catalog" {
		pool, model, table = api.db, "CatalogSyncRun", "catalog_sync_runs"
		var provider int64
		err := pool.QueryRow(r.Context(), "SELECT id FROM providers WHERE slug='gamingdbx'").Scan(&provider)
		if errors.Is(err, pgx.ErrNoRows) {
			notFound(w, "Provider")
			return
		}
		if err != nil {
			failure(w, err)
			return
		}
		q = historyQuery{sql: catalogsql.CatalogRuns + " WHERE h.provider_id=$1", args: []any{provider}}
	}
	var id int64
	if raw != "" {
		var err error
		id, err = strconv.ParseInt(raw, 10, 64)
		if err != nil {
			missingRun(w, model, raw)
			return
		}
		q.sql += " AND h.id=" + q.bind(id)
	} else {
		dir, op := " DESC", "<"
		if p.backwards {
			dir, op = " ASC", ">"
		}
		if p.id != nil {
			q.sql += " AND h.id" + op + q.bind(p.id)
		}
		q.sql += " ORDER BY h.id" + dir + " LIMIT " + q.bind(p.size+1)
	}
	items, err := queryPool(r.Context(), pool, q.sql, q.args...)
	if err != nil {
		failure(w, err)
		return
	}
	if raw == "" {
		p.send(w, r, items)
		return
	}
	if len(items) > 0 {
		respond(w, 200, map[string]any{"data": items[0]})
		return
	}
	// Route binding and the controller's scope check return distinct 404 bodies.
	var exists bool
	if err = pool.QueryRow(r.Context(), "SELECT EXISTS(SELECT 1 FROM "+table+" WHERE id=$1)", id).Scan(&exists); err != nil {
		failure(w, err)
		return
	}
	if exists {
		respond(w, 404, map[string]string{"message": ""})
		return
	}
	missingRun(w, model, raw)
}

func missingRun(w http.ResponseWriter, model, raw string) {
	respond(w, 404, map[string]string{"message": `No query results for model [App\Models\` + model + "] " + raw})
}
