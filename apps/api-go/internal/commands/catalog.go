package commands

import (
	"bytes"
	"context"
	"encoding/json"
	"errors"
	"net/http"
	"strconv"
	"strings"

	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgconn"
	"open-casino/api-go/internal/catalogsql"
)

// Every identifier and projection here is a constant. Client keys are never
// interpolated into a query. Relations are applied before reading the result.
type catalogResource struct {
	table, model string
	columns      []string
}

var (
	placementResource = catalogResource{"banner_placements", "BannerPlacement", []string{"key", "label", "is_active", "include_in_bootstrap", "max_items"}}
	rankResource      = catalogResource{"casino_ranks", "CasinoRank", []string{"code", "name", "threshold_xp", "sort_order", "is_active", "benefits", "avatar_path"}}
	categoryResource  = catalogResource{"categories", "Category", []string{"name", "slug", "image_url", "sort_order"}}
	publisherResource = catalogResource{"publishers", "Publisher", []string{"name", "slug", "image_url", "about", "website_url", "logo_background_color", "social_links"}}
	gameResource      = catalogResource{"games", "Game", []string{"publisher_id", "name", "slug", "description", "game_type", "is_active"}}
)

func (s apiService) registerCatalog(mux *routeMux) {
	for _, pattern := range []string{"POST /api/admin/banners", "PUT /api/admin/banners/{id}", "DELETE /api/admin/banners/{id}", "POST /api/admin/banners/{id}/activate", "POST /api/admin/banners/{id}/deactivate"} {
		mux.HandleFunc(pattern, s.bannerMutation)
	}
	for _, res := range []catalogResource{categoryResource, publisherResource, gameResource, rankResource, placementResource, providerResource} {
		path := "/api/admin/" + strings.ReplaceAll(res.table, "_", "-")
		if res.table == "casino_ranks" {
			path = "/api/admin/ranks"
		}
		handle := func(w http.ResponseWriter, r *http.Request) { s.catalogMutation(w, r, res) }
		mux.HandleFunc("POST "+path, handle)
		for _, method := range []string{"PATCH", "PUT", "DELETE"} {
			mux.HandleFunc(method+" "+path+"/{id}", handle)
		}
	}
	for _, pattern := range []string{"POST /api/admin/banner-placements/{id}/banners", "POST /api/admin/banner-placements/{id}/banners/reorder", "PUT /api/admin/banner-placements/{id}/banners/{banner}", "DELETE /api/admin/banner-placements/{id}/banners/{banner}"} {
		mux.HandleFunc(pattern, s.placementItem)
	}
	mux.HandleFunc("PUT /api/admin/categories/{id}/games", func(w http.ResponseWriter, r *http.Request) { s.catalogMutation(w, r, categoryResource) })
	mux.HandleFunc("PUT /api/admin/games/{id}/images/{image}/primary", func(w http.ResponseWriter, r *http.Request) { s.catalogMutation(w, r, gameResource) })
	mux.HandleFunc("POST /api/admin/games/disable-without-images", s.disableGames)
}

type catalogError struct {
	status int
	body   fields
}

func (e *catalogError) Error() string { return "catalog request rejected" }
func missingRow(model, raw string) error {
	suffix := "."
	if raw != "" {
		suffix = " " + raw
	}
	return &catalogError{404, fields{"message": `No query results for model [App\Models\` + model + "]" + suffix}}
}

func catalogInput(w http.ResponseWriter, r *http.Request) (fields, bool) {
	var in fields
	raw, err := readJSON(w, r)
	if string(raw) == "[]" {
		raw = []byte("{}")
	}
	decoder := json.NewDecoder(bytes.NewReader(raw))
	decoder.UseNumber()
	if err != nil || decoder.Decode(&in) != nil || in == nil {
		send(w, 422, fields{"message": "Invalid request."})
		return nil, false
	}
	return in, true
}

func (s apiService) catalogMutation(w http.ResponseWriter, r *http.Request, res catalogResource) {
	if _, ok := s.adminActor(w, r); !ok {
		return
	}
	ctx := r.Context()
	ctx = context.WithValue(ctx, deliveryContext{}, s.runtime)

	var in fields
	if r.Method != "DELETE" && r.PathValue("image") == "" {
		var ok bool
		if in, ok = catalogInput(w, r); !ok {
			return
		}
	}
	var result map[string]any
	create := r.Method == "POST"
	syncGames := !create && strings.HasSuffix(r.URL.Path, "/games")
	err := pgx.BeginFunc(ctx, s.main, func(tx pgx.Tx) error {
		var id int64
		if !create {
			raw := r.PathValue("id")
			parsed, err := strconv.ParseInt(raw, 10, 64)
			if err != nil {
				return missingRow(res.model, raw)
			}
			err = tx.QueryRow(ctx, "SELECT id FROM "+res.table+" WHERE id=$1 FOR UPDATE", parsed).Scan(&id)
			if errors.Is(err, pgx.ErrNoRows) {
				return missingRow(res.model, raw)
			}
			if err != nil {
				return err
			}
		}
		if res.table == "games" && !create {
			var publish, used bool
			if err := tx.QueryRow(ctx, `SELECT NOT g.is_active,EXISTS(SELECT FROM igsp_sessions x WHERE x.operator=i.operator AND x.game=i.external_id)
 FROM igsp_games i JOIN games g ON g.id=i.game_id WHERE i.game_id=$1`, id).Scan(&publish, &used); err == nil {
				if used && r.Method == "DELETE" {
					return badCommand(409, "This game has Tsada RGS sessions. Pause it in the provider catalog.")
				}
				if enabled, _ := in["is_active"].(bool); publish && enabled {
					return badCommand(409, "Publish this game in the Tsada RGS catalog.")
				}
			} else if !errors.Is(err, pgx.ErrNoRows) {
				return err
			}
		}
		if res.table == "providers" && r.Method == "DELETE" {
			if err := checkLocalProvider(ctx, tx, id); err != nil {
				return err
			}
		}
		switch {
		case r.Method == "DELETE":
			if res.table == "games" {
				if _, err := tx.Exec(ctx, `DELETE FROM images WHERE imageable_type='App\Models\Game' AND imageable_id=$1`, id); err != nil {
					return err
				}
			}
			_, err := tx.Exec(ctx, "DELETE FROM "+res.table+" WHERE id=$1", id)
			return err
		case syncGames:
			ids, err := relationIDs(ctx, tx, "game_ids", in["game_ids"])
			if err != nil {
				return err
			}
			if err = syncLinks(ctx, tx, "game_ids", id, ids); err != nil {
				return err
			}
		case r.PathValue("image") != "":
			image, err := strconv.ParseInt(r.PathValue("image"), 10, 64)
			if err != nil || image < 1 {
				return missingRow("Image", "")
			}
			if err = markPrimary(ctx, tx, id, image); err != nil {
				return err
			}
		default:
			patch, err := res.validate(ctx, tx, id, in)
			if err != nil {
				return err
			}
			id, err = res.save(ctx, tx, id, patch)
			if err != nil {
				return err
			}
			if res.table == "games" {
				if url, exists := patch["image_url"]; exists {
					value, _ := url.(string)
					if err = setImageURL(ctx, tx, id, value); err != nil {
						return err
					}
				}
				for _, key := range []string{"category_ids", "currency_ids"} {
					if ids, ok := patch[key].([]int64); ok {
						if err = syncLinks(ctx, tx, key, id, ids); err != nil {
							return err
						}
					}
				}
			}
		}
		args := []any{id}
		if res.table == "casino_ranks" {
			args = []any{catalogsql.FrontendOrigin(), id}
		}
		rows, err := tx.Query(ctx, res.projection(create, syncGames), args...)
		if err != nil {
			return err
		}
		result, err = pgx.CollectExactlyOneRow(rows, pgx.RowToMap)
		if err == nil && res.table == "providers" {
			s.runtime.ProviderDefaults().Apply(result)
		}
		return err
	})
	var rejection *catalogError
	var pgErr *pgconn.PgError
	switch {
	case errors.As(err, &rejection):
		send(w, rejection.status, rejection.body)
	case errors.As(err, &pgErr) && pgErr.Code == "23505" && strings.Contains(pgErr.ConstraintName, "slug"):
		invalid(w, "slug", "The slug has already been taken.")
	case errors.As(err, &pgErr) && pgErr.Code == "23505" && res.table == "banner_placements":
		invalid(w, "key", "The key has already been taken.")
	case err != nil:
		fail(w, err)
	case r.Method == "DELETE":
		w.WriteHeader(http.StatusNoContent)
	case res.table == "banner_placements":
		if create {
			send(w, 201, fields{"data": result, "message": "Banner placement created."})
		} else {
			send(w, 200, fields{"data": result, "message": "Banner placement updated."})
		}
	case create:
		send(w, 201, fields{"data": result})
	default:
		send(w, 200, fields{"data": result})
	}
}

func (res catalogResource) projection(create, syncGames bool) string {
	switch res.table {
	case "providers":
		return catalogsql.ProviderSelect + " WHERE p.id=$1"
	case "banner_placements":
		return catalogsql.PlacementSelect + " WHERE p.id=$1"
	case "casino_ranks":
		return catalogsql.RankSelect + " WHERE id=$2"
	case "categories":
		projected := catalogsql.CategoryFields
		if syncGames {
			projected += catalogsql.CategoryCount + catalogsql.CategoryGames
		}
		return "SELECT " + projected + " FROM categories c WHERE c.id=$1"
	case "publishers":
		projected := catalogsql.PublisherFields
		if !create {
			projected += catalogsql.PublisherCount
		}
		return "SELECT " + projected + " FROM publishers p WHERE p.id=$1"
	default:
		return catalogsql.AdminGames + " WHERE g.id=$1"
	}
}

func (res catalogResource) save(ctx context.Context, tx pgx.Tx, id int64, patch fields) (int64, error) {
	var keys, params, assign []string
	var args []any
	for _, column := range res.columns {
		value, present := patch[column]
		if !present {
			continue
		}
		args = append(args, value)
		param := "$" + strconv.Itoa(len(args))
		if column == "social_links" || column == "benefits" || column == "config" {
			param += "::json"
		}
		keys = append(keys, column)
		params = append(params, param)
		assign = append(assign, column+"="+param)
	}
	if len(keys) == 0 {
		return id, nil
	}
	var query string
	if id == 0 {
		query = "INSERT INTO " + res.table + "(" + strings.Join(keys, ",") + ",created_at,updated_at) VALUES(" + strings.Join(params, ",") + ",now(),now())"
	} else {
		args = append(args, id)
		query = "UPDATE " + res.table + " SET " + strings.Join(assign, ",") + ",updated_at=now() WHERE id=$" + strconv.Itoa(len(args))
	}
	err := tx.QueryRow(ctx, query+" RETURNING id", args...).Scan(&id)
	return id, err
}
