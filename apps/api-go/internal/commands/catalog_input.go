package commands

import (
	"context"
	"encoding/json"
	"fmt"
	"net/url"
	"regexp"
	"strconv"
	"strings"
	"unicode/utf8"

	"github.com/jackc/pgx/v5"
)

var placementKey = regexp.MustCompile("^[a-z0-9_-]+$")
var rankCode = regexp.MustCompile("^[a-zA-Z0-9_-]+$")
var avatarPath = regexp.MustCompile(`^/[A-Za-z0-9._~/-]+$`)

func validationError(key, message string) error {
	return &catalogError{422, fields{"message": message, "errors": map[string][]string{key: {message}}}}
}

func (res catalogResource) validate(ctx context.Context, tx pgx.Tx, id int64, in fields) (fields, error) {
	if res.table == "providers" {
		return providerPatch(ctx, tx, id, in)
	}
	patch := fields{}
	columns := res.columns
	if res.table == "games" {
		columns = append(append([]string{}, columns...), "image_url")
	}
	for _, key := range columns {
		value, present := in[key]
		if str, ok := value.(string); ok {
			value = strings.TrimSpace(str)
			if value == "" {
				value = nil
			}
		}
		label := strings.ReplaceAll(key, "_", " ")
		bad := func(reason string) error { return validationError(key, "The "+label+" field "+reason+".") }
		required := key == "key" || key == "label" || key == "name" || key == "slug" || key == "publisher_id" || key == "code" || key == "threshold_xp"
		if id == 0 && required && value == nil {
			return nil, bad("is required")
		}
		if !present {
			continue
		}
		if value == nil && !required && key != "sort_order" && key != "is_active" && key != "include_in_bootstrap" {
			patch[key] = nil
			continue
		}
		switch key {
		case "publisher_id":
			publisher, err := strconv.ParseInt(fmt.Sprint(value), 10, 64)
			if err != nil {
				return nil, bad("must be an integer")
			}
			var valid bool
			if err = tx.QueryRow(ctx, "SELECT EXISTS(SELECT 1 FROM publishers WHERE id=$1)", publisher).Scan(&valid); err != nil {
				return nil, err
			}
			if !valid {
				return nil, validationError(key, "The selected publisher id is invalid.")
			}
			patch[key] = publisher
		case "max_items":
			n, err := strconv.Atoi(fmt.Sprint(value))
			if err != nil {
				return nil, bad("must be an integer")
			}
			if n < 1 {
				return nil, bad("must be at least 1")
			}
			if n > 100 {
				return nil, bad("must not be greater than 100")
			}
			patch[key] = n
		case "threshold_xp":
			xp, err := strconv.ParseInt(fmt.Sprint(value), 10, 64)
			if err != nil {
				return nil, bad("must be an integer")
			}
			if xp < 0 {
				return nil, bad("must be at least 0")
			}
			patch[key] = xp
		case "sort_order":
			if id == 0 && value == nil {
				continue
			}
			n, err := strconv.ParseInt(fmt.Sprint(value), 10, 32)
			if err != nil {
				return nil, bad("must be an integer")
			}
			if res.table == "casino_ranks" && n < 0 {
				return nil, bad("must be at least 0")
			}
			patch[key] = int32(n)
		case "is_active", "include_in_bootstrap":
			if id == 0 && value == nil && res.table != "banner_placements" && res.table != "banner_placement_items" {
				continue
			}
			switch value {
			case true, "1", json.Number("1"):
				patch[key] = true
			case false, "0", json.Number("0"):
				patch[key] = false
			default:
				return nil, bad("must be true or false")
			}
		case "social_links", "benefits":
			switch value.(type) {
			case []any, map[string]any:
				raw, err := json.Marshal(value)
				if err != nil {
					return nil, err
				}
				patch[key] = string(raw)
			default:
				return nil, bad("must be an array")
			}
		default:
			str, ok := value.(string)
			if !ok {
				return nil, bad("must be a string")
			}
			max := map[string]int{"key": 191, "label": 255, "name": 255, "slug": 255, "image_url": 2048, "website_url": 2048, "logo_background_color": 32, "game_type": 100}[key]
			if res.table == "casino_ranks" {
				max = map[string]int{"code": 64, "name": 128, "avatar_path": 512}[key]
			}
			if max != 0 && utf8.RuneCountInString(str) > max {
				return nil, bad(fmt.Sprintf("must not be greater than %d characters", max))
			}
			if key == "key" && !placementKey.MatchString(str) {
				return nil, bad("format is invalid")
			}
			if key == "code" {
				if !rankCode.MatchString(str) {
					return nil, bad("format is invalid")
				}
				str = strings.ToLower(str)
				var exists bool
				if err := tx.QueryRow(ctx, "SELECT EXISTS(SELECT 1 FROM casino_ranks WHERE code=$1 AND id<>$2)", str, id).Scan(&exists); err != nil {
					return nil, err
				}
				if exists {
					return nil, validationError(key, "The code has already been taken.")
				}
			}
			if key == "avatar_path" && !avatarPath.MatchString(str) {
				return nil, bad("format is invalid")
			}
			if key == "website_url" {
				u, err := url.Parse(str)
				if err != nil || u.Hostname() == "" || u.Scheme == "" {
					return nil, bad("must be a valid URL")
				}
			}
			if key == "slug" {
				var exists bool
				if err := tx.QueryRow(ctx, "SELECT EXISTS(SELECT 1 FROM "+res.table+" WHERE slug=$1 AND id<>$2)", str, id).Scan(&exists); err != nil {
					return nil, err
				}
				if exists {
					return nil, validationError(key, "The slug has already been taken.")
				}
			}
			patch[key] = str
		}
	}
	if id == 0 {
		if res.table == "categories" && patch["sort_order"] == nil {
			patch["sort_order"] = int32(100)
		}
		if res.table == "games" && patch["is_active"] == nil {
			patch["is_active"] = true
		}
	}
	if res.table == "games" {
		for _, key := range []string{"category_ids", "currency_ids"} {
			if value, ok := in[key]; ok {
				ids, err := relationIDs(ctx, tx, key, value)
				if err != nil {
					return nil, err
				}
				patch[key] = ids
			}
		}
	}
	return patch, nil
}

type catalogLink struct{ target, table, owner, related string }

var catalogLinks = map[string]catalogLink{
	"section_ids":  {target: "footer_sections"},
	"link_ids":     {target: "footer_links"},
	"banner_ids":   {"banners", "banner_placement_items", "placement_id", "banner_id"},
	"game_ids":     {"games", "category_game", "category_id", "game_id"},
	"category_ids": {"categories", "category_game", "game_id", "category_id"},
	"currency_ids": {"currencies", "game_currency", "game_id", "currency_id"},
}

func relationIDs(ctx context.Context, tx pgx.Tx, key string, value any) ([]int64, error) {
	items, ok := value.([]any)
	if (key == "game_ids" || key == "banner_ids" || key == "section_ids" || key == "link_ids") && (value == nil || ok && len(items) == 0) {
		return nil, validationError(key, "The "+strings.ReplaceAll(key, "_", " ")+" field is required.")
	}
	if value == nil {
		return []int64{}, nil
	}
	if !ok {
		return nil, validationError(key, "The "+strings.ReplaceAll(key, "_", " ")+" field must be an array.")
	}
	ids := make([]int64, len(items))
	seen := map[int64]int{}
	for i, item := range items {
		id, err := strconv.ParseInt(fmt.Sprint(item), 10, 64)
		if err != nil {
			field := key + "." + strconv.Itoa(i)
			return nil, validationError(field, "The "+field+" field must be an integer.")
		}
		seen[id]++
		ids[i] = id
	}
	rows, err := tx.Query(ctx, "SELECT id FROM "+catalogLinks[key].target+" WHERE id=ANY($1::bigint[]) ORDER BY id FOR KEY SHARE", ids)
	if err != nil {
		return nil, err
	}
	found, err := pgx.CollectRows(rows, pgx.RowTo[int64])
	if err != nil {
		return nil, err
	}
	exists := map[int64]bool{}
	for _, id := range found {
		exists[id] = true
	}
	invalid := map[string][]string{}
	first := ""
	for i, id := range ids {
		field := key + "." + strconv.Itoa(i)
		var issue string
		if seen[id] > 1 {
			issue = "The " + field + " field has a duplicate value."
		} else if !exists[id] {
			issue = "The selected " + field + " is invalid."
		}
		if issue != "" {
			invalid[field] = []string{issue}
			if first == "" {
				first = issue
			}
		}
	}
	if len(invalid) > 0 {
		if len(invalid) == 2 {
			first += " (and 1 more error)"
		} else if len(invalid) > 2 {
			first += fmt.Sprintf(" (and %d more errors)", len(invalid)-1)
		}
		return nil, &catalogError{422, fields{"message": first, "errors": invalid}}
	}
	return ids, nil
}

func syncLinks(ctx context.Context, tx pgx.Tx, key string, id int64, ids []int64) error {
	link := catalogLinks[key]
	_, err := tx.Exec(ctx, "DELETE FROM "+link.table+" WHERE "+link.owner+"=$1 AND NOT ("+link.related+"=ANY($2::bigint[]))", id, ids)
	if err != nil {
		return err
	}
	_, err = tx.Exec(ctx, "INSERT INTO "+link.table+"("+link.owner+","+link.related+") SELECT $1,unnest($2::bigint[]) ON CONFLICT DO NOTHING", id, ids)
	return err
}

type fieldErrors struct {
	messages map[string][]string
	first    string
	count    int
}

func (v *fieldErrors) add(key, msg string) {
	if v.count == 0 {
		v.first = msg
		v.messages = make(map[string][]string)
	}
	v.messages[key] = append(v.messages[key], msg)
	v.count++
}
func (v fieldErrors) err() error {
	if v.count == 0 {
		return nil
	}
	msg := v.first
	if v.count == 2 {
		msg += " (and 1 more error)"
	} else if v.count > 2 {
		msg += fmt.Sprintf(" (and %d more errors)", v.count-1)
	}
	return &catalogError{422, fields{"message": msg, "errors": v.messages}}
}
