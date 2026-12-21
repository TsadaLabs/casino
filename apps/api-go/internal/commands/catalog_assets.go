package commands

import (
	"context"
	"encoding/json"
	"errors"
	"net/url"
	"regexp"
	"slices"
	"strings"
	"unicode/utf8"

	"github.com/jackc/pgx/v5"
)

type catalogCategory struct{ Code, Name string }

var catalogCode = regexp.MustCompile(`^[a-z0-9]+(-[a-z0-9]+)*$`)

var catalogTypeNames = map[string]string{
	"slots": "Slots", "casino": "Casino", "instant-win": "Instant Win", "live-casino": "Live Casino",
	"scratchcards": "Scratchcards", "table-games": "Table Games", "blackjack": "Blackjack",
	"roulette": "Roulette", "baccarat": "Baccarat", "crash": "Crash", "video-poker": "Video Poker",
	"poker": "Poker", "bingo": "Bingo", "keno": "Keno",
}

// Explicit categories, including an empty list, take priority over the legacy type.
func catalogCategories(row fields) ([]catalogCategory, error) {
	if value, present := row["categories"]; present {
		entries, ok := value.([]any)
		if !ok {
			return nil, invalidPage
		}
		var out []catalogCategory
		seen := map[string]bool{}
		for _, entry := range entries {
			obj, _ := entry.(map[string]any)
			code, name := fieldText(obj, "code"), fieldText(obj, "name")
			if len(code) > 100 || !catalogCode.MatchString(code) || name == "" || utf8.RuneCountInString(name) > 255 {
				return nil, invalidPage
			}
			if !seen[code] {
				out = append(out, catalogCategory{code, name})
				seen[code] = true
			}
		}
		return out, nil
	}
	kind := strings.ToLower(fieldText(row, "game_type"))
	kind = strings.NewReplacer(" ", "-", "_", "-").Replace(kind)
	switch kind {
	case "slot", "slots", "video-slot", "video-slots":
		kind = "slots"
	case "scratchcard", "scratch-cards":
		kind = "scratchcards"
	case "table-game":
		kind = "table-games"
	case "instant-win-games":
		kind = "instant-win"
	case "live":
		kind = "live-casino"
	case "crash-game", "crash-games":
		kind = "crash"
	}
	name := catalogTypeNames[kind]
	if name == "" {
		return nil, nil
	}
	return []catalogCategory{{kind, name}}, nil
}

func syncCatalogCategories(ctx context.Context, tx pgx.Tx, game int64, items []catalogCategory, previous []string) ([]string, error) {
	codes := make([]string, 0, len(items))
	for _, item := range items {
		codes = append(codes, item.Code)
		// An absent link for a previously imported code was removed by an editor.
		if slices.Contains(previous, item.Code) {
			continue
		}
		var category int64
		err := tx.QueryRow(ctx, `SELECT id FROM categories WHERE gamingdbx_code=$1`, item.Code).Scan(&category)
		if errors.Is(err, pgx.ErrNoRows) {
			err = tx.QueryRow(ctx, `INSERT INTO categories(name,slug,gamingdbx_code,created_at,updated_at) VALUES($1,$2,$2,now(),now())
      ON CONFLICT(slug) DO UPDATE SET gamingdbx_code=excluded.gamingdbx_code WHERE categories.gamingdbx_code IS NULL RETURNING id`, item.Name, item.Code).Scan(&category)
		}
		if err != nil {
			return nil, err
		}
		if _, err = tx.Exec(ctx, `INSERT INTO category_game(category_id,game_id,from_gamingdbx) VALUES($1,$2,true) ON CONFLICT DO NOTHING`, category, game); err != nil {
			return nil, err
		}
	}
	if len(previous) > 0 {
		if _, err := tx.Exec(ctx, `DELETE FROM category_game cg USING categories c WHERE cg.game_id=$1 AND cg.from_gamingdbx AND cg.category_id=c.id AND NOT(c.gamingdbx_code=ANY($2::text[]))`, game, codes); err != nil {
			return nil, err
		}
	}
	return codes, nil
}

// V1 original artwork can be relative to the GamingDBX website, not the casino.
func catalogURL(raw string) string {
	if strings.HasPrefix(raw, "/") && !strings.HasPrefix(raw, "//") {
		raw = "https://gamingdbx.com" + raw
	}
	u, err := url.Parse(raw)
	if err != nil || u.Hostname() == "" || u.User != nil || u.Scheme != "https" || strings.Contains(raw, "\\") || len(raw) > 2048 {
		return ""
	}
	return raw
}

type catalogVariant struct {
	URL    string `json:"url"`
	Width  int    `json:"width"`
	Height int    `json:"height"`
}
type catalogCover struct {
	Format   string
	Variants []catalogVariant
}

func catalogCovers(row fields) []catalogCover {
	covers, _ := row["covers"].(map[string]any)
	var result []catalogCover
	for _, format := range []string{"2:3", "3:4", "1:1", "original"} {
		item, _ := covers[format].(map[string]any)
		raw := fieldText(item, "url")
		variants, _ := item["variants"].([]any)
		if format == "2:3" && item == nil {
			raw = fieldText(row, "vertical_image_url")
			variants, _ = row["vertical_image_variants"].([]any)
		}
		if format == "original" {
			if len(result) > 0 {
				break
			}
			raw = fieldText(row, "image_url")
		}
		cover := catalogCover{Format: format}
		seen := map[string]bool{}
		for _, entry := range variants {
			v, _ := entry.(map[string]any)
			u := catalogURL(fieldText(v, "url"))
			if u == "" || seen[u] {
				continue
			}
			seen[u] = true
			cover.Variants = append(cover.Variants, catalogVariant{u, catalogInt(v["width"]), catalogInt(v["height"])})
		}
		if u := catalogURL(raw); u != "" && !seen[u] {
			cover.Variants = append(cover.Variants, catalogVariant{URL: u})
		}
		if len(cover.Variants) > 0 {
			result = append(result, cover)
		}
	}
	return result
}

func syncCatalogCovers(ctx context.Context, tx pgx.Tx, game int64, covers []catalogCover) error {
	// Retain the last artwork while the source is regenerating it.
	if len(covers) == 0 {
		return nil
	}
	var primary string
	err := tx.QueryRow(ctx, `SELECT coalesce((SELECT coalesce(gamingdbx_format,'local') FROM images WHERE `+gameImageOwner+` AND is_primary),'')`, game).Scan(&primary)
	if err != nil {
		return err
	}
	formats := make([]string, 0, len(covers))
	for _, cover := range covers {
		formats = append(formats, cover.Format)
	}
	if _, err = tx.Exec(ctx, `DELETE FROM images WHERE `+gameImageOwner+` AND gamingdbx_format IS NOT NULL AND NOT(gamingdbx_format=ANY($2::text[]))`, game, formats); err != nil {
		return err
	}
	if primary != "local" && !slices.Contains(formats, primary) {
		primary = formats[0]
	}
	for _, cover := range covers {
		var id int64
		err = tx.QueryRow(ctx, `INSERT INTO images(imageable_type,imageable_id,is_primary,gamingdbx_format,created_at,updated_at)
     VALUES('App\Models\Game',$1,$2,$3,now(),now())
     ON CONFLICT(imageable_type,imageable_id,gamingdbx_format) WHERE gamingdbx_format IS NOT NULL
     DO UPDATE SET updated_at=now(),is_primary=excluded.is_primary RETURNING id`, game, cover.Format == primary, cover.Format).Scan(&id)
		if err != nil {
			return err
		}
		data, err := json.Marshal(cover.Variants)
		if err != nil {
			return err
		}
		_, err = tx.Exec(ctx, `WITH incoming AS (SELECT * FROM jsonb_to_recordset($2::jsonb) AS v(url text,width int,height int)),
     removed AS (DELETE FROM image_variants WHERE image_id=$1 AND url NOT IN (SELECT url FROM incoming))
     INSERT INTO image_variants(image_id,url,width,height,created_at,updated_at)
     SELECT $1,url,nullif(width,0),nullif(height,0),now(),now() FROM incoming
     ON CONFLICT(image_id,url) DO UPDATE SET width=excluded.width,height=excluded.height,updated_at=now()
       WHERE (image_variants.width,image_variants.height) IS DISTINCT FROM (excluded.width,excluded.height)`, id, data)
		if err != nil {
			return err
		}
	}
	return nil
}
