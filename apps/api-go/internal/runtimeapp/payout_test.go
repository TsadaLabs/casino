package runtimeapp

import (
	"net/http"
	"net/http/httptest"
	"net/netip"
	"sync/atomic"
	"testing"
	"time"

	"open-casino/api-go/internal/commands"
)

func TestProviderAttempts(t *testing.T) {
	for _, state := range []string{"processing", "rejected", "no_response", "invalid"} {
		t.Run(state, func(t *testing.T) {
			var calls atomic.Int32
			server := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
				if r.URL.Path == "/api/public/auth" {
					w.Write([]byte(`{"token":"test"}`))
					return
				}
				if r.URL.Path != "/api/public/withdrawal" || r.Header.Get("Idempotency-Key") != "same" || r.Header.Get("Authorization") != "Bearer test" {
					t.Error("wrong request")
				}
				calls.Add(1)
				switch state {
				case "processing":
					w.Write([]byte(`{"data":{"id":"reference"}}`))
				case "rejected":
					w.WriteHeader(422)
				case "invalid":
					w.Write([]byte("{}"))
				case "no_response":
					panic(http.ErrAbortHandler)
				}
			}))
			defer server.Close()
			client := server.Client()
			client.Timeout = time.Second
			c := cpayClient{http: client, base: server.URL}
			out := c.submit(t.Context(), commands.Submission{Key: "same", Address: "synthetic", Amount: "1.00"})
			attempts := int32(1)
			if state == "no_response" {
				attempts = 2
			}
			if out.State != state || calls.Load() != attempts {
				t.Fatalf("outcome %s, attempts %d", out.State, calls.Load())
			}
		})
	}
}
func TestTrustedPeer(t *testing.T) {
	a := app{proxy: []netip.Prefix{netip.MustParsePrefix("192.0.2.0/24")}}
	for _, peer := range []string{"192.0.2.3", "203.0.113.1"} {
		r := httptest.NewRequest("GET", "/up", nil)
		r.RemoteAddr = peer + ":81"
		r.Header.Set("X-Real-IP", "203.0.113.4")
		r.Header.Set("CF-IPCountry", "CY")
		a.clientAddress(r)
		trusted := peer == "192.0.2.3"
		if (r.Header.Get("CF-IPCountry") == "CY") != trusted || (r.RemoteAddr == "203.0.113.4:81") != trusted {
			t.Fatal("unexpected proxy decision")
		}
	}
}
