package acceptance

import (
	"encoding/json"
	"fmt"
	"strings"
	"testing"
	"time"

	"open-casino/api-go/internal/commands"
)

func (s *suite) providerSettings(t *testing.T, opts commands.Options) {
	const base = "https://api.gamingdbx.com/v1/catalog"
	for _, tc := range []struct {
		slug, section, key string
		config             object
	}{
		{"gamingdbx", "gamingdbx", "api_key", object{"base_url": base, "timeout": 15, "verify_ssl": true}},
		{"slotegrator", "slotegrator", "merchant_key", object{"base_url": opts.SlotURL, "merchant_id": "test", "timeout": 10, "verify_ssl": true}},
		{"cpay", "cpay", "private_key", object{"base_url": "https://api.cpay.world", "public_key": "test", "timeout": 10, "verify_ssl": true}},
		{"resend", "resend", "api_key", object{}},
		{"google-oauth", "oauth", "client_secret", object{"provider": "google", "client_id": "test-google"}},
		{"facebook-oauth", "oauth", "client_secret", object{"provider": "facebook", "client_id": "test-facebook"}},
	} {
		t.Run(tc.slug, func(t *testing.T) {
			var id int64
			if err := s.db.QueryRow(t.Context(), "SELECT id FROM providers WHERE slug=$1", tc.slug).Scan(&id); err != nil {
				t.Fatal(err)
			}
			url := fmt.Sprintf("/api/admin/providers/%d", id)
			cfg := tc.config
			body := object{"is_active": false, "slug": tc.slug, "config": object{tc.section: cfg}}
			s.request(t, "PATCH", url, s.admin, object{"is_active": true}, 422)
			secret := strings.Repeat("synthetic-one-", 3)
			if tc.slug == "gamingdbx" {
				s.exec(t, "INSERT INTO provider_credentials(provider_id,name,value) VALUES($1,'api_key','eyJpdiI6synthetic')", id)
				s.request(t, "PUT", url, s.admin, body, 422)
			}
			if tc.slug == "resend" {
				s.exec(t, `UPDATE providers SET config='{"resend":{"api_key":"synthetic-legacy"}}' WHERE id=$1`, id)
				s.request(t, "PUT", url, s.admin, body, 422)
			}
			cfg[tc.key] = secret
			s.request(t, "PUT", url, s.player, body, 403)
			check := func(row object) {
				t.Helper()
				b, _ := json.Marshal(row)
				if strings.Contains(string(b), "synthetic-") || strings.Contains(string(b), "gcm1:") || row["credential_configured"] != true || row["credential_stored"] != true {
					t.Fatal("unsafe or missing credential status")
				}
				section := row["config"].(object)[tc.section].(object)
				if _, found := section[tc.key]; found {
					t.Fatal("secret field in response")
				}
				if tc.slug == "gamingdbx" && section["api_key_configured"] != true {
					t.Fatal("missing GamingDBX status")
				}
			}
			check(s.request(t, "PUT", url, s.admin, body, 200)["data"].(object))
			check(s.request(t, "GET", url, s.admin, nil, 200)["data"].(object))
			if tc.slug == "gamingdbx" {
				s.request(t, "POST", "/api/admin/providers/gamingdbx/sync-runs", s.admin, object{"mode": "full"}, 422)
			}
			stored := func() string {
				t.Helper()
				var value, public string
				if err := s.db.QueryRow(t.Context(), "SELECT pc.value,p.config::text FROM provider_credentials pc JOIN providers p ON p.id=pc.provider_id WHERE p.id=$1 AND pc.name=$2", id, tc.key).Scan(&value, &public); err != nil {
					t.Fatal(err)
				}
				if !strings.HasPrefix(value, "gcm1:") || strings.Contains(value+public, "synthetic-") || strings.Contains(public, tc.key) {
					t.Fatal("secret stored incorrectly")
				}
				return value
			}
			first := stored()
			cfg[tc.key] = ""
			body["is_active"] = true
			check(s.request(t, "PUT", url, s.admin, body, 200)["data"].(object))
			delete(cfg, tc.key)
			check(s.request(t, "PUT", url, s.admin, body, 200)["data"].(object))
			if tc.section == "oauth" {
				s.request(t, "GET", "/api/player/oauth/"+tc.config["provider"].(string)+"/redirect?intent=login", "", nil, 302)
			}
			if stored() != first {
				t.Fatal("empty key changed ciphertext")
			}
			s.request(t, "PATCH", url, s.admin, object{"slug": "renamed"}, 422)
			s.request(t, "DELETE", url, s.admin, nil, 409)
			if tc.slug == "gamingdbx" {
				for k, v := range (object{"base_url": "https://example.test/other", "timeout": 121, "verify_ssl": false, "unexpected": true}) {
					s.request(t, "PATCH", url, s.admin, object{"config": object{"gamingdbx": object{k: v, "api_key": "synthetic-invalid"}}}, 422)
				}
				settings, err := opts.WithProvider(t.Context(), s.db, "gamingdbx")
				if err != nil || settings.GamingURL != base || settings.GamingKey != secret || settings.ProviderTimeout != 15*time.Second {
					t.Fatal("invalid runtime settings")
				}
				cfg["timeout"] = 12
			}
			cfg[tc.key] = strings.Repeat("synthetic-two-", 3)
			check(s.request(t, "PUT", url, s.admin, body, 200)["data"].(object))
			if stored() == first {
				t.Fatal("rotation failed")
			}
			if tc.slug == "gamingdbx" {
				next, err := opts.WithProvider(t.Context(), s.db, "gamingdbx")
				if err != nil || next.GamingKey != cfg[tc.key] || next.ProviderTimeout != 12*time.Second {
					t.Fatal("stale provider options")
				}
				withoutKey := opts
				withoutKey.ProviderCipher = nil
				withoutKey.GamingKey = "synthetic-fallback"
				if _, err = withoutKey.WithProvider(t.Context(), s.db, "gamingdbx"); err == nil {
					t.Fatal("silently reused environment key")
				}
			}
			s.request(t, "PATCH", url, s.admin, object{"is_active": false}, 200)
		})
	}
	b, _ := json.Marshal(s.request(t, "GET", "/api/admin/providers", s.admin, nil, 200))
	if strings.Contains(string(b), "synthetic-") || strings.Contains(string(b), "gcm1:") {
		t.Fatal("credential in provider list")
	}
}
