package commands

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"net/http"
	"net/url"
	"slices"
	"strconv"
	"strings"
	"unicode/utf8"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/catalogsql"
)

var bannerResource = catalogResource{"banners", "Banner", []string{
	"title", "subtitle", "cta_label", "image_url", "mobile_image_url", "link_type", "link_target", "bonus_id",
	"status", "starts_at", "ends_at", "audience", "metadata",
}}

type bannerLink struct {
	kind   string
	target *string
	bonus  *int64
}

func (s apiService) bannerMutation(w http.ResponseWriter, r *http.Request) {
	if _, ok := s.adminActor(w, r); !ok {
		return
	}
	ctx := r.Context()
	raw := r.PathValue("id")
	create := raw == ""
	edit := r.Method == "PUT"
	var in fields
	if create || edit {
		var ok bool
		if in, ok = catalogInput(w, r); !ok {
			return
		}
	}
	response := fields{}
	status := 200
	err := pgx.BeginFunc(ctx, s.main, func(tx pgx.Tx) error {
		var id int64
		var prev bannerLink
		if !create {
			n, err := strconv.ParseInt(raw, 10, 64)
			if err != nil {
				return missingRow("Banner", raw)
			}
			id = n
			err = tx.QueryRow(ctx, `SELECT link_type,link_target,bonus_id FROM banners WHERE id=$1 AND deleted_at IS NULL FOR UPDATE`, id).Scan(&prev.kind, &prev.target, &prev.bonus)
			if errors.Is(err, pgx.ErrNoRows) {
				return missingRow("Banner", raw)
			}
			if err != nil {
				return err
			}
		}
		var patch fields
		switch {
		case r.Method == "DELETE":
			response = fields{"message": "Banner deleted.", "meta": fields{"deleted": true, "banner_id": id}}
			_, err := tx.Exec(ctx, "UPDATE banners SET deleted_at=now(),updated_at=now() WHERE id=$1", id)
			return err
		case create || edit:
			var err error
			patch, err = validateBanner(ctx, tx, in, prev, create)
			if err != nil {
				return err
			}
			response["message"] = "Banner updated."
			if create {
				status = 201
				response["message"] = "Banner created."
			}
		case strings.HasSuffix(r.URL.Path, "/activate"):
			patch = fields{"status": "active"}
			response["message"] = "Banner activated."
		default:
			patch = fields{"status": "inactive"}
			response["message"] = "Banner deactivated."
		}
		// QueryExecModeExec does not discover JSON column types before binding.
		for _, key := range []string{"title", "subtitle", "cta_label", "metadata"} {
			if value := patch[key]; value != nil {
				raw, err := json.Marshal(value)
				if err != nil {
					return err
				}
				patch[key] = string(raw)
			}
		}
		id, err := bannerResource.save(ctx, tx, id, patch)
		if err != nil {
			return err
		}
		q := "SELECT " + catalogsql.BannerFields + " FROM banners b WHERE b.id=$1"
		if edit {
			q = catalogsql.BannerDetail
		}
		rows, err := tx.Query(ctx, q, id)
		if err != nil {
			return err
		}
		response["data"], err = pgx.CollectExactlyOneRow(rows, pgx.RowToMap)
		return err
	})
	var rejection *catalogError
	if errors.As(err, &rejection) {
		send(w, rejection.status, rejection.body)
		return
	}
	if err != nil {
		fail(w, err)
		return
	}
	send(w, status, response)
}

func validateBanner(ctx context.Context, tx pgx.Tx, in fields, link bannerLink, create bool) (fields, error) {
	patch := fields{}
	options := catalogsql.BannerOptions()
	for _, key := range bannerResource.columns {
		value, present := in[key]
		label := strings.ReplaceAll(key, "_", " ")
		bad := func(reason string) error { return validationError(key, "The "+label+" field "+reason+".") }
		if text, ok := value.(string); ok {
			value = strings.TrimSpace(text)
			if value == "" {
				value = nil
			}
		}
		required := key == "title" || key == "image_url" || options[key+"_options"] != nil
		if create && required && value == nil {
			return nil, bad("is required")
		}
		if !present || key == "starts_at" || key == "ends_at" {
			continue
		}
		if value == nil && !required {
			patch[key] = nil
			if key == "link_target" {
				link.target = nil
			}
			if key == "bonus_id" {
				link.bonus = nil
			}
			continue
		}
		switch key {
		case "title", "subtitle", "cta_label", "metadata":
			values, ok := value.(map[string]any)
			list, isList := value.([]any)
			if !ok && !isList {
				return nil, bad("must be an array")
			}
			if key == "metadata" {
				patch[key] = value
				if ok && len(values) == 0 {
					patch[key] = []any{}
				}
				continue
			}
			if key == "title" && len(values)+len(list) == 0 {
				if create {
					return nil, bad("is required")
				}
				return nil, bad("must have at least 1 items")
			}
			if isList {
				values = map[string]any{}
				for i, item := range list {
					values[strconv.Itoa(i)] = item
				}
			}
			localized, err := localizedValues(key, values)
			if err != nil {
				return nil, err
			}
			if len(localized) == 0 {
				patch[key] = []any{}
			} else {
				patch[key] = localized
			}
		case "bonus_id":
			id, err := strconv.ParseInt(fmt.Sprint(value), 10, 64)
			if err != nil {
				return nil, bad("must be an integer")
			}
			err = tx.QueryRow(ctx, "SELECT id FROM bonuses WHERE id=$1 FOR KEY SHARE", id).Scan(&id)
			if errors.Is(err, pgx.ErrNoRows) {
				return nil, validationError(key, "The selected bonus id is invalid.")
			}
			if err != nil {
				return nil, err
			}
			link.bonus = &id
			patch[key] = id
		default:
			text, ok := value.(string)
			if !ok {
				return nil, bad("must be a string")
			}
			if allowed := options[key+"_options"]; allowed != nil {
				if !slices.Contains(allowed, text) {
					return nil, validationError(key, "The selected "+label+" is invalid.")
				}
			} else if utf8.RuneCountInString(text) > 2048 {
				return nil, bad("must not be greater than 2048 characters")
			}
			if key == "link_type" {
				link.kind = text
			}
			if key == "link_target" {
				link.target = &text
			}
			patch[key] = text
		}
	}
	if err := validateSchedule(in, patch); err != nil {
		return nil, err
	}
	if err := link.validate(); err != nil {
		return nil, err
	}
	if link.kind == "none" {
		patch["link_target"] = nil
	}
	if link.kind != "bonus" {
		patch["bonus_id"] = nil
	}
	return patch, nil
}

func localizedValues(key string, values map[string]any) (map[string]string, error) {
	limit := 255
	if key == "subtitle" {
		limit = 500
	}
	localized := map[string]string{}
	for locale, raw := range values {
		field := key + "." + locale
		text, ok := raw.(string)
		text = strings.TrimSpace(text)
		if raw == nil || ok && text == "" {
			if key == "title" {
				return nil, validationError(field, "The "+field+" field is required.")
			}
			continue
		}
		if !ok {
			return nil, validationError(field, "The "+field+" field must be a string.")
		}
		if utf8.RuneCountInString(text) > limit {
			return nil, validationError(field, fmt.Sprintf("The %s field must not be greater than %d characters.", field, limit))
		}
		if _, err := strconv.ParseInt(locale, 10, 64); err == nil {
			continue
		}
		normalized := strings.ToLower(strings.TrimSpace(locale))
		if normalized == "" {
			continue
		}
		if _, duplicate := localized[normalized]; duplicate {
			return nil, validationError(key, "Duplicate locale.")
		}
		localized[normalized] = text
	}
	return localized, nil
}

func (link bannerLink) validate() error {
	if link.kind == "bonus" && link.bonus == nil {
		return validationError("bonus_id", "bonus_id is required when link_type is bonus.")
	}
	if link.kind != "bonus" && link.bonus != nil {
		return validationError("bonus_id", "bonus_id can only be used when link_type is bonus.")
	}
	empty := link.target == nil || strings.TrimSpace(*link.target) == ""
	switch link.kind {
	case "none":
		if !empty {
			return validationError("link_target", "link_target must be empty when link_type is none.")
		}
	case "internal", "game", "category", "external":
		if empty {
			return validationError("link_target", "link_target is required for this link_type.")
		}
		if link.kind == "external" {
			u, err := url.Parse(*link.target)
			if err != nil || u.Hostname() == "" || u.Scheme == "" {
				return validationError("link_target", "External link_target must be a valid URL.")
			}
		}
	}
	return nil
}
