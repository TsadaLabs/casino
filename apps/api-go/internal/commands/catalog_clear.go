package commands

import (
	"encoding/json"
	"net/http"
	"strings"

	"github.com/jackc/pgx/v5"
)

// Only the isolated contract schema has the fake object store. Acquire it
// before touching catalog rows. Never call a cloud storage operation here.
func (s pilot) clearCatalog(w http.ResponseWriter, r *http.Request) {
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
		if s.runtime != nil {
			_, err := tx.Exec(ctx, "DELETE FROM media_uploads WHERE path LIKE 'media/games/%' OR path LIKE 'games/%'")
			return err
		}
		_, err := tx.Exec(ctx, "DELETE FROM media_objects WHERE path LIKE 'games/%'")
		return err
	})
	if err != nil {
		fail(w, err)
		return
	}
	send(w, 200, fields{"data": fields{"message": "Catalog cleared successfully.", "counts": counts}})
}
