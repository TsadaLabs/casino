package commands

import (
	"net/http/httptest"
	"testing"
)

func TestAnonymousVisit(t *testing.T) {
	r := httptest.NewRequest("POST", "/api/public/visit", nil)
	r.Header.Set("Origin", "https://player.example.test")
	r.Header.Set("CF-IPCountry", "DE")
	raw := []byte(`{"path":"/categories?affiliate=hello&code=discard","userId":"42","ip":"client","country":"CY",
		"visitorId":"11111111-1111-4111-8111-111111111111","sessionId":"11111111-1111-4111-8111-111111111112",
		"referrer":"https://example.test/secret?code=discard"}`)
	in := visitFields(raw, r, "192.0.2.1")
	if !validateTracking(httptest.NewRecorder(), in) || in["userId"] != nil || in["ip"] != "192.0.2.1" || in["country"] != "DE" ||
		in["attribution"].(map[string]any)["affiliateCode"] != "hello" || in["referrer"] != "https://example.test" ||
		in["fullUrl"] != "https://player.example.test/categories?affiliate=hello" {
		t.Fatal("unexpected public visit fields")
	}
	for _, path := range []string{"//example.test/", "https://example.test/", "/auth/oauth/callback?code=discard"} {
		if visitFields([]byte(`{"path":"`+path+`"}`), r, "") != nil {
			t.Fatal("unexpected visit URL accepted")
		}
	}
}
