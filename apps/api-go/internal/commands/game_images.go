package commands

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"net/http"

	"github.com/jackc/pgx/v5"
)

const gameImageOwner = `imageable_type='App\Models\Game' AND imageable_id=$1`

// The caller locks the parent game. Clear the old primary first because
// PostgreSQL enforces a partial unique index on primary images.
func markPrimary(ctx context.Context, tx pgx.Tx, game, image int64) error {
	_, err := tx.Exec(ctx, "UPDATE images SET is_primary=false,updated_at=now() WHERE "+gameImageOwner+" AND is_primary AND id<>$2", game, image)
	if err != nil || image == 0 {
		return err
	}
	tag, err := tx.Exec(ctx, "UPDATE images SET is_primary=true,updated_at=now() WHERE "+gameImageOwner+" AND id=$2", game, image)
	if err != nil {
		return err
	}
	if tag.RowsAffected() != 1 {
		return missingRow("Image", "")
	}
	return nil
}

func setImageURL(ctx context.Context, tx pgx.Tx, game int64, url string) error {
	if url == "" {
		return markPrimary(ctx, tx, game, 0)
	}
	var image int64
	err := tx.QueryRow(ctx, `SELECT id FROM images WHERE `+gameImageOwner+`
 AND EXISTS(SELECT 1 FROM image_variants v WHERE v.image_id=images.id AND v.url=$2)
 ORDER BY is_primary DESC,id LIMIT 1`, game, url).Scan(&image)
	if errors.Is(err, pgx.ErrNoRows) {
		err = tx.QueryRow(ctx, `INSERT INTO images(imageable_type,imageable_id,is_primary,created_at,updated_at)
  VALUES('App\Models\Game',$1,false,now(),now()) RETURNING id`, game).Scan(&image)
	}
	if err != nil {
		return err
	}
	_, err = tx.Exec(ctx, `INSERT INTO image_variants(image_id,url,created_at,updated_at) VALUES($1,$2,now(),now())
 ON CONFLICT(image_id,url) DO UPDATE SET width=NULL,height=NULL,updated_at=now()`, image, url)
	if err != nil {
		return err
	}
	return markPrimary(ctx, tx, game, image)
}

func (s apiService) disableGames(w http.ResponseWriter, r *http.Request) {
	if _, ok := s.adminActor(w, r); !ok {
		return
	}
	raw, err := readJSON(w, r)
	var input fields
	if err != nil || json.Unmarshal(raw, &input) != nil {
		send(w, 422, fields{"message": "Invalid request."})
		return
	}
	switch input["confirm"] {
	case true, "yes", "on", "true", "1", float64(1):
	default:
		invalid(w, "confirm", "The confirm field must be accepted.")
		return
	}
	tag, err := s.main.Exec(r.Context(), `UPDATE games g SET is_active=false,updated_at=now()
 WHERE g.is_active AND NOT EXISTS(SELECT 1 FROM images i JOIN image_variants v ON v.image_id=i.id
 WHERE i.imageable_type='App\Models\Game' AND i.imageable_id=g.id)`)
	if err != nil {
		fail(w, err)
		return
	}
	count := tag.RowsAffected()
	send(w, 200, fields{"data": fields{"disabled_games": count, "message": fmt.Sprintf("%d games without images disabled.", count)}})
}
