package readapi

import (
	"net/http"
	"strconv"
	"strings"
	"unicode/utf8"

	"open-casino/api-go/internal/catalogsql"
)

type referenceTable struct {
	model, columns string
	maximum        int
}

func (api catalog) registerReferenceReads(mux *routeMux) {
	api.registerAdminCatalog(mux)
	api.registerSettings(mux)
	api.registerBanners(mux)
	api.registerAdminLists(mux)
	api.registerPlayerAdmin(mux)
	api.registerAdminFinance(mux)
	api.registerSyncHistory(mux)
	api.registerProviderCache(mux)
	mux.HandleFunc("GET /api/admin/providers/cpay/currencies", api.protected(true, api.cpayCurrencies))
	mux.HandleFunc("GET /api/admin/currency-routes", api.protected(true, api.currencyRoutes))
	mux.HandleFunc("GET /api/admin/ranks", api.protected(true, api.adminRanks))
	mux.HandleFunc("GET /api/admin/ranks/{id}", api.adminDetail("CasinoRank", catalogsql.RankSelect+" WHERE id=$2", catalogsql.FrontendOrigin()))
	for table, resource := range map[string]referenceTable{
		"countries":  {"Country", "c.id,c.code,c.name,c.phone_code,c.is_restricted,c.is_enabled,c.sort_order", 500},
		"languages":  {"Language", "c.id,c.code,c.name,c.native_name,c.locale,c.is_default,c.is_enabled,c.sort_order", 500},
		"currencies": {"Currency", currencyFields + ",c.auto_create_wallets", 100},
	} {
		path := "GET /api/admin/" + table
		selectSQL := "SELECT " + resource.columns + " FROM " + table + " c"
		mux.HandleFunc(path+"/{id}", api.adminDetail(resource.model, selectSQL+" WHERE c.id=$1"))
		mux.HandleFunc(path, api.protected(true, func(w http.ResponseWriter, r *http.Request, _ identity) {
			key := "sort_order"
			if table == "languages" {
				key = "is_default"
			}
			p, ok := parseNamedPage(w, r, 20, key, "", resource.maximum)
			if !ok {
				return
			}
			direction, op := " ASC", ">"
			if p.backwards {
				direction, op = " DESC", "<"
			}
			q := historyQuery{sql: selectSQL}
			// Sorting by NOT is_default ascending keeps the mixed-direction
			// language cursor comparable as a single PostgreSQL tuple.
			order := "c.sort_order" + direction + ",c.id" + direction
			if table == "languages" {
				order = "(NOT c.is_default)" + direction + "," + order
			}
			if p.id != nil {
				keys, params := "c.sort_order,c.id", q.bind(p.sortOrder)+","+q.bind(p.id)
				if table == "languages" {
					keys = "NOT c.is_default," + keys
					params = q.bind(!p.isDefault) + "," + params
				}
				q.sql += " WHERE (" + keys + ")" + op + "(" + params + ")"
			}
			q.sql += " ORDER BY " + order + " LIMIT " + q.bind(p.size+1)
			rows, err := api.query(r.Context(), q.sql, q.args...)
			if err != nil {
				failure(w, err)
				return
			}
			p.send(w, r, rows)
		}))
	}
}

func (api catalog) registerAdminCatalog(mux *routeMux) {
	for _, item := range []struct{ path, model, id, list, detail string }{
		{"categories", "Category", "c.id",
			"SELECT " + categoryFields + catalogsql.CategoryCount + " FROM categories c",
			"SELECT " + categoryFields + catalogsql.CategoryGames + " FROM categories c"},
		{"publishers", "Publisher", "p.id",
			"SELECT " + publisherFields + catalogsql.PublisherCount + " FROM publishers p",
			"SELECT " + publisherFields + catalogsql.PublisherCount + " FROM publishers p"},
		{"games", "Game", "g.id", catalogsql.AdminGames, catalogsql.AdminGames},
		{"providers", "Provider", "p.id", catalogsql.ProviderSelect, catalogsql.ProviderSelect},
	} {
		route := "GET /api/admin/" + item.path
		mux.HandleFunc(route+"/{id}", api.adminDetail(item.model, item.detail+" WHERE "+item.id+"=$1"))
		mux.HandleFunc(route, api.protected(true, func(w http.ResponseWriter, r *http.Request, _ identity) {
			p, ok := parsePage(w, r, 20, "id")
			if !ok {
				return
			}
			sql := item.list + " WHERE true"
			if item.path != "games" {
				api.list(w, r, p, sql, item.id)
				return
			}
			query := r.URL.Query()
			search := strings.TrimSpace(query.Get("search"))
			if utf8.RuneCountInString(search) > 255 {
				invalidField(w, "search", "The search field must not be greater than 255 characters.")
				return
			}
			var active *bool
			if query.Has("is_active") {
				value := strings.TrimSpace(query.Get("is_active"))
				if value != "" && value != "1" && value != "0" {
					invalidField(w, "is_active", "The is active field must be true or false.")
					return
				}
				flag := value == "1"
				active = &flag
			}
			var id *int64
			if n, err := strconv.ParseInt(search, 10, 64); err == nil && n > 0 && !strings.HasPrefix(search, "+") {
				id = &n
			}
			sql += ` AND ($3::boolean IS NULL OR g.is_active=$3)
   AND ($4::text='%%' OR g.id=$5::bigint OR g.name ILIKE $4 OR p.name ILIKE $4 OR EXISTS(
   SELECT 1 FROM categories c JOIN category_game cg ON cg.category_id=c.id WHERE cg.game_id=g.id AND c.name ILIKE $4))`
			api.list(w, r, p, sql, item.id, active, "%"+search+"%", id)
		}))
	}
}

func (api catalog) adminDetail(model, query string, args ...any) http.HandlerFunc {
	return api.protected(true, func(w http.ResponseWriter, r *http.Request, _ identity) {
		raw := r.PathValue("id")
		id, err := strconv.ParseInt(raw, 10, 64)
		var rows []map[string]any
		if err == nil {
			rows, err = api.query(r.Context(), query, append(args, id)...)
			if err != nil {
				failure(w, err)
				return
			}
		}
		if len(rows) == 0 {
			respond(w, 404, map[string]string{"message": `No query results for model [App\Models\` + model + "] " + raw})
			return
		}
		if model == "Provider" {
			api.providers.Apply(rows[0])
		}
		respond(w, 200, map[string]any{"data": rows[0]})
	})
}

func (api catalog) adminRanks(w http.ResponseWriter, r *http.Request, _ identity) {
	p, ok := parsePage(w, r, 20, "threshold_xp")
	if !ok {
		return
	}
	q := historyQuery{sql: catalogsql.RankSelect + " WHERE true", args: []any{catalogsql.FrontendOrigin()}}
	if params := r.URL.Query(); params.Has("is_active") {
		value := strings.TrimSpace(params.Get("is_active"))
		if value != "" && value != "1" && value != "0" {
			invalidField(w, "is_active", "The is active field must be true or false.")
			return
		}
		q.sql += " AND is_active=" + q.bind(value == "1")
	}
	direction, op := " ASC", ">"
	if p.backwards {
		direction, op = " DESC", "<"
	}
	if p.id != nil {
		q.sql += " AND (threshold_xp,id)" + op + "(" + q.bind(p.sortOrder) + "," + q.bind(p.id) + ")"
	}
	q.sql += " ORDER BY threshold_xp" + direction + ",id" + direction + " LIMIT " + q.bind(p.size+1)
	rows, err := api.query(r.Context(), q.sql, q.args...)
	if err != nil {
		failure(w, err)
		return
	}
	p.send(w, r, rows)
}
