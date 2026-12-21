package commands

import (
	"context"
	"encoding/json"
	"time"

	"github.com/jackc/pgx/v5"
)

// In the worker's pgx exec mode, query parameter types are not described
// before encoding. Pass JSON as text for the explicit ::jsonb casts.
func catalogJSON(value any) (*string, error) {
	raw, err := json.Marshal(value)
	if err != nil || string(raw) == "null" {
		return nil, err
	}
	text := string(raw)
	return &text, nil
}

func catalogTimestamp(row fields) *time.Time {
	t, err := time.Parse(time.RFC3339Nano, fieldText(row, "updated_at"))
	if err != nil {
		return nil
	}
	t = t.UTC()
	return &t
}

func importStudio(ctx context.Context, tx pgx.Tx, run int64, row fields) error {
	uuid, name, slug := fieldText(row, "uuid"), fieldText(row, "name"), fieldText(row, "slug")
	logo, site := catalogURL(fieldText(row, "logo_url")), catalogURL(fieldText(row, "website_url"))
	links, _ := row["social_links"].(map[string]any)
	for k, v := range links {
		raw, _ := v.(string)
		if catalogURL(raw) == "" {
			links[k] = nil
		}
	}
	social, err := catalogJSON(links)
	if err != nil {
		return err
	}
	var id int64
	var managed bool
	err = tx.QueryRow(ctx, `SELECT coalesce(s.publisher_id,p.id,0),coalesce(s.is_publisher_managed,false)
 FROM (SELECT 1) seed LEFT JOIN gamingdbx_studios s ON s.uuid=$1::uuid LEFT JOIN publishers p ON p.slug=$2`, uuid, slug).Scan(&id, &managed)
	if err != nil {
		return err
	}
	if id == 0 {
		managed = true
		if err = tx.QueryRow(ctx, `INSERT INTO publishers(name,slug,created_at,updated_at) VALUES($1,$2,now(),now()) RETURNING id`, name, slug).Scan(&id); err != nil {
			return err
		}
	}
	// Only refresh fields that still match their last source value. Older imports
	// have no publisher ownership flag, so their existing names are kept.
	_, err = tx.Exec(ctx, `UPDATE publishers p SET
 name=CASE WHEN s.is_publisher_managed AND p.name=s.name THEN $3 ELSE p.name END,
 about=CASE WHEN p.about IS NOT DISTINCT FROM s.about THEN $4 ELSE p.about END,
 website_url=CASE WHEN p.website_url IS NOT DISTINCT FROM s.website_url THEN nullif($5,'') ELSE p.website_url END,
 image_url=CASE WHEN p.image_url IS NOT DISTINCT FROM s.logo_url THEN nullif($6,'') ELSE p.image_url END,
 logo_background_color=CASE WHEN p.logo_background_color IS NOT DISTINCT FROM s.logo_background_color THEN $7 ELSE p.logo_background_color END,
 social_links=CASE WHEN p.social_links IS NOT DISTINCT FROM s.social_links THEN $8::jsonb ELSE p.social_links END,
 updated_at=now() FROM (SELECT 1) seed LEFT JOIN gamingdbx_studios s ON s.uuid=$2::uuid WHERE p.id=$1`,
		id, uuid, name, row["about"], site, logo, row["logo_background_color"], social)
	if err != nil {
		return err
	}
	_, err = tx.Exec(ctx, `INSERT INTO gamingdbx_studios(uuid,publisher_id,last_seen_run_id,name,slug,source_payload_hash,
 about,website_url,logo_url,logo_background_color,social_links,source_updated_at,is_publisher_managed,synced_at,created_at,updated_at)
 VALUES($1::uuid,$2,$3,$4,$5,$6,$7,nullif($8,''),nullif($9,''),$10,$11::jsonb,$12,$13,now(),now(),now())
 ON CONFLICT(uuid) DO UPDATE SET publisher_id=excluded.publisher_id,name=excluded.name,slug=excluded.slug,
 about=excluded.about,website_url=excluded.website_url,logo_url=excluded.logo_url,logo_background_color=excluded.logo_background_color,
 social_links=excluded.social_links,source_updated_at=excluded.source_updated_at,is_publisher_managed=excluded.is_publisher_managed,
 last_seen_run_id=excluded.last_seen_run_id,source_payload_hash=excluded.source_payload_hash,is_active=true,tombstoned_at=NULL,synced_at=now(),updated_at=now()`,
		uuid, id, run, name, slug, feedHash(row), row["about"], site, logo, row["logo_background_color"], social, catalogTimestamp(row), managed)
	return err
}

func importGame(ctx context.Context, tx pgx.Tx, run int64, row fields, progress *catalogProgress) error {
	uuid, name, slug := fieldText(row, "uuid"), fieldText(row, "name"), fieldText(row, "slug")
	studio, public := fieldText(row, "studio_uuid"), fieldText(row, "public_slug", "slug")
	var publisher, game int64
	var managed, collision bool
	var previous []string
	err := tx.QueryRow(ctx, `SELECT s.publisher_id,coalesce(d.game_id,
 CASE WHEN g.publisher_id=s.publisher_id AND NOT EXISTS(SELECT 1 FROM gamingdbx_games WHERE game_id=g.id) THEN g.id END,0),
 coalesce(d.is_game_managed,false),g.id IS NOT NULL,CASE WHEN d.game_id IS NOT NULL THEN d.category_codes END
 FROM gamingdbx_studios s LEFT JOIN gamingdbx_games d ON d.uuid=$2::uuid LEFT JOIN games g ON g.slug=$3
 WHERE s.uuid=$1::uuid AND s.is_active`, studio, uuid, public).Scan(&publisher, &game, &managed, &collision, &previous)
	if err != nil {
		return err
	}
	if game == 0 {
		managed = true
		localSlug := public
		if collision {
			localSlug = "gamingdbx-" + uuid
		}
		err = tx.QueryRow(ctx, `INSERT INTO games(publisher_id,name,slug,description,game_type,is_active,created_at,updated_at)
    VALUES($1,$2,$3,$4,$5,false,now(),now()) RETURNING id`, publisher, name, localSlug, row["description"], row["game_type"]).Scan(&game)
		progress.Created++
	} else {
		progress.Matched++
		// Lock the game before changing images. Never touch availability, local URLs,
		// currencies, launch providers, or editorial overrides.
		_, err = tx.Exec(ctx, `UPDATE games g SET
    name=CASE WHEN d.is_game_managed AND g.name=d.name THEN $3 ELSE g.name END,
    publisher_id=CASE WHEN d.is_game_managed AND g.publisher_id=old.publisher_id THEN $4 ELSE g.publisher_id END,
    description=CASE WHEN g.description IS NOT DISTINCT FROM d.description THEN $5 ELSE g.description END,
    game_type=CASE WHEN g.game_type IS NOT DISTINCT FROM d.game_type THEN $6 ELSE g.game_type END,updated_at=now()
    FROM (SELECT 1) seed LEFT JOIN gamingdbx_games d ON d.uuid=$2::uuid
    LEFT JOIN gamingdbx_studios old ON old.uuid=d.studio_uuid WHERE g.id=$1`, game, uuid, name, publisher, row["description"], row["game_type"])
	}
	if err != nil {
		return err
	}
	categories, err := catalogCategories(row)
	if err != nil {
		return err
	}
	codes, err := syncCatalogCategories(ctx, tx, game, categories, previous)
	if err != nil {
		return err
	}
	covers := catalogCovers(row)
	if err = syncCatalogCovers(ctx, tx, game, covers); err != nil {
		return err
	}
	vertical := catalogURL(fieldText(row, "vertical_image_url"))
	var variants []catalogVariant
	if len(covers) > 0 && covers[0].Format == "2:3" {
		variants = covers[0].Variants
		if vertical == "" {
			vertical = variants[0].URL
		}
	}
	artwork, err := catalogJSON(variants)
	if err != nil {
		return err
	}
	_, err = tx.Exec(ctx, `INSERT INTO gamingdbx_games(uuid,studio_uuid,game_id,last_seen_run_id,is_game_managed,name,slug,public_slug,source_payload_hash,
 description,game_type,image_url,vertical_image_url,vertical_image_variants,source_updated_at,category_codes,synced_at,created_at,updated_at)
 VALUES($1::uuid,$2::uuid,$3,$4,$5,$6,$7,$8,$9,$10,$11,nullif($12,''),nullif($13,''),$14::jsonb,$15,$16,now(),now(),now())
 ON CONFLICT(uuid) DO UPDATE SET studio_uuid=excluded.studio_uuid,game_id=excluded.game_id,is_game_managed=excluded.is_game_managed,
 name=excluded.name,slug=excluded.slug,public_slug=excluded.public_slug,description=excluded.description,game_type=excluded.game_type,
 image_url=excluded.image_url,vertical_image_url=excluded.vertical_image_url,vertical_image_variants=excluded.vertical_image_variants,
 source_updated_at=excluded.source_updated_at,category_codes=excluded.category_codes,last_seen_run_id=excluded.last_seen_run_id,
 source_payload_hash=excluded.source_payload_hash,is_active=true,tombstoned_at=NULL,synced_at=now(),updated_at=now()`,
		uuid, studio, game, run, managed, name, slug, public, feedHash(row), row["description"], row["game_type"], catalogURL(fieldText(row, "image_url")), vertical, artwork, catalogTimestamp(row), codes)
	return err
}
