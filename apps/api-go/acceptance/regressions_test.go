package acceptance

import (
	"bytes"
	"fmt"
	"net/http/httptest"
	"testing"
)

func (s *suite) regressions(t *testing.T) {
	for path, want := range map[string]int{
		"admin/register": 404, "admin/login": 422, "admin/resend-otp": 422, "admin/verify-otp": 422,
		"hooks/cpay": 401, "hooks/slotegrator": 200, "internal/frontend-tracking/bootstrap": 403,
		"player/auth/verify": 422, "player/auth/start": 422, "player/auth/resend": 422,
		"player/oauth/exchange": 422, "public/sessions": 422, "public/visit": 403,
	} {
		t.Run("public validation/"+path, func(t *testing.T) {
			data := s.request(t, "POST", "/api/"+path, "", object{}, want)
			if want == 200 && data["error_code"] != "INTERNAL_ERROR" {
				t.Fatal("unsigned callback accepted")
			}
		})
	}
	for _, p := range []string{"google", "facebook", "other"} {
		base := "/api/player/oauth/" + p
		s.request(t, "GET", base+"/redirect", "", nil, 422)
		s.request(t, "GET", base+"/callback", "", nil, 302)
	}
	t.Run("admin only", func(t *testing.T) {
		for _, p := range []string{"catalog/clear", "media/images/presign", "media/images/complete"} {
			s.request(t, "POST", "/api/admin/"+p, s.admin, object{}, 422)
		}
		for _, a := range []string{"check", "prepare", "cancel", "install", "set_channel"} {
			s.request(t, "POST", "/api/admin/settings/updates/"+a, s.admin, object{}, 403)
		}
	})
	t.Run("money validation", func(t *testing.T) {
		for _, path := range []string{"deposit-requests", "withdrawal-requests"} {
			for _, key := range []string{"", "wr:1", "cpay:deposit:1"} {
				s.request(t, "POST", "/api/player/"+path, s.player, object{"idempotency_key": key, "meta": object{"provider": "cpay"}}, 422)
			}
		}
	})
	t.Run("media", s.media)
	t.Run("provider settings", func(t *testing.T) {
		path := "/api/admin/providers"
		provider := object{"name": "Tracking", "slug": "contract-tag", "type": "tracking", "config": object{"google_tag": object{"tag_id": "G-TEST123"}}}
		id := s.request(t, "POST", path, s.admin, provider, 201)["data"].(object)["id"]
		s.request(t, "POST", path, s.admin, provider, 422)
		url := fmt.Sprintf("%s/%v", path, id)
		for _, cfg := range []object{{"google_tag": object{"tag_id": "<script>"}}, {"oauth": object{"client_secret": "synthetic"}}, {"cpay": object{"private_key": "synthetic"}}} {
			s.request(t, "PATCH", url, s.admin, object{"config": cfg}, 422)
		}
		s.request(t, "PATCH", url, s.admin, object{"is_active": false}, 200)
		if s.request(t, "GET", url, s.admin, nil, 200)["data"].(object)["is_active"] != false {
			t.Fatal("provider still active")
		}
		s.request(t, "DELETE", url, s.admin, nil, 204)
		s.request(t, "GET", url, s.admin, nil, 404)
	})
	t.Run("default currency", func(t *testing.T) {
		var original int
		if err := s.db.QueryRow(t.Context(), "SELECT id FROM currencies WHERE is_default").Scan(&original); err != nil {
			t.Fatal(err)
		}
		path := "/api/admin/currencies"
		first := fmt.Sprintf("%s/%d", path, original)
		s.request(t, "DELETE", first, s.admin, nil, 422)
		s.request(t, "PATCH", first, s.admin, object{"is_enabled": false}, 422)
		body := object{"code": "XTS", "name": "Synthetic", "precision": 6, "is_enabled": true, "is_default": true}
		s.request(t, "POST", path, s.admin, body, 422)
		body["is_default"] = false
		created := s.request(t, "POST", path, s.admin, body, 201)["data"].(object)
		id := created["id"]
		url := fmt.Sprintf("%s/%v", path, id)
		policy := url + "/wallet-provisioning"
		if created["auto_create_wallets"] != false {
			t.Fatal("new currency enabled wallet creation")
		}
		checkWallets := func(enabled bool, events int) {
			t.Helper()
			var total, players, changes int
			err := s.db.QueryRow(t.Context(), `SELECT
 (SELECT count(*) FROM wallets WHERE currency_id=$1 AND type='funds' AND balance_minor=0),
 (SELECT count(*) FROM users WHERE role='player'),
 (SELECT count(*) FROM events WHERE event_type='currency.wallet_provisioning.updated' AND event_details->>'currency_id'=$1::bigint::text)`, int64(id.(float64))).Scan(&total, &players, &changes)
			if err != nil || players == 0 || (enabled && total != players) || (!enabled && total != 0) || changes != events {
				t.Fatalf("wallets=%d players=%d events=%d err=%v", total, players, changes, err)
			}
		}
		checkWallets(false, 0)
		enable := object{"enabled": true}
		stop := object{"enabled": false}
		s.request(t, "PUT", first+"/wallet-provisioning", s.admin, stop, 422)
		s.request(t, "PUT", policy, s.player, enable, 403)
		s.request(t, "PUT", policy, s.admin, object{}, 422)
		s.request(t, "PATCH", url, s.admin, object{"is_default": true}, 422)
		s.request(t, "PATCH", url, s.admin, object{"is_enabled": false}, 200)
		s.request(t, "PUT", policy, s.admin, enable, 422)
		s.request(t, "PATCH", url, s.admin, object{"is_enabled": true, "auto_create_wallets": true}, 200)
		checkWallets(false, 0)
		t.Run("concurrent activation", func(t *testing.T) {
			for range 2 {
				t.Run("create", func(t *testing.T) {
					t.Parallel()
					s.request(t, "PUT", policy, s.admin, enable, 200)
				})
			}
		})
		checkWallets(true, 1)
		if s.request(t, "GET", url, s.admin, nil, 200)["data"].(object)["auto_create_wallets"] != true {
			t.Fatal("wallet policy was not saved")
		}
		s.request(t, "PATCH", url, s.admin, object{"is_default": true}, 200)
		s.request(t, "POST", path, s.admin, body, 422)
		if s.request(t, "GET", first, s.admin, nil, 200)["data"].(object)["is_default"] != false {
			t.Fatal("multiple defaults")
		}
		s.request(t, "PATCH", first, s.admin, object{"is_default": true}, 200)
		s.request(t, "PUT", policy, s.admin, stop, 200)
		checkWallets(true, 2)
		s.request(t, "DELETE", url, s.admin, nil, 422)
		s.request(t, "PATCH", url, s.admin, object{"precision": 2}, 409)
		body["code"], body["is_enabled"], body["is_default"] = "XXX", false, false
		unused := s.request(t, "POST", path, s.admin, body, 201)["data"].(object)["id"]
		s.request(t, "DELETE", fmt.Sprintf("%s/%v", path, unused), s.admin, nil, 204)
	})
	t.Run("bonus lifecycle", func(t *testing.T) {
		path := "/api/admin/bonuses"
		b := object{"code": "WELCOME_100", "name": "Welcome", "type": "deposit", "status": "active", "percentage": 100, "wagering_multiplier": 35, "validity_hours": 168, "is_claimable": true, "bonus_config_json": object{"campaign": "welcome"}}
		id := s.request(t, "POST", path, s.admin, b, 201)["data"].(object)["id"]
		s.request(t, "POST", path, s.admin, b, 422)
		url := fmt.Sprintf("%s/%v", path, id)
		b["percentage"] = 110
		s.request(t, "PUT", url, s.admin, b, 200)
		d := s.request(t, "GET", url, s.admin, nil, 200)["data"].(object)
		if d["bonus_config_json"].(object)["campaign"] != "welcome" {
			t.Fatal("config lost")
		}
		s.request(t, "POST", url+"/deactivate", s.admin, object{}, 200)
		s.request(t, "DELETE", url, s.admin, nil, 200)
		s.request(t, "POST", url+"/restore", s.admin, object{}, 200)
		s.request(t, "GET", url, s.admin, nil, 200)
	})
	t.Run("public catalog", s.publicCatalog)
	t.Run("player access", s.playerAccess)
	t.Run("favorites", s.favorites)
	t.Run("session management", s.sessionManagement)
}
func (s *suite) media(t *testing.T) {
	const path = "/api/admin/media/images/"
	png := []byte("\x89PNG\r\n\x1a\n")
	meta := object{"scope": "games", "mime_type": "image/png", "size": len(png)}
	result := s.request(t, "POST", path+"presign", s.admin, meta, 200)["data"].(object)
	token := result["upload_token"].(string)
	url := "/storage/" + result["path"].(string)
	request := func(method, key string, body []byte, want int) {
		t.Helper()
		r := httptest.NewRequest(method, url, bytes.NewReader(body))
		r.Header.Set("X-Upload-Token", key)
		r.Header.Set("Content-Type", "image/png")
		w := httptest.NewRecorder()
		s.m.ServeHTTP(w, r)
		if w.Code != want {
			t.Fatalf("%s object got %d expected %d", method, w.Code, want)
		}
		if method == "GET" && want == 200 && !bytes.Equal(w.Body.Bytes(), png) {
			t.Fatal("wrong content")
		}
	}
	request("PUT", "invalid", png, 403)
	request("PUT", token, []byte("notapng!"), 422)
	request("PUT", token, png, 200)
	request("PUT", token, png, 409)
	request("GET", "", nil, 404)
	s.request(t, "POST", path+"complete", s.admin, object{"upload_token": token}, 200)
	request("GET", "", nil, 200)
	request("PUT", token, png, 403)
}
