package readapi

import (
	"encoding/json"
	"net/http"
)

// Project only the settings exposed by HomeResource. Other groups can contain
// operator configuration and must never be serialized into public responses.
const homeSettings = `
SELECT json_object_agg(name, payload) FILTER (WHERE "group"='general'),
       json_object_agg(name, payload) FILTER (WHERE "group"='lobby')
FROM settings
WHERE ("group"='general' AND name IN ('name','horizontal_logo_url','square_logo_url'))
   OR ("group"='lobby' AND name IN ('category_rows_count','categories_menu_limit',
       'category_row_games_limit','categories_menu_order','publishers_menu_limit','publishers_menu_order'))`

const homeCategories = "SELECT " + categoryFields + `,
    ARRAY(SELECT row_to_json(item) FROM (
        SELECT ` + gameFields + gameTables + `
          AND EXISTS (SELECT 1 FROM category_game cg WHERE cg.category_id=c.id AND cg.game_id=g.id)
        ORDER BY g.name, g.id LIMIT $2
    ) item) AS games
    FROM categories c WHERE ` + visibleCategory + ` ORDER BY c.sort_order, c.name, c.id LIMIT $1`

func (api catalog) home(w http.ResponseWriter, r *http.Request) {
	ctx := r.Context()
	var general json.RawMessage
	var lobby map[string]int
	err := api.db.QueryRow(ctx, homeSettings).Scan(&general, &lobby)
	if err != nil || len(lobby) != 6 || general == nil {
		failure(w, err)
		return
	}
	categories, err := api.query(ctx, homeCategories, lobby["category_rows_count"], lobby["category_row_games_limit"])
	if err != nil {
		failure(w, err)
		return
	}
	publishers, err := api.query(ctx, "SELECT "+publisherFields+" FROM publishers p WHERE "+visiblePublisher+" ORDER BY p.name, p.id LIMIT $1", lobby["publishers_menu_limit"])
	if err != nil {
		failure(w, err)
		return
	}
	respond(w, 200, map[string]any{"data": map[string]any{
		"categories": categories,
		"publishers": publishers,
		"settings":   map[string]any{"general": general, "lobby": lobby},
	}})
}
