package readapi

import (
	"net/http"
	"strconv"
	"strings"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/catalogsql"
)

const favoritesFrom = ` FROM player_game_favorites f JOIN games g ON g.id=f.game_id
 WHERE f.user_id=$1 AND ` + catalogsql.FavoriteVisible

func (api catalog) favorites(w http.ResponseWriter, r *http.Request, actor identity) {
	if actor.Role != "player" {
		respond(w, 403, map[string]string{"message": "Forbidden."})
		return
	}
	p, ok := parsePage(w, r, 24, "saved_at")
	if !ok {
		return
	}
	country := strings.ToUpper(strings.TrimSpace(r.Header.Get("CF-IPCountry")))
	q := historyQuery{"SELECT " + catalogsql.GameSummary + ",f.created_at AS saved_at" + favoritesFrom, []any{actor.ID, api.rgsOperator, country}}
	direction, op := " DESC", "<"
	if p.backwards {
		direction, op = " ASC", ">"
	}
	if p.id != nil {
		q.sql += " AND (f.created_at,f.game_id)" + op + "(" + q.bind(p.created) + "::timestamptz," + q.bind(p.id) + "::bigint)"
	}
	q.sql += " ORDER BY f.created_at" + direction + ",f.game_id" + direction + " LIMIT " + q.bind(p.size+1)
	rows, err := api.query(r.Context(), q.sql, q.args...)
	if err != nil {
		failure(w, err)
		return
	}
	p.send(w, r, rows)
}

func (api catalog) favoriteStatus(w http.ResponseWriter, r *http.Request, actor identity) {
	if actor.Role != "player" {
		respond(w, 403, map[string]string{"message": "Forbidden."})
		return
	}
	raw := strings.Split(r.URL.Query().Get("game_ids"), ",")
	if len(raw) > 50 {
		invalidField(w, "game_ids", "Select up to 50 games.")
		return
	}
	ids := make([]int64, len(raw))
	for i, item := range raw {
		id, err := strconv.ParseInt(item, 10, 64)
		if err != nil || id <= 0 || strconv.FormatInt(id, 10) != item {
			invalidField(w, "game_ids", "Provide positive game IDs separated by commas.")
			return
		}
		ids[i] = id
	}
	country := strings.ToUpper(strings.TrimSpace(r.Header.Get("CF-IPCountry")))
	rows, err := api.db.Query(r.Context(), "SELECT g.id"+favoritesFrom+" AND g.id=ANY($4::bigint[]) ORDER BY g.id", actor.ID, api.rgsOperator, country, ids)
	if err != nil {
		failure(w, err)
		return
	}
	saved, err := pgx.CollectRows(rows, pgx.RowTo[int64])
	if err != nil {
		failure(w, err)
		return
	}
	respond(w, 200, map[string]any{"data": saved})
}
