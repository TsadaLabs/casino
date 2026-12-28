package acceptance

import "testing"

func (s *suite) appearance(t *testing.T) {
	const path = "/api/admin/settings/appearance"
	get := func() object { return s.request(t, "GET", path, s.admin, nil, 200)["data"].(object) }
	public := func() object {
		return s.request(t, "GET", "/api/public/country-access", "", nil, 200)["data"].(object)["appearance"].(object)
	}
	initial := get()
	if initial["current"] != nil || public()["mode"] != "auto" || public()["light"] == nil {
		t.Fatal("missing built-in themes")
	}
	input := initial["defaults"].(object)
	light := input["light"].(object)
	for _, bad := range []any{"#def", "red", "url(https://example.test)", nil, 12} {
		light["accent"] = bad
		s.request(t, "PUT", path, s.admin, input, 422)
	}
	light["accent"] = "#ABCDEF"
	light["extra"] = "private"
	input["mode"] = "invalid"
	s.request(t, "PUT", path, s.admin, input, 422)
	if get()["current"] != nil {
		t.Fatal("invalid theme was saved")
	}
	input["mode"] = "dark"
	input["allow_switch"] = false
	s.request(t, "PUT", path, s.admin, input, 200)
	for _, data := range []object{public(), get()["current"].(object)} {
		palette := data["light"].(object)
		if palette["accent"] != "#abcdef" || palette["extra"] != nil || data["mode"] != "dark" || data["allow_switch"] != false {
			t.Fatal("incorrect appearance projection")
		}
	}
	s.exec(t, `UPDATE settings SET locked=true WHERE "group"='site' AND name='appearance'`)
	input["mode"] = "light"
	s.request(t, "PUT", path, s.admin, input, 409)
	if public()["mode"] != "dark" {
		t.Fatal("locked appearance changed")
	}
	s.exec(t, `DELETE FROM settings WHERE "group"='site' AND name='appearance'`)
}
