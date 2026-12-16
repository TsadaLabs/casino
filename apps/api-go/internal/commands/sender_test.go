package commands

import "testing"

func TestEffectiveSender(t *testing.T) {
	for _, c := range []struct{ domain, local, want, source string }{
		{" HTTPS://Mail.Example.Test/ ", " ADMIN+Notice ", "admin+notice@mail.example.test", "db_settings"},
		{"-bad.test", "admin", "fallback@example.test", "env_fallback"},
		{"example.test", "invalid name", "fallback@example.test", "env_fallback"},
	} {
		data := fields{"domain": c.domain, "local_part": c.local}
		effectiveSender(data, "fallback@example.test")
		if data["domain"] != c.domain || data["local_part"] != c.local || data["source"] != c.source || data["from_address"] != c.want {
			t.Error("unexpected sender projection")
		}
	}
}
