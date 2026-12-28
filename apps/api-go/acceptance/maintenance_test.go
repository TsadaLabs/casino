package acceptance

import (
	"strings"
	"testing"
)

func (s *suite) maintenance(t *testing.T) {
	const path = "/api/admin/settings/maintenance"
	entry := func() object {
		return s.request(t, "GET", "/api/public/country-access", "", nil, 200)["data"].(object)
	}
	open := s.request(t, "GET", path, s.admin, nil, 200)["data"].(object)
	if open["mode"] != "open" || entry()["maintenance"] != nil {
		t.Fatal("notice should be off by default")
	}
	for _, body := range []object{{}, {"mode": "closed"}, {"mode": "maintenance", "headline": 123}, {"mode": "open", "message": strings.Repeat("a", 321)}} {
		s.request(t, "PUT", path, s.admin, body, 422)
	}
	for _, mode := range []string{"coming_soon", "maintenance"} {
		input := object{"mode": mode, "headline": "  A short break  ", "internal": "private"}
		s.request(t, "PUT", path, s.admin, input, 200)
		page := entry()["maintenance"].(object)
		if page["mode"] != mode || page["headline"] != "A short break" || page["internal"] != nil || page["branding"].(object)["name"] == nil {
			t.Fatal("invalid public page")
		}
	}
	s.exec(t, `UPDATE settings SET locked=true WHERE "group"='site' AND name='maintenance'`)
	s.request(t, "PUT", path, s.admin, open, 409)
	s.exec(t, `UPDATE settings SET locked=false WHERE "group"='site' AND name='maintenance'`)
	s.request(t, "PUT", path, s.admin, open, 200)
	if entry()["maintenance"] != nil {
		t.Fatal("stale notice after reopening")
	}
}
