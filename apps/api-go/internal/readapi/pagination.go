package readapi

import (
	"encoding/base64"
	"encoding/json"
	"fmt"
	"net/http"
	"slices"
	"strconv"
	"strings"
	"time"
	"unicode/utf8"
)

type page struct {
	size                   int
	key                    string
	id                     *int64
	backwards              bool
	created                *time.Time
	duplicateNext          bool
	duplicatePrev          bool
	providerSync           bool
	latestRun              map[string]any
	sortOrder              int64
	isDefault              bool
	placementKey           string
	code                   string
	providerID, currencyID int64
	network                string
	filters                map[string][]string
}

func parsePage(w http.ResponseWriter, r *http.Request, size int, key string) (page, bool) {
	return parseNamedPage(w, r, size, key, "", 100)
}

func parseNamedPage(w http.ResponseWriter, r *http.Request, size int, key, prefix string, maximum int) (page, bool) {
	field := prefix + "per_page"
	label := "The " + strings.ReplaceAll(field, "_", " ") + " field "
	p := page{size: size, key: key}
	query := r.URL.Query()
	errors := map[string][]string{}
	if raw := strings.TrimSpace(query.Get(field)); raw != "" {
		n, err := strconv.Atoi(raw)
		switch {
		case err != nil || (len(raw) > 1 && raw[0] == '0'):
			errors[field] = []string{label + "must be an integer."}
		case n < 1:
			errors[field] = []string{label + "must be at least 1."}
		case n > maximum:
			errors[field] = []string{fmt.Sprintf("%smust not be greater than %d.", label, maximum)}
		default:
			p.size = n
		}
	}
	if r.URL.Path == "/api/public/games" && utf8.RuneCountInString(strings.TrimSpace(query.Get("search"))) > 255 {
		errors["search"] = []string{"The search field must not be greater than 255 characters."}
	}
	if len(errors) > 0 {
		message := errors[field]
		if len(message) == 0 {
			message = errors["search"]
		}
		summary := message[0]
		if len(errors) > 1 {
			summary += " (and 1 more error)"
		}
		respond(w, 422, map[string]any{"message": summary, "errors": errors})
		return p, false
	}
	// Laravel uses unpadded base64url JSON. Category relations qualify the key.
	data, err := base64.RawURLEncoding.DecodeString(query.Get(prefix + "cursor"))
	var cursor map[string]json.RawMessage
	if err == nil && json.Unmarshal(data, &cursor) == nil {
		idKey := key
		switch key {
		case "key":
			var next bool
			var value string
			if json.Unmarshal(cursor["key"], &value) == nil && value != "" && json.Unmarshal(cursor["_pointsToNextItems"], &next) == nil {
				p.placementKey = value
				p.backwards = !next
			}
			return p, true
		case "network_code":
			if json.Unmarshal(cursor["provider_id"], &p.providerID) != nil || json.Unmarshal(cursor["currency_id"], &p.currencyID) != nil || json.Unmarshal(cursor[key], &p.network) != nil {
				return p, true
			}
			idKey = "id"
		case "code":
			if json.Unmarshal(cursor[key], &p.code) != nil {
				return p, true
			}
			idKey = "id"
		case "sort_order", "is_default", "threshold_xp", "priority", "rule_id":
			field := "sort_order"
			if key == "threshold_xp" || key == "priority" || key == "rule_id" {
				field = key
			}
			if json.Unmarshal(cursor[field], &p.sortOrder) != nil {
				return p, true
			}
			if key == "is_default" && json.Unmarshal(cursor["is_default"], &p.isDefault) != nil {
				return p, true
			}
			idKey = "id"
		case "saved_at":
			var saved time.Time
			if json.Unmarshal(cursor[key], &saved) != nil || saved.IsZero() {
				return p, true
			}
			p.created = &saved
			idKey = "id"
		case "created_at", "last_transaction_at", "assigned_at", "timestamp":
			if string(cursor[key]) != "null" {
				var stamp string
				if json.Unmarshal(cursor[key], &stamp) != nil {
					return p, true
				}
				created, err := time.Parse(time.DateTime, stamp)
				if err != nil {
					return p, true
				}
				p.created = &created
			}
			idKey = "id"
		}
		var id int64
		var next bool
		if json.Unmarshal(cursor[idKey], &id) == nil && id > 0 && json.Unmarshal(cursor["_pointsToNextItems"], &next) == nil {
			p.id = &id
			p.backwards = !next
		}
	}
	return p, true
}

func (p page) encode(row map[string]any, next bool) string {
	body := fmt.Sprintf(`{"%s":%d,"_pointsToNextItems":%t}`, p.key, row["id"], next)
	switch p.key {
	case "key":
		body = fmt.Sprintf(`{"key":%q,"_pointsToNextItems":%t}`, row["key"], next)
	case "network_code":
		body = fmt.Sprintf(`{"provider_id":%d,"currency_id":%d,"network_code":%q,"id":%d,"_pointsToNextItems":%t}`, row["provider_id"], row["currency_id"], row["network_code"], row["id"], next)
	case "code":
		body = fmt.Sprintf(`{"code":%q,"id":%d,"_pointsToNextItems":%t}`, row["code"], row["id"], next)
	case "sort_order", "threshold_xp", "priority", "rule_id":
		body = fmt.Sprintf(`{"%s":%d,"id":%d,"_pointsToNextItems":%t}`, p.key, row[p.key], row["id"], next)
	case "is_default":
		body = fmt.Sprintf(`{"is_default":%t,"sort_order":%d,"id":%d,"_pointsToNextItems":%t}`, row["is_default"], row["sort_order"], row["id"], next)
	case "saved_at":
		body = fmt.Sprintf(`{"saved_at":%q,"id":%d,"_pointsToNextItems":%t}`, row[p.key].(time.Time).UTC().Format(time.RFC3339Nano), row["id"], next)
	case "created_at", "last_transaction_at", "assigned_at", "timestamp":
		stamp := "null"
		if iso, ok := row[p.key].(string); ok && len(iso) >= 19 {
			stamp = strconv.Quote(strings.Replace(iso[:19], "T", " ", 1))
		}
		body = fmt.Sprintf(`{"%s":%s,"id":%d,"_pointsToNextItems":%t}`, p.key, stamp, row["id"], next)
	}
	return base64.RawURLEncoding.EncodeToString([]byte(body))
}

func (p page) send(w http.ResponseWriter, r *http.Request, rows []map[string]any) {
	more := len(rows) > p.size
	if more {
		rows = rows[:p.size]
	}
	if p.backwards {
		slices.Reverse(rows)
	}

	path := "http://" + r.Host + r.URL.EscapedPath()
	links := map[string]any{"first": nil, "last": nil, "prev": nil, "next": nil}
	meta := map[string]any{"path": path, "per_page": p.size, "next_cursor": nil, "prev_cursor": nil}
	if len(rows) > 0 {
		if p.backwards || more {
			cursor := p.encode(rows[len(rows)-1], true)
			links["next"] = path + "?cursor=" + cursor
			meta["next_cursor"] = cursor
		}
		if (p.id != nil || p.placementKey != "") && (!p.backwards || more) {
			cursor := p.encode(rows[0], false)
			links["prev"] = path + "?cursor=" + cursor
			meta["prev_cursor"] = cursor
		}
	}
	if p.providerSync {
		meta["sync"] = p.latestRun
		meta["per_page"] = []int{p.size, p.size}
	}
	if p.filters != nil {
		meta["filters"] = p.filters
	}
	if p.duplicatePrev {
		meta["prev_cursor"] = []any{meta["prev_cursor"], meta["prev_cursor"]}
	}
	if p.duplicateNext {
		// PlayerPaymentController adds next_cursor again. Laravel merges
		// both values recursively, including the final pair of nulls.
		meta["next_cursor"] = []any{meta["next_cursor"], meta["next_cursor"]}
	}
	respond(w, 200, map[string]any{"data": rows, "meta": meta, "links": links})
}
