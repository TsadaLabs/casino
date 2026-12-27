package igsp

import (
	"context"
	"crypto/rand"
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"
	"time"
)

type claim struct{}

func (claim) Claim(context.Context, string, string, string, time.Time) error { return nil }

func TestIGSPPeer(t *testing.T) {
	a, b := make([]byte, 64), make([]byte, 64)
	rand.Read(a)
	rand.Read(b)
	var c *Client
	api := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if e := c.outbound.Verify(r, claim{}); e != nil {
			t.Error("verification", e)
			w.WriteHeader(401)
			return
		}
		json.NewEncoder(w).Encode(map[string]any{"data": []any{}, "cursor": map[string]any{"next": nil}, "meta": map[string]any{"as_of": time.Now(), "has_more": false, "returned": 0}})
	}))
	defer api.Close()
	var e error
	c, e = New(Config{Operator: "test-casino", KeyID: "key", LaunchKey: a, WalletKey: b, Endpoint: api.URL, API: "https://api.example.test", Player: "https://play.example.test", Lobby: "https://casino.example.test/"}, api.Client().Transport)
	if e != nil {
		t.Fatal(e)
	}
	r, _ := http.NewRequest("GET", api.URL+"/igsp/v1/games?limit=100", nil)
	r.Header.Set("X-Operator-ID", c.Operator)
	if e = c.outbound.Sign(r, c.KeyID); e != nil {
		t.Fatal(e)
	}
	if _, e = c.Catalog(t.Context()); e != nil {
		t.Fatal(e)
	}
}

func TestIGSPMoney(t *testing.T) {
	base := `{"player_id":"p","session_id":"s","game_id":"game","currency":"USD","action":"bet","transaction_id":"b","round_id":"1","type":"bet","amount":"0.01"}`
	if _, n, ok := Parse(strings.NewReader(base)); !ok || n != 1 {
		t.Fatal("one cent")
	}
	for _, bad := range []string{"0.00", "0.001", "1e3", "-1.00", "9007199254.75", "01.23", `0.01","amount":"8.50`} {
		if _, _, ok := Parse(strings.NewReader(strings.Replace(base, "0.01", bad, 1))); ok {
			t.Error(bad)
		}
	}
}
