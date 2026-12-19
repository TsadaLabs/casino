package commands

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"net/http"
	"net/mail"
	"net/url"
	"strconv"
	"strings"
	"unicode/utf8"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/catalogsql"
)

var footerSection = catalogResource{"footer_sections", "FooterSection", []string{"title", "sort_order", "is_active"}}
var footerLink = catalogResource{"footer_links", "FooterLink", []string{"footer_section_id", "label", "target", "link_type", "sort_order", "is_active"}}

func footerTranslations(key, kind string, input any) (string, error) {
	values, ok := input.(map[string]any)
	if !ok || len(values) == 0 {
		if input == nil || ok {
			return "", validationError(key, "The "+key+" field is required.")
		}
		if list, isList := input.([]any); isList {
			if len(list) == 0 {
				return "", validationError(key, "The "+key+" field is required.")
			}
			return "", validationError("title", "At least one localized value is required.")
		}
		return "", validationError(key, "The "+key+" field must be an array.")
	}
	max := 255
	if key == "target" {
		max = 2048
	}
	out := map[string]string{}
	for lang, value := range values {
		field := key + "." + lang
		text, ok := value.(string)
		text = strings.TrimSpace(text)
		if value == nil || ok && text == "" {
			return "", validationError(field, "The "+field+" field is required.")
		}
		if !ok {
			return "", validationError(field, "The "+field+" field must be a string.")
		}
		if utf8.RuneCountInString(text) > max {
			return "", validationError(field, fmt.Sprintf("The %s field must not be greater than %d characters.", field, max))
		}
		locale := strings.TrimSpace(lang)
		if _, err := strconv.ParseInt(lang, 10, 64); err == nil || locale == "" {
			continue
		}
		if _, exists := out[locale]; exists {
			return "", validationError(key, "Duplicate locale.")
		}
		if key == "target" {
			switch kind {
			case "internal":
				if !strings.HasPrefix(text, "/") {
					text = "/" + text
				}
			case "external":
				u, err := url.Parse(text)
				if err != nil || u.Hostname() == "" || u.Scheme == "" {
					return "", validationError(field, "External links must be valid absolute URLs.")
				}
			case "email":
				text = strings.TrimPrefix(text, "mailto:")
				address, err := mail.ParseAddress(text)
				if err != nil || address.Address != text {
					return "", validationError(field, "Email links must contain a valid email address.")
				}
			}
		}
		out[locale] = text
	}
	if len(out) == 0 {
		return "", validationError("title", "At least one localized value is required.")
	}
	raw, err := json.Marshal(out)
	return string(raw), err
}

func footerInput(in fields, link, create bool) (fields, error) {
	patch := fields{}
	keys := []string{"title"}
	kind := ""
	if link {
		keys = []string{"label", "target"}
		kind, _ = in["link_type"].(string)
		kind = strings.TrimSpace(kind)
		if kind == "" {
			return nil, validationError("link_type", "The link type field is required.")
		}
		if kind != "internal" && kind != "external" && kind != "email" {
			return nil, validationError("link_type", "The selected link type is invalid.")
		}
		patch["link_type"] = kind
	}
	for _, key := range keys {
		value, err := footerTranslations(key, kind, in[key])
		if err != nil {
			return nil, err
		}
		patch[key] = value
	}
	if v, present := in["is_active"]; present {
		switch v {
		case true, "1", json.Number("1"):
			patch["is_active"] = true
		case false, "0", json.Number("0"):
			patch["is_active"] = false
		case nil, "":
			patch["is_active"] = create
		default:
			return nil, validationError("is_active", "The is active field must be true or false.")
		}
	}
	return patch, nil
}

func (s apiService) registerFooter(mux *routeMux) {
	const base = "/api/admin/settings/footer/"
	for _, endpoint := range []struct{ method, path string }{
		{"POST", "sections"}, {"PUT", "sections/{section}"}, {"DELETE", "sections/{section}"}, {"POST", "sections/reorder"},
		{"POST", "sections/{section}/links"}, {"PUT", "links/{link}"}, {"DELETE", "links/{link}"}, {"POST", "sections/{section}/links/reorder"},
	} {
		mux.HandleFunc(endpoint.method+" "+base+endpoint.path, s.editFooter)
	}
}

func (s apiService) editFooter(w http.ResponseWriter, r *http.Request) {
	if _, ok := s.adminActor(w, r); !ok {
		return
	}
	ctx := r.Context()
	var in fields
	if r.Method != "DELETE" {
		var ok bool
		if in, ok = catalogInput(w, r); !ok {
			return
		}
	}
	link := strings.Contains(r.URL.Path, "/links")
	resource, label, query := footerSection, "section", catalogsql.FooterSections+" WHERE s.id=$1"
	if link {
		resource, label, query = footerLink, "link", catalogsql.FooterLinks+" WHERE l.id=$1"
	}
	response := fields{}
	status := 200
	err := pgx.BeginFunc(ctx, s.main, func(tx pgx.Tx) error {
		// One lock order for appending, reordering and cascading section deletes.
		if _, err := tx.Exec(ctx, "LOCK TABLE footer_sections, footer_links IN SHARE ROW EXCLUSIVE MODE"); err != nil {
			return err
		}
		section, err := footerID(ctx, tx, footerSection, r.PathValue("section"))
		if err != nil {
			return err
		}
		id := section
		if link {
			id, err = footerID(ctx, tx, footerLink, r.PathValue("link"))
			if err != nil {
				return err
			}
		}
		if strings.HasSuffix(r.URL.Path, "/reorder") {
			response["message"] = "Footer " + label + "s reordered."
			return reorderFooter(ctx, tx, resource, section, label+"_ids", in[label+"_ids"])
		}
		if r.Method == "DELETE" {
			response["message"] = "Footer " + label + " deleted."
			_, err = tx.Exec(ctx, "DELETE FROM "+resource.table+" WHERE id=$1", id)
			return err
		}
		patch, err := footerInput(in, link, id == 0)
		if err != nil {
			return err
		}
		response["message"] = "Footer " + label + " updated."
		if id == 0 {
			var next int64
			if link {
				patch["footer_section_id"] = section
				err = tx.QueryRow(ctx, "SELECT coalesce(max(sort_order),0)::bigint+1 FROM footer_links WHERE footer_section_id=$1", section).Scan(&next)
			} else {
				err = tx.QueryRow(ctx, "SELECT coalesce(max(sort_order),0)::bigint+1 FROM footer_sections").Scan(&next)
			}
			if err != nil {
				return err
			}
			patch["sort_order"] = next
			response["message"] = "Footer " + label + " created."
			status = 201
		}
		id, err = resource.save(ctx, tx, id, patch)
		if err != nil {
			return err
		}
		rows, err := tx.Query(ctx, query, id)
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

func footerID(ctx context.Context, tx pgx.Tx, res catalogResource, raw string) (int64, error) {
	if raw == "" {
		return 0, nil
	}
	id, err := strconv.ParseInt(raw, 10, 64)
	if err != nil {
		return 0, missingRow(res.model, raw)
	}
	err = tx.QueryRow(ctx, "SELECT id FROM "+res.table+" WHERE id=$1", id).Scan(&id)
	if errors.Is(err, pgx.ErrNoRows) {
		return 0, missingRow(res.model, raw)
	}
	return id, err
}

func reorderFooter(ctx context.Context, tx pgx.Tx, res catalogResource, section int64, key string, value any) error {
	ids, err := relationIDs(ctx, tx, key, value)
	if err != nil {
		return err
	}
	// Only link reorders require the complete membership of the parent.
	if key == "link_ids" {
		var matches bool
		err = tx.QueryRow(ctx, `SELECT count(*)=cardinality($2::bigint[]) AND count(*) FILTER(WHERE id=ANY($2))=count(*)
        FROM footer_links WHERE footer_section_id=$1`, section, ids).Scan(&matches)
		if err != nil {
			return err
		}
		if !matches {
			return validationError(key, "link_ids must contain all links of the selected section exactly once.")
		}
	}
	_, err = tx.Exec(ctx, "UPDATE "+res.table+` f SET sort_order=ordered.pos,updated_at=now()
    FROM unnest($1::bigint[]) WITH ORDINALITY AS ordered(id,pos) WHERE f.id=ordered.id`, ids)
	return err
}
