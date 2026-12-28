package acceptance

import (
	"bytes"
	"crypto/rand"
	"crypto/sha256"
	_ "embed"
	"encoding/base64"
	"encoding/json"
	"fmt"
	"net/http/httptest"
	"os"
	"regexp"
	"strings"
	"testing"

	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"
	"open-casino/api-go/internal/commands"
	"open-casino/api-go/internal/dbjson"
	"open-casino/api-go/internal/readapi"
	"open-casino/api-go/internal/routeaudit"
)

//go:embed routes.txt
var contracts string
var param = regexp.MustCompile(`\{[^}]+\}`)

func TestRouteInventory(t *testing.T) {
	var m routeaudit.Mux
	readapi.Register(&m, nil, nil)
	commands.Register(&m, nil, nil, commands.Options{})
	routes := map[string]bool{}
	for _, p := range m.Patterns {
		if strings.Contains(p, " /api/") {
			routes[param.ReplaceAllString(p, "{}")] = true
		}
	}
	for _, line := range strings.Split(strings.TrimSpace(contracts), "\n") {
		f := strings.Fields(line)
		key := param.ReplaceAllString(f[0]+" "+f[1], "{}")
		if !routes[key] {
			t.Errorf("missing route %s", key)
		}
		delete(routes, key)
	}
	for r := range routes {
		t.Errorf("missing route contract %s", r)
	}
}

type suite struct {
	m             routeaudit.Mux
	db            *pgxpool.Pool
	admin, player string
}

func contractDB(t *testing.T, role, db string) *pgxpool.Pool {
	t.Helper()
	isolated(t)
	cfg, err := pgxpool.ParseConfig("postgres://casino_" + role + "@go-postgres:5432/contract_" + db + "_test?sslmode=disable")
	if err != nil {
		t.Fatal(err)
	}
	cfg.AfterConnect = dbjson.AfterConnect
	cfg.ConnConfig.DefaultQueryExecMode = pgx.QueryExecModeExec
	cfg.ConnConfig.RuntimeParams["statement_timeout"] = "5000"
	pool, err := pgxpool.NewWithConfig(t.Context(), cfg)
	if err != nil {
		t.Fatal(err)
	}
	t.Cleanup(pool.Close)
	return pool
}
func (s *suite) session(t *testing.T, role string) string {
	t.Helper()
	var id int64
	if err := s.db.QueryRow(t.Context(), "INSERT INTO users(email,role,email_verified_at,created_at,updated_at) VALUES($1,$2,now(),now(),now()) RETURNING id", role+"@contract.test", role).Scan(&id); err != nil {
		t.Fatal(err)
	}
	return s.extraSession(t, id)
}

func (s *suite) extraSession(t *testing.T, id int64) string {
	t.Helper()
	var raw [32]byte
	if _, err := rand.Read(raw[:]); err != nil {
		t.Fatal(err)
	}
	token := base64.RawURLEncoding.EncodeToString(raw[:])
	hash := sha256.Sum256([]byte(token))
	_, err := s.db.Exec(t.Context(), `INSERT INTO access_tokens(user_id,device_name,token_hash,expires_at)
 VALUES($1,'test',$2,now()+interval '1 hour')`, id, hash[:])
	if err != nil {
		t.Fatal(err)
	}
	return token
}
func (s *suite) request(t *testing.T, method, path, token string, body object, want int) object {
	t.Helper()
	raw, _ := json.Marshal(body)
	if body == nil {
		raw = nil
	}
	r := httptest.NewRequest(method, path, bytes.NewReader(raw))
	r.Header.Set("Accept", "application/json")
	r.Header.Set("Content-Type", "application/json")
	r.Header.Set("CF-IPCountry", "DE")
	if token != "" {
		r.Header.Set("Authorization", "Bearer "+token)
	}
	w := httptest.NewRecorder()
	s.m.ServeHTTP(w, r)
	if w.Code != want {
		t.Fatalf("%s %s got %d expected %d", method, path, w.Code, want)
	}
	var out object
	if w.Body.Len() > 0 && want < 300 && json.Unmarshal(w.Body.Bytes(), &out) != nil {
		t.Fatal("invalid JSON")
	}
	return out
}
func TestRouteContracts(t *testing.T) {
	if os.Getenv("CASINO_TEST_CONTRACTS") != "yes" {
		t.Skip("run scripts/test-safe.sh --contracts")
	}
	isolated(t)
	s := suite{db: contractDB(t, "writer", "main")}
	key, err := commands.ProviderCipher(strings.Repeat("ab", 32))
	if err != nil {
		t.Fatal(err)
	}
	opts := commands.Options{TrackingToken: strings.Repeat("t", 32), PublicAPI: "https://api.example.test", PlayerOrigin: "https://player.example.test", ProviderCipher: key, SlotURL: "https://slots.example.test/api/v1"}
	readapi.RegisterWithProviders(&s.m, contractDB(t, "reader", "main"), contractDB(t, "reader", "slots"), opts.ProviderDefaults(), "", false)
	commands.Register(&s.m, s.db, contractDB(t, "writer", "slots"), opts)
	s.admin = s.session(t, "admin")
	s.player = s.session(t, "player")
	for _, line := range strings.Split(strings.TrimSpace(contracts), "\n") {
		f := strings.Fields(line)
		method, route, access := f[0], f[1], f[2]
		path := param.ReplaceAllString(route, "9999999")
		if strings.Contains(route, "{action}") {
			path = strings.Replace(route, "{action}", "check", 1)
		}
		if access != "public" {
			t.Run("guest/"+route+"/"+method, func(t *testing.T) { s.request(t, method, path, "", nil, 401) })
			t.Run("expired/"+route+"/"+method, func(t *testing.T) { s.request(t, method, path, "1|unknown", nil, 401) })
			if access == "admin" {
				t.Run("wrong-role/"+route+"/"+method, func(t *testing.T) { s.request(t, method, path, s.player, nil, 403) })
			}
		}
		if method == "GET" && !strings.Contains(route, "oauth/") {
			token := ""
			if access == "admin" {
				token = s.admin
			}
			if access == "player" {
				token = s.player
			}
			status := 200
			if route != path {
				status = 404
			}
			switch path {
			case "/api/player/favorites/status", "/api/public/banners", "/api/admin/providers/slotegrator/free-spins", "/api/admin/providers/slotegrator/limits", "/api/admin/providers/slotegrator/validation":
				status = 422
			}
			t.Run("read/"+route, func(t *testing.T) {
				out := s.request(t, method, path, token, nil, status)
				if status == 200 && len(out) == 0 {
					t.Fatal("empty result")
				}
			})
		}
	}
	t.Run("missing providers", func(t *testing.T) {
		for slug, suffix := range map[string]string{"cpay": "currencies", "gamingdbx": "sync-runs"} {
			s.exec(t, "UPDATE providers SET slug=$2 WHERE slug=$1", slug, "hidden-"+slug)
			s.request(t, "GET", "/api/admin/providers/"+slug+"/"+suffix, s.admin, nil, 404)
			s.exec(t, "UPDATE providers SET slug=$1 WHERE slug=$2", slug, "hidden-"+slug)
		}
	})
	t.Run("lobby settings", s.lobbySettings)
	t.Run("maintenance settings", s.maintenance)
	t.Run("appearance settings", s.appearance)
	t.Run("domain", func(t *testing.T) { s.domain(t) })
	t.Run("encrypted provider settings", func(t *testing.T) { s.providerSettings(t, opts) })
	t.Run("anonymous player attribution", func(t *testing.T) {
		for i := 0; i < 2; i++ {
			r := httptest.NewRequest("POST", "/api/public/visit", strings.NewReader(`{
				"visitorId":"a252be22-3aad-49af-a144-cd4e97353e35",
				"sessionId":"3140a4e2-1fd2-4272-83c7-65b124d0d197",
				"path":"/?utm_source=fixture&code=discard","userId":"1","country":"CY"}`))
			r.Header.Set("Origin", opts.PlayerOrigin)
			r.Header.Set("CF-IPCountry", "DE")
			w := httptest.NewRecorder()
			s.m.ServeHTTP(w, r)
			if w.Code != 200 {
				t.Fatalf("visit returned %d", w.Code)
			}
		}
		var count int
		err := s.db.QueryRow(t.Context(), `SELECT count(*) FROM frontend_sessions
			WHERE session_id='3140a4e2-1fd2-4272-83c7-65b124d0d197' AND user_id IS NULL
			AND entry_country='DE' AND utm_source='fixture' AND entry_url='https://player.example.test/?utm_source=fixture'`).Scan(&count)
		if err != nil || count != 1 {
			t.Fatal("anonymous visit did not preserve the first session")
		}
	})
	s.regressions(t)
	t.Run("iGSP", s.testRGS)
}
func (s *suite) domain(t *testing.T) {
	t.Run("tag upsert and restore", func(t *testing.T) {
		path := "/api/admin/tags"
		tag := object{"code": "manual", "name": "Manual"}
		id := s.request(t, "POST", path, s.admin, tag, 201)["data"].(object)["id"]
		tag["name"] = "Renamed"
		if s.request(t, "POST", path, s.admin, tag, 200)["data"].(object)["id"] != id {
			t.Fatal("upsert duplicated tag")
		}
		s.request(t, "DELETE", fmt.Sprintf("%s/%v", path, id), s.admin, nil, 200)
		if s.request(t, "POST", path, s.admin, tag, 200)["data"].(object)["id"] != id {
			t.Fatal("restore created a second tag")
		}
	})

	for _, p := range []string{"languages", "countries", "currencies", "tags", "publishers", "categories", "games", "bonuses", "rules", "ranks", "banners", "providers", "banner-placements"} {
		t.Run("validate/"+p, func(t *testing.T) { s.request(t, "POST", "/api/admin/"+p, s.admin, object{}, 422) })
	}
	for _, p := range []string{"categories", "publishers"} {
		t.Run("crud/"+p, func(t *testing.T) {
			path := "/api/admin/" + p
			body := object{"name": "Sample", "slug": "sample", "is_active": true, "sort_order": 7}
			added := s.request(t, "POST", path, s.admin, body, 201)
			data := added["data"].(object)
			if data["name"] != "Sample" || data["id"] == nil {
				t.Fatal("wrong created record")
			}
			url := fmt.Sprintf("%s/%v", path, data["id"])
			s.request(t, "GET", url, s.admin, nil, 200)
			body["name"] = "Changed"
			s.request(t, "PUT", url, s.admin, body, 200)
			if s.request(t, "GET", url, s.admin, nil, 200)["data"].(object)["name"] != "Changed" {
				t.Fatal("update not committed")
			}
			s.request(t, "DELETE", url, s.admin, nil, 204)
			s.request(t, "GET", url, s.admin, nil, 404)
		})
	}
}
