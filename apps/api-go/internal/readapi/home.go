package readapi

import (
	"encoding/json"
	"net/http"
)

const favoriteSettings = `'favorites_enabled','favorites_order','favorites_games_limit'`

// Project only the settings exposed by HomeResource. Other groups can contain
// operator configuration and must never be serialized into public responses.
const homeSettings = `
SELECT json_object_agg(name, payload) FILTER (WHERE "group"='general'),
       json_object_agg(name, payload) FILTER (WHERE "group"='lobby')
FROM settings
WHERE ("group"='general' AND name IN ('name','horizontal_logo_url','square_logo_url'))
   OR ("group"='lobby' AND name IN ('category_rows_count','categories_menu_limit',
       'category_row_games_limit','categories_menu_order','publishers_menu_limit','publishers_menu_order',
       ` + favoriteSettings + `))
HAVING count(*) FILTER (WHERE "group"='lobby')=9`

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
	var lobby struct {
		CategoryRows        int  `json:"category_rows_count"`
		CategoryLimit       int  `json:"category_row_games_limit"`
		CategoriesMenuLimit int  `json:"categories_menu_limit"`
		CategoriesOrder     int  `json:"categories_menu_order"`
		PublishersLimit     int  `json:"publishers_menu_limit"`
		PublishersOrder     int  `json:"publishers_menu_order"`
		FavoritesEnabled    bool `json:"favorites_enabled"`
		FavoritesOrder      int  `json:"favorites_order"`
		FavoritesLimit      int  `json:"favorites_games_limit"`
	}
	err := api.db.QueryRow(ctx, homeSettings).Scan(&general, &lobby)
	if err != nil || general == nil {
		failure(w, err)
		return
	}
	categories, err := api.query(ctx, homeCategories, lobby.CategoryRows, lobby.CategoryLimit)
	if err != nil {
		failure(w, err)
		return
	}
	publishers, err := api.query(ctx, "SELECT "+publisherFields+" FROM publishers p WHERE "+visiblePublisher+" ORDER BY p.name, p.id LIMIT $1", lobby.PublishersLimit)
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
