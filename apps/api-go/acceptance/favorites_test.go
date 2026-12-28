package acceptance

import (
	"fmt"
	"net/http/httptest"
	"strings"
	"testing"
)

func (s *suite) favorites(t *testing.T) {
	const path = "/api/player/favorites"
	id := func(query string) int64 {
		t.Helper()
		var n int64
		if err := s.db.QueryRow(t.Context(), query).Scan(&n); err != nil {
			t.Fatal(err)
		}
		return n
	}
	a := id("SELECT id FROM games WHERE slug='seven'")
	b := id("SELECT id FROM games WHERE slug='fortune'")
	other := s.extraSession(t, id("SELECT id FROM users WHERE email='other@contract.test'"))
	second := s.extraSession(t, id("SELECT id FROM users WHERE email='player@contract.test'"))
	t.Cleanup(func() {
		s.request(t, "POST", "/api/player/logout", second, nil, 204)
		s.request(t, "POST", "/api/player/logout", other, nil, 204)
	})
	item := func(n int64) string { return fmt.Sprintf("%s/%d", path, n) }
	get := func(suffix string) object { return s.request(t, "GET", path+suffix, second, nil, 200) }
	status := fmt.Sprintf("/status?game_ids=%d,%d", a, b)
	for _, method := range []string{"PUT", "DELETE"} {
		s.request(t, method, item(a), s.admin, nil, 403)
	}
	s.request(t, "GET", path, s.admin, nil, 403)
	s.request(t, "GET", path+status, s.admin, nil, 403)
	s.request(t, "GET", path+"/status?game_ids="+strings.Repeat("1,", 50)+"2", s.player, nil, 422)
	s.request(t, "GET", path+"/status?game_ids=0", s.player, nil, 422)
	s.request(t, "PUT", item(id("SELECT id FROM games WHERE slug='hidden'")), s.player, nil, 404)
	s.request(t, "PUT", item(99999999), s.player, nil, 404)
	s.exec(t, "UPDATE countries SET is_restricted=true WHERE code='DE'")
	s.request(t, "GET", path, s.player, nil, 451)
	s.request(t, "PUT", item(a), s.player, nil, 451)
	s.exec(t, "UPDATE countries SET is_restricted=false WHERE code='DE'")
	codes := make(chan int, 6)
	for range cap(codes) {
		go func() {
			r := httptest.NewRequest("PUT", item(a)+"?surface=game_details", nil)
			r.Header.Set("Authorization", "Bearer "+s.player)
			r.Header.Set("CF-IPCountry", "DE")
			w := httptest.NewRecorder()
			s.m.ServeHTTP(w, r)
			codes <- w.Code
		}()
	}
	for range cap(codes) {
		if <-codes != 200 {
			t.Fatal("concurrent save failed")
		}
	}
	if len(s.request(t, "GET", path+status, other, nil, 200)["data"].([]any)) != 0 {
		t.Fatal("another player's saved IDs leaked")
	}
	s.request(t, "DELETE", item(a), other, nil, 200)
	if ids := get(status)["data"].([]any); len(ids) != 1 || ids[0] != float64(a) {
		t.Fatal("cross-account removal or missing cross-device save")
	}
	signal := object{"event_type": "favorites.viewed", "request_id": "e21dfc08-ab9a-458b-a155-98f0bdc77cd0"}
	s.request(t, "POST", path+"/events", s.admin, signal, 403)
	for range 2 {
		s.request(t, "POST", path+"/events", s.player, signal, 204)
	}
	signal = object{"event_type": "favorites.game.opened", "game_id": a, "request_id": "b44cbe2f-d394-47c2-8c6e-17a7e90fb4d3"}
	s.request(t, "POST", path+"/events", other, signal, 204)
	s.request(t, "POST", path+"/events", s.player, signal, 204)
	signal["event_type"] = "game.favorite.added"
	s.request(t, "POST", path+"/events", s.player, signal, 422)
	if id("SELECT count(*) FROM events WHERE source='favorites_ui'") != 2 {
		t.Fatal("duplicate or unauthorized favorites signal")
	}
	signal = object{"event_type": "favorites.viewed", "surface": "lobby", "visible_games_count": 2, "request_id": "cc7a98c7-7716-489a-a2eb-2d1091999900"}
	s.request(t, "POST", path+"/events", s.player, signal, 204)
	signal["event_type"] = "favorites.see_all.clicked"
	signal["request_id"] = "97749f4d-03ea-4093-8042-e82f7739d111"
	s.request(t, "POST", path+"/events", s.player, signal, 204)
	signal["game_id"] = a
	signal["position"] = 3
	signal["request_id"] = "66cd644b-f6ea-48c1-93d6-0cad0dd6b012"
	signal["event_type"] = "favorites.game.opened"
	s.request(t, "POST", path+"/events", s.player, signal, 422)
	signal["position"] = 1
	s.request(t, "POST", path+"/events", s.player, signal, 204)
	if id("SELECT count(*) FROM events WHERE source='favorites_ui' AND event_details->>'surface'='lobby' AND event_details->>'visible_games_count'='2'") != 3 ||
		id("SELECT count(*) FROM events WHERE event_type='favorites.game.opened' AND event_details->>'position'='1'") != 1 {
		t.Fatal("incorrect lobby attribution")
	}
	s.request(t, "PUT", item(b)+"?surface=invalid", second, nil, 200)
	s.request(t, "PUT", item(a), s.player, nil, 200)
	first := get("?per_page=1")
	next := get("?per_page=1&cursor=" + first["meta"].(object)["next_cursor"].(string))
	back := get("?per_page=1&cursor=" + next["meta"].(object)["prev_cursor"].(string))
	game := func(page object) any { return page["data"].([]any)[0].(object)["id"] }
	if game(first) != float64(b) || game(next) != float64(a) || game(back) != float64(b) {
		t.Fatal("wrong save order")
	}
	s.exec(t, "UPDATE games SET is_active=false WHERE id=$1", b)
	if game(get("?per_page=1")) != float64(a) || len(get(status)["data"].([]any)) != 1 {
		t.Fatal("hidden game in list or membership")
	}
	s.exec(t, "UPDATE games SET is_active=true WHERE id=$1", b)
	if len(get(status)["data"].([]any)) != 2 {
		t.Fatal("bookmark lost on pause")
	}
	s.exec(t, "UPDATE games SET is_active=false WHERE id=$1", b)
	for range 2 {
		s.request(t, "DELETE", item(b)+"?surface=favorites", s.player, nil, 200)
	}
	s.exec(t, "UPDATE games SET is_active=true WHERE id=$1", b)
	if id("SELECT count(*) FROM events WHERE event_type='game.favorite.added'") != 2 ||
		id("SELECT count(*) FROM events WHERE event_type='game.favorite.removed' AND event_details->>'surface'='favorites'") != 1 ||
		id("SELECT count(*) FROM events WHERE source='player_favorites' AND event_details->>'surface'='unknown'") != 1 ||
		id("SELECT count(*) FROM events e JOIN event_deliveries d ON d.event_id=e.id WHERE e.source IN ('player_favorites','favorites_ui')") != 0 {
		t.Fatal("unexpected favorite events or side effects")
	}
	temp := id("INSERT INTO games(name,slug,publisher_id) SELECT 'Temporary','temporary',id FROM publishers WHERE slug='studio' RETURNING id")
	s.request(t, "PUT", item(temp), s.player, nil, 200)
	s.exec(t, "DELETE FROM games WHERE id=$1", temp)
	if id("SELECT count(*) FROM player_game_favorites") != 1 {
		t.Fatal("catalog deletion left a stale favorite")
	}
	s.request(t, "DELETE", item(a), second, nil, 200)
	s.exec(t, "UPDATE api_rate_limits SET hits=60, expires=now()+interval '1 minute' WHERE bucket='favorites'")
	s.request(t, "PUT", item(a), s.player, nil, 429)
}
