package acceptance

import "testing"

func (s *suite) sessionManagement(t *testing.T) {
	// All requests operate on a dedicated contract database.
	for _, role := range []string{"player", "admin"} {
		t.Run(role, func(t *testing.T) {
			var user int64
			if err := s.db.QueryRow(t.Context(), "SELECT id FROM users WHERE email=$1", role+"@contract.test").Scan(&user); err != nil {
				t.Fatal(err)
			}
			token, foreign := s.player, s.admin
			if role == "admin" {
				token, foreign = s.admin, s.player
			}
			path := "/api/" + role + "/auth/sessions"
			logout := "/api/" + role + "/logout"
			s.request(t, "GET", path, foreign, nil, 403)
			s.request(t, "POST", logout, foreign, nil, 403)
			s.request(t, "GET", path, "1|"+token, nil, 401)
			list := func(auth string) []any {
				t.Helper()
				return s.request(t, "GET", path, auth, nil, 200)["data"].([]any)
			}
			second := s.extraSession(t, user)
			rows := list(token)
			if len(rows) != 2 || rows[0].(object)["current"] != true || rows[1].(object)["current"] != false {
				t.Fatal("wrong session list")
			}
			for _, row := range rows {
				entry := row.(object)
				if len(entry) != 6 || entry["token_hash"] != nil || entry["token"] != nil || entry["device_name"] != "test" || entry["expires_at"] == nil || entry["created_at"] == nil {
					t.Fatal("unexpected session metadata")
				}
			}
			current := rows[0].(object)["id"].(string)
			other := rows[1].(object)["id"].(string)
			var unrelated string
			if err := s.db.QueryRow(t.Context(), "SELECT id::text FROM access_tokens WHERE user_id<>$1 LIMIT 1", user).Scan(&unrelated); err != nil {
				t.Fatal(err)
			}
			s.request(t, "DELETE", path+"/"+unrelated, token, nil, 404)
			s.request(t, "DELETE", path+"/"+current, token, nil, 422)
			s.request(t, "DELETE", path+"/"+other, token, nil, 204)
			s.request(t, "GET", path, second, nil, 401)
			s.request(t, "DELETE", path+"/"+other, token, nil, 404)
			third := s.extraSession(t, user)
			fourth := s.extraSession(t, user)
			s.request(t, "DELETE", path+"/others", token, nil, 204)
			for _, revoked := range []string{third, fourth} {
				s.request(t, "GET", path, revoked, nil, 401)
			}
			if len(list(token)) != 1 {
				t.Fatal("lost current session")
			}
			fifth := s.extraSession(t, user)
			s.request(t, "POST", logout, fifth, nil, 204)
			s.request(t, "GET", path, fifth, nil, 401)
			sixth := s.extraSession(t, user)
			s.exec(t, "UPDATE users SET password=password WHERE id=$1", user)
			if len(list(token)) != 2 {
				t.Fatal("unchanged password revoked sessions")
			}
			s.exec(t, "UPDATE users SET password='changed-test-marker' WHERE id=$1", user)
			for _, revoked := range []string{token, sixth} {
				s.request(t, "GET", path, revoked, nil, 401)
			}
			// Keep a valid foreign session for the next role.
			if role == "player" {
				s.player = s.extraSession(t, user)
			}
		})
	}
	s.request(t, "GET", "/api/admin/me", s.admin, nil, 401)
	s.request(t, "GET", "/api/player/me", s.player, nil, 200)
}
