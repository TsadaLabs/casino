package commands

import (
	"context"
	"encoding/json"
	"errors"
	"net/http"
	"time"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/igsp"
)

const rgsSlug = "tsada-rgs"
const rgsPath = "/api/admin/providers/tsada-rgs"

func (s apiService) registerIGSP(m *routeMux) {
	m.HandleFunc("GET "+rgsPath, s.rgsAdmin)
	for _, cmd := range []string{"test", "sync", "publish", "pause"} {
		m.HandleFunc("POST "+rgsPath+"/"+cmd, s.rgsAdmin)
	}
	m.HandleFunc("POST "+igsp.Prefix+"wallet", s.rgsWallet)
}

func (s apiService) rgsAdmin(w http.ResponseWriter, r *http.Request) {
	actor, ok := s.adminActor(w, r)
	if !ok {
		return
	}
	c := s.runtime.RGS
	w.Header().Set("Cache-Control", "no-store")
	if c == nil {
		if r.Method == "GET" {
			send(w, 200, fields{"data": fields{"configured": false}})
		} else {
			send(w, 409, fields{"message": "Configure the sandbox connection on the server first."})
		}
		return
	}
	ctx, cancel := context.WithTimeout(r.Context(), 18*time.Second)
	defer cancel()
	switch r.URL.Path {
	case rgsPath + "/test", rgsPath + "/sync":
		snapshot, e := c.Catalog(ctx)
		if e != nil {
			send(w, 502, fields{"message": "Unable to verify the complete Tsada RGS catalog."})
			return
		}
		if r.URL.Path == rgsPath+"/test" {
			send(w, 200, fields{"data": fields{"studios": len(snapshot.Studios), "games": len(snapshot.Games)}})
			return
		}
		e = pgx.BeginFunc(ctx, s.main, func(tx pgx.Tx) error {
			if err := importRGS(ctx, tx, c.Operator, snapshot); err != nil {
				return err
			}
			return rgsAudit(ctx, tx, actor.ID, "sync", fields{"operator": c.Operator, "games": len(snapshot.Games)})
		})
		if e != nil {
			fail(w, e)
			return
		}
	case rgsPath + "/publish", rgsPath + "/pause":
		var input struct {
			IDs []int64 `json:"game_ids"`
		}
		raw, e := readJSON(w, r)
		if e != nil || json.Unmarshal(raw, &input) != nil || len(input.IDs) == 0 || len(input.IDs) > 1000 {
			invalid(w, "game_ids", "Select between 1 and 1000 games.")
			return
		}
		publish := r.URL.Path == rgsPath+"/publish"
		e = pgx.BeginFunc(ctx, s.main, func(tx pgx.Tx) error {
			tag, err := tx.Exec(ctx, `UPDATE games g SET is_active=$1,updated_at=now() FROM igsp_games i JOIN providers p ON p.id=i.provider_id
 WHERE i.game_id=g.id AND i.operator=$2 AND g.id=ANY($3::bigint[]) AND (NOT $1 OR (i.available AND ($4 OR i.card->>'has_demo'='true') AND p.is_active AND p.slug='tsada-rgs' AND g.provider_id=p.id
 AND EXISTS(SELECT FROM game_currency gc JOIN currencies c ON c.id=gc.currency_id WHERE gc.game_id=g.id AND c.is_enabled AND c.precision=2 AND i.card->'currencies' ? c.code)))`, publish, c.Operator, input.IDs, c.TestWallet)
			if err != nil {
				return err
			}
			if tag.RowsAffected() != int64(len(input.IDs)) {
				return igsp.ErrPeer
			}
			return rgsAudit(ctx, tx, actor.ID, "publication", fields{"operator": c.Operator, "game_ids": input.IDs, "active": publish})
		})
		if errors.Is(e, igsp.ErrPeer) {
			send(w, 409, fields{"message": "Check provider, game availability and enabled currencies before publishing."})
			return
		}
		if e != nil {
			fail(w, e)
			return
		}
	}
	rows, e := s.main.Query(ctx, `SELECT g.id,g.name,g.slug,p.name AS studio,g.is_active,i.available,i.card->>'thumbnail' AS thumbnail,
 i.card->>'rtp' AS rtp,i.card->'has_demo' AS has_demo,i.synced_at,
 ARRAY(SELECT c.code FROM game_currency gc JOIN currencies c ON c.id=gc.currency_id WHERE gc.game_id=g.id AND c.is_enabled AND c.precision=2 AND i.card->'currencies' ? c.code ORDER BY c.code) AS currencies
 FROM igsp_games i JOIN games g ON g.id=i.game_id JOIN publishers p ON p.id=g.publisher_id WHERE i.operator=$1 ORDER BY g.name,g.id`, c.Operator)
	if e != nil {
		fail(w, e)
		return
	}
	games, e := pgx.CollectRows(rows, pgx.RowToMap)
	if e != nil {
		fail(w, e)
		return
	}
	send(w, 200, fields{"data": fields{"configured": true, "operator": c.Operator, "player_origin": c.Player, "test_wallet": c.TestWallet, "games": games}})
}

func rgsAudit(ctx context.Context, tx pgx.Tx, user int64, kind string, detail fields) error {
	data, _ := json.Marshal(detail)
	_, err := tx.Exec(ctx, `INSERT INTO events(event_id,event_type,user_id,timestamp,event_details,source,provider_name,created_at,updated_at)
 VALUES(gen_random_uuid(),$1,$2,now(),$3::json,'admin','tsada-rgs',now(),now())`, "igsp."+kind, user, string(data))
	return err
}

func importRGS(ctx context.Context, tx pgx.Tx, op string, cat igsp.Catalog) error {
	if _, err := tx.Exec(ctx, "SELECT pg_advisory_xact_lock(79304166)"); err != nil {
		return err
	}
	var provider int64
	if err := tx.QueryRow(ctx, `INSERT INTO providers(name,slug,type,is_active,created_at,updated_at) VALUES('Tsada RGS','tsada-rgs','game',true,now(),now())
 ON CONFLICT(slug) DO UPDATE SET slug=excluded.slug WHERE providers.type='game' RETURNING id`).Scan(&provider); err != nil {
		return err
	}
	studios := map[string]int64{}
	for id, name := range cat.Studios {
		var pub int64
		err := tx.QueryRow(ctx, "SELECT publisher_id FROM igsp_studios WHERE operator=$1 AND external_id=$2", op, id).Scan(&pub)
		if errors.Is(err, pgx.ErrNoRows) {
			if err = tx.QueryRow(ctx, "INSERT INTO publishers(name,slug,created_at,updated_at) VALUES($1,$2,now(),now()) RETURNING id", name, "rgs-"+op+"-"+id).Scan(&pub); err != nil {
				return err
			}
			_, err = tx.Exec(ctx, "INSERT INTO igsp_studios(operator,external_id,publisher_id) VALUES($1,$2,$3)", op, id, pub)
		}
		if err != nil {
			return err
		}
		// Keep editorial names when the studio renames itself.
		if _, err = tx.Exec(ctx, `UPDATE publishers p SET name=$3,updated_at=now() FROM igsp_studios s
 WHERE s.operator=$1 AND s.external_id=$2 AND p.id=s.publisher_id AND p.name=s.source_name AND p.name<>$3`, op, id, name); err != nil {
			return err
		}
		if _, err = tx.Exec(ctx, "UPDATE igsp_studios SET source_name=$3 WHERE operator=$1 AND external_id=$2", op, id, name); err != nil {
			return err
		}
		studios[id] = pub
	}
	if _, err := tx.Exec(ctx, "UPDATE igsp_games SET available=false WHERE operator=$1", op); err != nil {
		return err
	}
	for _, g := range cat.Games {
		var id int64
		var img *int64
		err := tx.QueryRow(ctx, `SELECT game_id,image_id FROM igsp_games WHERE operator=$1 AND external_id=$2`, op, g.ID).Scan(&id, &img)
		if errors.Is(err, pgx.ErrNoRows) {
			if err = tx.QueryRow(ctx, `INSERT INTO games(provider_id,publisher_id,name,slug,game_type,is_active,created_at,updated_at)
 VALUES($1,$2,$3,$4,$5,false,now(),now()) RETURNING id`, provider, studios[g.Studio], g.Name, "rgs-"+op+"-"+g.ID, g.Categories[0]).Scan(&id); err != nil {
				return err
			}
		} else if err != nil {
			return err
		}
		if _, err = tx.Exec(ctx, `UPDATE games g SET name=CASE WHEN g.name=i.card->>'name' THEN $2 ELSE g.name END,
 publisher_id=CASE WHEN g.publisher_id=old.publisher_id THEN $3 ELSE g.publisher_id END,updated_at=now()
 FROM igsp_games i JOIN igsp_studios old ON old.operator=i.operator AND old.external_id=i.card->>'provider_id'
 WHERE i.game_id=$1 AND g.id=i.game_id`, id, g.Name, studios[g.Studio]); err != nil {
			return err
		}
		if img == nil {
			if err = tx.QueryRow(ctx, `INSERT INTO images(imageable_type,imageable_id,is_primary,created_at,updated_at)
 VALUES('App\Models\Game',$1,NOT EXISTS(SELECT FROM images WHERE imageable_type='App\Models\Game' AND imageable_id=$1 AND is_primary),now(),now()) RETURNING id`, id).Scan(&img); err != nil {
				return err
			}
			_, err = tx.Exec(ctx, "INSERT INTO image_variants(image_id,url,created_at,updated_at) VALUES($1,$2,now(),now())", *img, g.Thumbnail)
		} else {
			_, err = tx.Exec(ctx, "UPDATE image_variants SET url=$2,updated_at=now() WHERE image_id=$1 AND url<>$2", *img, g.Thumbnail)
		}
		if err != nil {
			return err
		}
		raw, _ := json.Marshal(g)
		if _, err = tx.Exec(ctx, `INSERT INTO igsp_games(operator,external_id,provider_id,game_id,image_id,card,available)
 VALUES($1,$2,$3,$4,$5,$6::jsonb,true)
 ON CONFLICT(operator,external_id) DO UPDATE SET card=excluded.card,available=true,synced_at=now(),image_id=excluded.image_id`, op, g.ID, provider, id, *img, string(raw)); err != nil {
			return err
		}
		if _, err = tx.Exec(ctx, "DELETE FROM game_currency WHERE game_id=$1", id); err != nil {
			return err
		}
		if _, err = tx.Exec(ctx, `INSERT INTO game_currency(game_id,currency_id) SELECT $1,id FROM currencies WHERE code=ANY($2::text[]) AND precision=2 AND is_enabled`, id, g.Currencies); err != nil {
			return err
		}
		for _, category := range g.Categories {
			if _, err = tx.Exec(ctx, `INSERT INTO categories(name,slug,created_at,updated_at) VALUES(initcap(replace($1::text,'-',' ')),$1,now(),now()) ON CONFLICT(slug) DO NOTHING`, category); err != nil {
				return err
			}
			if _, err = tx.Exec(ctx, `INSERT INTO category_game(category_id,game_id) SELECT id,$1 FROM categories WHERE slug=$2 ON CONFLICT DO NOTHING`, id, category); err != nil {
				return err
			}
		}
	}
	_, err := tx.Exec(ctx, `UPDATE games g SET is_active=false,updated_at=now() FROM igsp_games i WHERE i.operator=$1 AND g.id=i.game_id AND g.is_active AND
 (NOT i.available OR NOT EXISTS(SELECT FROM game_currency WHERE game_id=g.id))`, op)
	return err
}
