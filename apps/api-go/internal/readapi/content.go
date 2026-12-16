package readapi

import (
	"encoding/json"
	"fmt"
	"net/http"
	"strings"
	"unicode/utf8"
)

type contentParams struct{ locale, audience, placement string }

func contentRequest(w http.ResponseWriter, r *http.Request) (contentParams, bool) {
	q := r.URL.Query()
	params := contentParams{strings.ToLower(strings.TrimSpace(q.Get("locale"))), strings.TrimSpace(q.Get("audience")), strings.TrimSpace(q.Get("placement"))}
	if params.locale == "" {
		params.locale = "en"
	}
	if params.audience == "" {
		params.audience = "guests"
	}
	problems := map[string][]string{}
	var messages []string
	add := func(key, reason string) { problems[key] = []string{reason}; messages = append(messages, reason) }
	locale := func() {
		if utf8.RuneCountInString(params.locale) > 10 {
			add("locale", "The locale field must not be greater than 10 characters.")
		}
	}
	audience := func() {
		switch params.audience {
		case "guests", "authenticated", "all":
		default:
			add("audience", "The selected audience is invalid.")
		}
	}
	switch r.URL.Path {
	case "/api/public/banners":
		if params.placement == "" {
			add("placement", "The placement field is required.")
		} else if utf8.RuneCountInString(params.placement) > 191 {
			add("placement", "The placement field must not be greater than 191 characters.")
		}
		audience()
		locale()
	case "/api/public/bootstrap":
		locale()
		audience()
	default:
		locale()
	}
	if len(messages) > 0 {
		summary := messages[0]
		if len(messages) == 2 {
			summary += " (and 1 more error)"
		} else if len(messages) > 2 {
			summary += fmt.Sprintf(" (and %d more errors)", len(messages)-1)
		}
		respond(w, 422, map[string]any{"message": summary, "errors": problems})
		return params, false
	}
	return params, true
}

// The fallback is the first nonblank string in stored order, so preserve the
// database's JSON key order instead of ranging over a Go map.
func localized(raw any, locale string) *string {
	text, ok := raw.(string)
	if !ok {
		return nil
	}
	decoder := json.NewDecoder(strings.NewReader(text))
	delim, err := decoder.Token()
	if err != nil || delim != json.Delim('{') {
		return nil
	}
	var first, english *string
	for decoder.More() {
		key, err := decoder.Token()
		if err != nil {
			return nil
		}
		var rawValue json.RawMessage
		if decoder.Decode(&rawValue) != nil {
			return nil
		}
		var value string
		if json.Unmarshal(rawValue, &value) != nil {
			continue
		}
		value = strings.TrimSpace(value)
		if value == "" {
			continue
		}
		if key == locale {
			return &value
		}
		if key == "en" {
			english = &value
		}
		if first == nil {
			first = &value
		}
	}
	if english != nil {
		return english
	}
	return first
}

func label(raw any, locale string) string {
	if value := localized(raw, locale); value != nil {
		return *value
	}
	return ""
}

func (api catalog) footer(w http.ResponseWriter, r *http.Request) {
	params, ok := contentRequest(w, r)
	if !ok {
		return
	}
	sections, err := api.query(r.Context(), `SELECT id,title::text,sort_order FROM footer_sections WHERE is_active ORDER BY sort_order,id`)
	if err != nil {
		failure(w, err)
		return
	}
	links, err := api.query(r.Context(), `SELECT id,footer_section_id,label::text,link_type,target::text,sort_order
        FROM footer_links WHERE is_active ORDER BY sort_order,id`)
	if err != nil {
		failure(w, err)
		return
	}
	grouped := map[int64][]map[string]any{}
	for _, link := range links {
		id := link["footer_section_id"].(int64)
		delete(link, "footer_section_id")
		link["label"] = label(link["label"], params.locale)
		target := label(link["target"], params.locale)
		link["target"] = target
		if link["link_type"] == "email" {
			target = "mailto:" + target
		}
		link["href"] = target
		grouped[id] = append(grouped[id], link)
	}
	for _, section := range sections {
		section["title"] = label(section["title"], params.locale)
		items := grouped[section["id"].(int64)]
		if items == nil {
			items = []map[string]any{}
		}
		section["links"] = items
	}
	respond(w, 200, map[string]any{"data": sections})
}

const bannerSQL = `SELECT b.id,b.title::text,b.subtitle::text,b.cta_label::text,b.image_url,b.mobile_image_url,b.link_type,b.link_target,
    (SELECT row_to_json(bonus) FROM (SELECT id,code,name FROM bonuses WHERE id=b.bonus_id AND deleted_at IS NULL) bonus) AS bonus
    FROM banner_placement_items i JOIN banners b ON b.id=i.banner_id
    WHERE i.placement_id=$1 AND i.is_active AND b.status='active' AND b.deleted_at IS NULL
      AND (i.starts_at IS NULL OR i.starts_at<=CURRENT_TIMESTAMP)
      AND (i.ends_at IS NULL OR i.ends_at>=CURRENT_TIMESTAMP)
      AND (b.starts_at IS NULL OR b.starts_at<=CURRENT_TIMESTAMP)
      AND (b.ends_at IS NULL OR b.ends_at>=CURRENT_TIMESTAMP)
      AND b.audience IN ('all',$2)
    ORDER BY i.sort_order,i.id LIMIT $3`

func (api catalog) placementBanners(r *http.Request, params contentParams, placement map[string]any) ([]map[string]any, error) {
	if placement["is_active"] != true {
		return []map[string]any{}, nil
	}
	audience := "guests"
	if params.audience == "authenticated" {
		audience = params.audience
	}
	items, err := api.query(r.Context(), bannerSQL, placement["id"], audience, placement["item_limit"])
	if err != nil {
		return nil, err
	}
	for _, item := range items {
		item["title"] = label(item["title"], params.locale)
		item["subtitle"] = localized(item["subtitle"], params.locale)
		item["cta_label"] = localized(item["cta_label"], params.locale)
	}
	return items, nil
}

const placementSQL = `SELECT id,key,is_active,CASE WHEN max_items>0 THEN max_items END AS item_limit FROM banner_placements`

func (api catalog) banners(w http.ResponseWriter, r *http.Request) {
	params, ok := contentRequest(w, r)
	if !ok {
		return
	}
	rows, err := api.query(r.Context(), placementSQL+" WHERE key=$1", params.placement)
	if err != nil {
		failure(w, err)
		return
	}
	if len(rows) == 0 {
		notFound(w, "BannerPlacement")
		return
	}
	items, err := api.placementBanners(r, params, rows[0])
	if err != nil {
		failure(w, err)
		return
	}
	respond(w, 200, map[string]any{"data": items})
}
