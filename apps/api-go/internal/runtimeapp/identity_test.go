package runtimeapp

import (
	"net/http"
	"net/http/httptest"
	"testing"
)

func TestDeliveryDoesNotRedirectOrExposeResponse(t *testing.T) {
	for _, status := range []int{200, 302, 429, 500} {
		srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
			if r.Method != "POST" || r.Header.Get("Authorization") != "Bearer synthetic" || r.Header.Get("Content-Type") != "application/json" || r.URL.Path != "/send" {
				t.Error("wrong delivery transport")
			}
			w.Header().Set("Location", "/unexpected")
			w.WriteHeader(status)
			w.Write([]byte("provider response"))
		}))
		client := deliveryClient()
		client.Transport = srv.Client().Transport
		err := sendMessage(t.Context(), client, srv.URL+"/send", "synthetic", map[string]any{"text": "local"})
		srv.Close()
		if (err == nil) != (status == 200) || err != nil && err.Error() != "delivery unavailable" {
			t.Fatal("delivery did not fail safely")
		}
	}
}
