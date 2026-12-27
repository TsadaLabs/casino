package readapi

import (
	"context"
	"net/http"
	"strings"

	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"
	"open-casino/api-go/internal/catalogsql"
)

const publisherFields = catalogsql.PublisherFields
const categoryFields = catalogsql.CategoryFields
const gameFields = catalogsql.GameFields
const gameCategories = catalogsql.GameCategories
const gameTables = " FROM games g JOIN publishers p ON p.id=g.publisher_id WHERE g.is_active"

func (api catalog) query(ctx context.Context, sql string, args ...any) ([]map[string]any, error) {
	return queryPool(ctx, api.db, sql, args...)
}
func queryPool(ctx context.Context, pool *pgxpool.Pool, sql string, args ...any) ([]map[string]any, error) {
	rows, err := pool.Query(ctx, sql, args...)
	if err != nil {
		return nil, err
	}
	return pgx.CollectRows(rows, pgx.RowToMap)
}

func (api catalog) show(model, sql string, extra ...any) http.HandlerFunc {
	return func(w http.ResponseWriter, r *http.Request) {
		rows, err := api.query(r.Context(), sql, append([]any{r.PathValue("slug")}, extra...)...)
		if err != nil {
			failure(w, err)
			return
		}
		if len(rows) == 0 {
			notFound(w, model)
			return
		}
		respond(w, 200, map[string]any{"data": rows[0]})
	}
}

func notFound(w http.ResponseWriter, model string) {
	respond(w, 404, map[string]string{"message": `No query results for model [App\Models\` + model + "]."})
}

// All SQL fragments are internal constants. Request values are always bound.
func (api catalog) list(w http.ResponseWriter, r *http.Request, p page, sql, column string, args ...any) {
	providers := strings.HasPrefix(sql, catalogsql.ProviderSelect)
	if p.backwards {
		sql += " AND " + column + " < $1 ORDER BY " + column + " DESC"
	} else {
		sql += " AND ($1::bigint IS NULL OR " + column + " > $1) ORDER BY " + column
	}
	params := append([]any{p.id, p.size + 1}, args...)
	rows, err := api.query(r.Context(), sql+" LIMIT $2", params...)
	if err != nil {
		failure(w, err)
		return
	}
	if providers {
		for _, row := range rows {
			api.providers.Apply(row)
		}
	}
	p.send(w, r, rows)
}

func (api catalog) games(w http.ResponseWriter, r *http.Request) {
	p, ok := parsePage(w, r, 24, "id")
	if !ok {
		return
	}
	sql := "SELECT " + gameFields + gameTables
	search := strings.TrimSpace(r.URL.Query().Get("search"))
	if search != "" {
		api.list(w, r, p, sql+" AND (LOWER(g.name) LIKE $3 OR LOWER(p.name) LIKE $3)", "g.id", "%"+strings.ToLower(search)+"%")
		return
	}
	api.list(w, r, p, sql, "g.id")
}

// A new import creates disabled games. Keep its empty collections out of public navigation.
const visibleCategory = `(c.gamingdbx_code IS NULL OR EXISTS (
 SELECT 1 FROM category_game cg JOIN games active ON active.id=cg.game_id
 WHERE cg.category_id=c.id AND active.is_active))`
const visiblePublisher = `(NOT EXISTS (
 SELECT 1 FROM gamingdbx_studios s WHERE s.publisher_id=p.id AND s.is_publisher_managed)
 OR EXISTS (SELECT 1 FROM games active WHERE active.publisher_id=p.id AND active.is_active))`

func (api catalog) registerCollections(mux *routeMux) {
	for _, collection := range []struct {
		path, model, selectSQL, idColumn, gameFilter, gameKey string
	}{
		{"categories", "Category", "SELECT " + categoryFields + " FROM categories c WHERE " + visibleCategory, "c.id",
			" AND EXISTS (SELECT 1 FROM category_game cg WHERE cg.game_id=g.id AND cg.category_id=$3)", "games.id"},
		{"publishers", "Publisher", "SELECT " + publisherFields + " FROM publishers p WHERE " + visiblePublisher, "p.id",
			" AND g.publisher_id=$3", "id"},
	} {
		route := "GET /api/public/" + collection.path
		mux.HandleFunc(route, func(w http.ResponseWriter, r *http.Request) {
			p, ok := parsePage(w, r, 12, "id")
			if ok {
				api.list(w, r, p, collection.selectSQL, collection.idColumn)
			}
		})
		mux.HandleFunc(route+"/{slug}", api.show(collection.model, collection.selectSQL+" AND slug=$1"))
		mux.HandleFunc(route+"/{slug}/games", func(w http.ResponseWriter, r *http.Request) {
			p, ok := parsePage(w, r, 24, collection.gameKey)
			if !ok {
				return
			}
			rows, err := api.query(r.Context(), collection.selectSQL+" AND slug=$1", r.PathValue("slug"))
			if err != nil {
				failure(w, err)
				return
			}
			if len(rows) == 0 {
				notFound(w, collection.model)
				return
			}
			api.list(w, r, p, "SELECT "+gameFields+gameTables+collection.gameFilter, "g.id", rows[0]["id"])
		})
	}
}
