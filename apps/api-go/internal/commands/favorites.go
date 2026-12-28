package commands

import (
	"context"
	"encoding/json"
	"errors"
	"net/http"
	"strconv"
	"strings"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/catalogsql"
)

func (s apiService) favoritesPlayer(w http.ResponseWriter, r *http.Request, bucket string) (int64, bool) {
	w.Header().Set("Cache-Control", "private, no-store")
	actor, ok := s.playerAccess(w, r)
	if !ok {
		return 0, false
	}
	if actor.Role != "player" {
		send(w, 403, fields{"message": "Forbidden."})
		return 0, false
	}
	return actor.ID, s.allowRequest(w, r, actor.ID, bucket, 60)
}

func (s apiService) favorite(w http.ResponseWriter, r *http.Request) {
	user, ok := s.favoritesPlayer(w, r, "favorites")
	if !ok {
		return
	}
	raw := r.PathValue("game")
	game, err := strconv.ParseInt(raw, 10, 64)
	if err != nil || game <= 0 || strconv.FormatInt(game, 10) != raw {
		send(w, 404, fields{"message": "Game unavailable."})
		return
	}
	surface := r.URL.Query().Get("surface")
	switch surface {
	case "game_details", "favorites", "search", "lobby":
	default:
		surface = "unknown"
	}
	save := r.Method == http.MethodPut
	ctx := r.Context()
	err = pgx.BeginFunc(ctx, s.main, func(tx pgx.Tx) error {
		return s.setFavorite(ctx, tx, user, game, save, surface, strings.ToUpper(strings.TrimSpace(r.Header.Get("CF-IPCountry"))))
	})
	if errors.Is(err, pgx.ErrNoRows) {
		send(w, 404, fields{"message": "Game unavailable."})
		return
	}
	if err != nil {
		fail(w, err)
		return
	}
	send(w, 200, fields{"data": fields{"game_id": game, "saved": save}})
}

func (s apiService) setFavorite(ctx context.Context, tx pgx.Tx, user, game int64, save bool, surface, country string) error {
	query := "DELETE FROM player_game_favorites WHERE user_id=$1 AND game_id=$2"
	kind := "game.favorite.removed"
	if save {
		var id int64
		if err := tx.QueryRow(ctx, "SELECT g.id FROM games g WHERE g.id=$1 AND "+catalogsql.FavoriteVisible+" FOR SHARE OF g", game, s.favoriteOperator(), country).Scan(&id); err != nil {
			return err
		}
		query = "INSERT INTO player_game_favorites(user_id,game_id) VALUES($1,$2) ON CONFLICT DO NOTHING"
		kind = "game.favorite.added"
	}
	tag, err := tx.Exec(ctx, query, user, game)
	if err != nil || tag.RowsAffected() == 0 {
		return err
	}
	// Analytics only. Never enqueue bonus rules or admin broadcasts for a bookmark.
	_, err = tx.Exec(ctx, `INSERT INTO events(event_id,event_type,user_id,timestamp,event_details,source,created_at,updated_at)
 VALUES(gen_random_uuid(),$1,$2,now(),json_build_object('version',1,'game_id',$3::bigint,
 'publisher_id',(SELECT publisher_id FROM games WHERE id=$3),'surface',$4::text),'player_favorites',now(),now())`, kind, user, game, surface)
	return err
}

func (s apiService) favoriteOperator() string {
	if s.runtime.RGS != nil {
		return s.runtime.RGS.Operator
	}
	return ""
}

// Only non-authoritative UI signals go through this endpoint. A client cannot
// produce a state transition, choose another player or submit arbitrary fields.
func (s apiService) favoriteVisit(w http.ResponseWriter, r *http.Request) {
	user, ok := s.favoritesPlayer(w, r, "favorites_ui")
	if !ok {
		return
	}
	if len(s.runtime.TrackingToken) < 32 || r.Header.Get("DNT") == "1" || r.Header.Get("Sec-GPC") == "1" {
		w.WriteHeader(http.StatusNoContent)
		return
	}
	var in struct {
		Surface  string `json:"surface"`
		Position int    `json:"position"`
		Count    int    `json:"visible_games_count"`
		Kind     string `json:"event_type"`
		Game     int64  `json:"game_id"`
		Request  string `json:"request_id"`
	}
	raw, err := readJSON(w, r)
	if err != nil || json.Unmarshal(raw, &in) != nil || !uuidPattern.MatchString(in.Request) {
		send(w, 422, fields{"message": "Invalid favorites event."})
		return
	}
	if in.Surface == "" {
		in.Surface = "account"
	}
	open := in.Kind == "favorites.game.opened" && in.Game > 0
	view := in.Kind == "favorites.viewed" && in.Game == 0
	all := in.Kind == "favorites.see_all.clicked" && in.Game == 0
	valid := false
	switch in.Surface {
	case "account":
		valid = (view || open) && in.Position == 0 && in.Count == 0
	case "search":
		valid = open && in.Position == 0 && in.Count == 0
	case "lobby":
		valid = in.Count >= 1 && in.Count <= 20 &&
			((view || all) && in.Position == 0 || open && in.Position >= 1 && in.Position <= in.Count)
	}
	if !valid {
		send(w, 422, fields{"message": "Invalid favorites event."})
		return
	}
	country := strings.ToUpper(strings.TrimSpace(r.Header.Get("CF-IPCountry")))
	_, err = s.main.Exec(r.Context(), `INSERT INTO events(event_id,event_type,user_id,timestamp,event_details,source,created_at,updated_at)
 SELECT gen_random_uuid(),$4,$1,now(),json_strip_nulls(json_build_object('version',1,'surface',$7::text,
 'position',nullif($8::int,0),'visible_games_count',nullif($9::int,0),
 'request_id',$5::uuid,'game_id',nullif($6::bigint,0))),'favorites_ui',now(),now()
 WHERE $6=0 OR EXISTS(SELECT FROM player_game_favorites f JOIN games g ON g.id=f.game_id
 WHERE f.user_id=$1 AND f.game_id=$6 AND `+catalogsql.FavoriteVisible+`)
 ON CONFLICT DO NOTHING`, user, s.favoriteOperator(), country, in.Kind, in.Request, in.Game, in.Surface, in.Position, in.Count)
	if err != nil {
		fail(w, err)
		return
	}
	w.WriteHeader(http.StatusNoContent)
}
