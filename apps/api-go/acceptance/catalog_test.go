package acceptance

import (
	"fmt"
	"net/url"
	"strings"
	"testing"
)

func (s *suite) exec(t *testing.T, query string, args ...any) {
	t.Helper()
	if _, err := s.db.Exec(t.Context(), query, args...); err != nil {
		t.Fatal(err)
	}
}
func (s *suite) publicCatalog(t *testing.T) {
	s.exec(t, `WITH p AS (INSERT INTO publishers(name,slug) VALUES('Synthetic Studio','studio') RETURNING id),
 c AS (INSERT INTO categories(name,slug) VALUES('Synthetic','synthetic') RETURNING id),
 g AS (INSERT INTO games(name,slug,is_active,publisher_id)
 SELECT v.title,v.slug,v.active,p.id FROM p CROSS JOIN (VALUES ('Lucky Seven','seven',true),('Fortune','fortune',true),('Hidden','hidden',false)) AS v(title,slug,active) RETURNING id)
 INSERT INTO category_game SELECT c.id,g.id FROM c CROSS JOIN g`)
	get := func(path string) object { t.Helper(); return s.request(t, "GET", "/api/public/"+path, "", nil, 200) }
	s.exec(t, `INSERT INTO categories(name,slug,gamingdbx_code) VALUES('Draft','draft','draft');
 WITH studio AS (INSERT INTO publishers(name,slug) VALUES('Draft','draft') RETURNING id)
 INSERT INTO gamingdbx_studios(uuid,publisher_id,name,slug,is_publisher_managed,source_payload_hash) SELECT gen_random_uuid(),id,'Draft','draft',true,repeat('0',64) FROM studio`)
	for _, collection := range []string{"categories", "publishers"} {
		if len(get(collection)["data"].([]any)) != 1 {
			t.Fatal("draft collection visible")
		}
		s.request(t, "GET", "/api/public/"+collection+"/draft", "", nil, 404)
	}
	for _, path := range []string{"games", "categories/synthetic/games", "publishers/studio/games"} {
		data := get(path)["data"].([]any)
		if len(data) != 2 {
			t.Fatalf("%s inactive game visible or missing active game", path)
		}
		for _, game := range data {
			if game.(object)["slug"] == "hidden" {
				t.Fatal("hidden game exposed")
			}
		}
		first := get(path + "?per_page=1")
		next := get(path + "?per_page=1&cursor=" + url.QueryEscape(first["meta"].(object)["next_cursor"].(string)))
		back := get(path + "?per_page=1&cursor=" + url.QueryEscape(next["meta"].(object)["prev_cursor"].(string)))
		slug := func(o object) any { return o["data"].([]any)[0].(object)["slug"] }
		if slug(next) == slug(first) || slug(back) != slug(first) {
			t.Fatalf("%s cursor order", path)
		}
	}
	for path, n := range map[string]int{"games?search=ucKy": 1, "games?search=STUD": 2, "games?search=hidden": 0, "games?search=absent": 0} {
		if len(get(path)["data"].([]any)) != n {
			t.Errorf("%s search mismatch", path)
		}
	}
	for _, p := range []string{"games/seven", "publishers/studio", "categories/synthetic"} {
		if get(p)["data"].(object)["slug"] != strings.Split(p, "/")[1] {
			t.Fatal(p)
		}
	}
	s.request(t, "GET", "/api/public/games/hidden", "", nil, 404)
	for _, p := range []string{"games?per_page=0", "games?per_page=101", "games?per_page=1.5", "games?search=" + strings.Repeat("x", 256), "bootstrap?audience=invalid", "banners?placement=home&locale=unrecognized"} {
		s.request(t, "GET", "/api/public/"+p, "", nil, 422)
	}
	s.exec(t, `UPDATE providers SET is_active=true,config='{"google_tag":{"tag_id":"G-TEST123"},"private":"never-return"}' WHERE slug='google-tag'`)
	tag := func(locale string) any {
		d := get("bootstrap?locale=" + locale)["data"].(object)
		if strings.Contains(fmt.Sprint(d), "never-return") {
			t.Fatal("private provider fields exposed")
		}
		return d["tracking"].(object)["google_tag_id"]
	}
	if tag("es") != "G-TEST123" {
		t.Fatal("tracking configuration missing")
	}
	s.exec(t, "UPDATE providers SET is_active=false WHERE slug='google-tag'")
	if tag("es") != "G-TEST123" || tag("fr") != nil {
		t.Fatal("cache scope or inactive provider")
	}
	s.exec(t, "UPDATE languages SET is_enabled=false")
	if len(get("languages")["data"].([]any)) != 0 {
		t.Fatal("disabled languages visible")
	}
}
func (s *suite) playerAccess(t *testing.T) {
	s.exec(t, `INSERT INTO wallets(user_id,currency_id,type) SELECT u.id,c.id,'funds' FROM users u,currencies c WHERE c.is_default AND u.email='player@contract.test' ON CONFLICT DO NOTHING`)
	s.exec(t, "INSERT INTO tags(code,name) VALUES('assignment','Assignment')")
	var player, own, other, tag int64
	if err := s.db.QueryRow(t.Context(), `WITH u AS (INSERT INTO users(email,role) VALUES('other@contract.test','player') RETURNING id),
 w AS (INSERT INTO wallets(user_id,currency_id,type) SELECT u.id,c.id,'funds' FROM u,currencies c WHERE c.is_default RETURNING id)
 SELECT x.user_id,x.id,w.id,t.id FROM wallets x JOIN users p ON p.id=x.user_id CROSS JOIN w CROSS JOIN tags t
 WHERE p.email='player@contract.test' AND x.type='funds' AND t.code='assignment' LIMIT 1`).Scan(&player, &own, &other, &tag); err != nil {
		t.Fatal(err)
	}
	for _, action := range []string{"balance", "statement"} {
		url := func(id int64) string { return fmt.Sprintf("/api/player/wallets/%d/%s", id, action) }
		s.request(t, "GET", url(other), s.player, nil, 404)
		data := s.request(t, "GET", url(own), s.player, nil, 200)
		if action == "balance" && data["data"].(object)["balance_minor"] != float64(0) {
			t.Fatal("new wallet balance")
		}
	}
	opts := fmt.Sprintf("/api/player/wallets/%d/payment-options", own)
	s.request(t, "GET", fmt.Sprintf("/api/player/wallets/%d/payment-options?direction=deposit", other), s.player, nil, 403)
	s.request(t, "GET", opts, s.player, nil, 422)
	s.request(t, "GET", opts+"?direction=unknown", s.player, nil, 422)
	s.exec(t, `UPDATE providers SET is_active=true,config='{"private":"never-return"}' WHERE slug='dummy'`)
	s.exec(t, `UPDATE provider_currency_routes SET is_active=true WHERE provider_id=(SELECT id FROM providers WHERE slug='dummy') AND network_code='INTERNAL'`)
	for _, direction := range []string{"deposit", "withdrawal"} {
		data := s.request(t, "GET", opts+"?direction="+direction, s.player, nil, 200)["data"].(object)
		providers := data["providers"].([]any)
		if len(providers) != 1 {
			t.Fatal("wrong provider count")
		}
		provider := providers[0].(object)
		if provider["flow"] != "test-payment" || provider["name"] != nil || provider["slug"] != nil || provider["config"] != nil {
			t.Fatal("wrong payment provider fields")
		}
	}
	path := fmt.Sprintf("/api/admin/players/%d/tags", player)
	for _, reason := range []string{"assigned", "already_assigned"} {
		d := s.request(t, "POST", path, s.admin, object{"tag_id": tag}, 200)
		if d["meta"].(object)["reason"] != reason {
			t.Fatal("assignment replay")
		}
	}
	s.request(t, "DELETE", fmt.Sprintf("/api/admin/tags/%d", tag), s.admin, nil, 422)
	for _, reason := range []string{"removed", "not_assigned"} {
		d := s.request(t, "DELETE", fmt.Sprintf("%s/%d", path, tag), s.admin, nil, 200)
		if d["meta"].(object)["reason"] != reason {
			t.Fatal("removal replay")
		}
	}
}

func (s *suite) lobbySettings(t *testing.T) {
	const path = "/api/admin/settings/lobby"
	home := func() object {
		t.Helper()
		data := s.request(t, "GET", "/api/public/home", "", nil, 200)["data"].(object)
		return data["settings"].(object)["lobby"].(object)
	}
	defaults := s.request(t, "GET", path, s.admin, nil, 200)["data"].(object)
	if len(defaults) != 3 || defaults["favorites_enabled"] != true || defaults["favorites_order"] != float64(2) || defaults["favorites_games_limit"] != float64(10) {
		t.Fatal("unexpected favorites defaults")
	}
	input := object{"favorites_enabled": false, "favorites_order": 1, "favorites_games_limit": 3, "categories_menu_order": 42}
	s.request(t, "PUT", path, s.admin, input, 200)
	settings := home()
	if len(settings) != 9 || settings["favorites_enabled"] != false || settings["favorites_games_limit"] != float64(3) ||
		settings["favorites_order"] != float64(1) || settings["categories_menu_order"] != float64(1) {
		t.Fatal("wrong public settings")
	}
	for key, value := range (object{"favorites_enabled": "false", "favorites_order": 0, "favorites_games_limit": 21}) {
		previous := input[key]
		input[key] = value
		s.request(t, "PUT", path, s.admin, input, 422)
		input[key] = previous
	}
	s.exec(t, `UPDATE settings SET locked=true WHERE "group"='lobby' AND name='favorites_order'`)
	s.request(t, "PUT", path, s.admin, defaults, 409)
	if home()["favorites_enabled"] != false {
		t.Fatal("partial settings update")
	}
	s.exec(t, `UPDATE settings SET locked=false WHERE "group"='lobby' AND name='favorites_order'`)
	s.request(t, "PUT", path, s.admin, defaults, 200)
}
