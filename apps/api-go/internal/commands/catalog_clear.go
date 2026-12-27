package commands

import (
	"encoding/json"
	"errors"
	"net/http"
	"strings"

	"github.com/jackc/pgx/v5"
)

func (s apiService) clearCatalog(w http.ResponseWriter, r *http.Request) {
	if _, ok := s.adminActor(w, r); !ok {
		return
	}
	data, ok := catalogInput(w, r)
	if !ok {
		return
	}
	confirm := data["confirm"]
	if str, ok := confirm.(string); ok {
		confirm = strings.TrimSpace(str)
	}
	switch confirm {
	case nil, "":
		invalid(w, "confirm", "The confirm field is required.")
		return
	case true, json.Number("1"), "1", "yes", "on", "true":
	default:
		invalid(w, "confirm", "The confirm field must be accepted.")
		return
	}
	ctx := r.Context()
	counts := fields{}
	err := pgx.BeginFunc(ctx, s.main, func(tx pgx.Tx) error {
		if _, err := tx.Exec(ctx, "LOCK TABLE media_objects IN SHARE ROW EXCLUSIVE MODE"); err != nil {
			return err
		}
		var used bool
		if err := tx.QueryRow(ctx, "SELECT EXISTS(SELECT FROM igsp_sessions)").Scan(&used); err != nil {
			return err
		}
		if used {
			return badCommand(409, "The catalog contains Tsada RGS session history. Pause the games in the provider catalog.")
		}
		for _, step := range []struct{ name, query string }{
			{"deleted_images", `DELETE FROM images WHERE imageable_type='App\Models\Game'`},
			{"deleted_games", "DELETE FROM games"},
			{"deleted_categories", "DELETE FROM categories"},
			{"deleted_publishers", "DELETE FROM publishers"},
		} {
			tag, err := tx.Exec(ctx, step.query)
			if err != nil {
				return err
			}
			counts[step.name] = tag.RowsAffected()
		}
		_, err := tx.Exec(ctx, "DELETE FROM media_uploads WHERE path LIKE 'media/games/%' OR path LIKE 'games/%'")
		return err

	})
	var conflict *catalogError
	if errors.As(err, &conflict) {
		send(w, conflict.status, conflict.body)
		return
	}
	if err != nil {
		fail(w, err)
		return
	}
	send(w, 200, fields{"data": fields{"message": "Catalog cleared successfully.", "counts": counts}})
}
