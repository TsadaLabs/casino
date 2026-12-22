package acceptance

import (
	"bytes"
	"context"
	"crypto/sha256"
	"encoding/base64"
	"encoding/json"
	"image"
	"image/png"
	"io"
	"net/http"
	"os"
	"testing"
	"time"

	"errors"
	"github.com/gorilla/websocket"
	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgconn"
)

func isolated(t *testing.T) {
	t.Helper()
	if os.Getenv("CASINO_RUN_ACCEPTANCE") != "yes" {
		t.Skip("run scripts/test-go-runtime.sh")
	}
	if os.Getenv("CASINO_WRITE_DSN") != "postgres://casino_writer@go-postgres:5432/casino_main_test?sslmode=disable" ||
		os.Getenv("CASINO_READ_DSN") != "postgres://casino_reader@go-postgres:5432/casino_main_test?sslmode=disable" ||
		os.Getenv("CASINO_SLOTS_DATABASE") != "casino_slots_test" || os.Getenv("CASINO_REDIS_URL") != "redis://go-redis:6379/0" {
		t.Fatal("wrong test targets")
	}
}

type object = map[string]any

func call(t *testing.T, method, path, token string, body object, status int) object {
	t.Helper()
	t.Helper()
	return callAt(t, "http://go-api:8080", method, path, token, body, status)
}

func callAt(t *testing.T, origin, method, path, token string, body object, status int) object {
	t.Helper()
	b, _ := json.Marshal(body)
	req, err := http.NewRequestWithContext(t.Context(), method, origin+path, bytes.NewReader(b))
	if err != nil {
		t.Fatal("request setup failed")
	}
	req.Header.Set("Accept", "application/json")
	req.Header.Set("Content-Type", "application/json")
	req.Header.Set("Origin", "http://browser.test")
	if token != "" {
		req.Header.Set("Authorization", "Bearer "+token)
	}
	client := http.Client{Timeout: 10 * time.Second, CheckRedirect: func(*http.Request, []*http.Request) error { return http.ErrUseLastResponse }}
	res, err := client.Do(req)
	if err != nil {
		t.Fatalf("%s %s transport error", method, path)
	}
	defer res.Body.Close()
	if res.StatusCode != status || res.Header.Get("X-Request-ID") == "" || res.Header.Get("Access-Control-Allow-Origin") != "http://browser.test" {
		t.Fatalf("%s %s got %d expected %d or missing headers", method, path, res.StatusCode, status)
	}
	var result object
	if status == 200 && path != "/up" && json.NewDecoder(res.Body).Decode(&result) != nil {
		t.Fatalf("invalid JSON for %s", path)
	}
	return result
}
func TestPublicBootstrapScopes(t *testing.T) {
	isolated(t)
	const path = "/api/public/bootstrap"
	for _, test := range []struct {
		query string
		keys  []string
	}{
		{"", []string{"tracking", "banners", "payments"}},
		{"?scope=site", []string{"branding", "tracking"}},
		{"?scope=lobby", []string{"branding", "tracking", "banners"}},
		{"?scope=payments", []string{"payments"}},
		{"?scope=site", []string{"branding", "tracking"}},
	} {
		data := call(t, "GET", path+test.query, "", nil, 200)["data"].(object)
		if len(data) != len(test.keys) {
			t.Fatalf("unexpected fields for %s", test.query)
		}
		for _, key := range test.keys {
			if data[key] == nil {
				t.Fatalf("missing %s for %s", key, test.query)
			}
		}
		if branding, ok := data["branding"].(object); ok {
			for key := range branding {
				if key != "name" && key != "horizontal_logo_url" && key != "square_logo_url" {
					t.Fatal("unexpected public branding field")
				}
			}
		}
	}
	call(t, "GET", path+"?scope=invalid", "", nil, 422)
}

func TestStandalone(t *testing.T) {
	isolated(t)
	ctx, cancel := context.WithTimeout(t.Context(), 40*time.Second)
	defer cancel()
	reader, err := pgx.Connect(ctx, os.Getenv("CASINO_READ_DSN"))
	if err != nil {
		t.Fatal("reader not available")
	}
	defer reader.Close(ctx)
	_, err = reader.Exec(ctx, "DELETE FROM users WHERE false")
	var pg *pgconn.PgError
	if !errors.As(err, &pg) || pg.Code != "42501" {
		t.Fatal("missing database write protection")
	}
	var ok bool
	if err = reader.QueryRow(ctx, `SELECT (SELECT count(*) FROM users WHERE role='admin')=1 AND NOT EXISTS(SELECT 1 FROM pg_tables WHERE schemaname='public' AND tablename LIKE 'contract%')`).Scan(&ok); err != nil || !ok {
		t.Fatal("invalid seed")
	}
	for _, p := range []string{"/up", "/api/public/languages", "/api/public/bootstrap", "/api/public/games"} {
		call(t, "GET", p, "", nil, 200)
	}
	call(t, "GET", "/contracts", "", nil, 404)
	call(t, "GET", "/api/admin/me", "1|old-installation", nil, 401)
	call(t, "POST", "/api/admin/register", "", object{}, 404)
	login := call(t, "POST", "/api/admin/login", "", object{"email": "admin@example.test", "password": os.Getenv("CASINO_ADMIN_PASSWORD")}, 200)
	data, _ := login["data"].(object)
	token, _ := data["token"].(string)
	raw, err := base64.RawURLEncoding.Strict().DecodeString(token)
	if err != nil || len(raw) != 32 || len(token) != 43 {
		t.Fatal("invalid opaque login token")
	}
	digest := sha256.Sum256([]byte(token))
	if err := reader.QueryRow(ctx, "SELECT expires_at-created_at=interval '12 hours' FROM access_tokens WHERE token_hash=$1", digest[:]).Scan(&ok); err != nil || !ok {
		t.Fatal("admin token hash or lifetime")
	}
	call(t, "GET", "/api/admin/me", token, nil, 200)
	call(t, "GET", "/ops/jobs", "", nil, 401)
	call(t, "GET", "/ops/jobs", token, nil, 200)
	checkUpload(t, token)
	ws, _, err := websocket.DefaultDialer.DialContext(ctx, "ws://go-ws:8080/app/test-app", http.Header{"Origin": []string{"http://browser.test"}})
	if err != nil {
		t.Fatal("websocket unavailable")
	}
	defer ws.Close()
	ws.SetReadDeadline(time.Now().Add(20 * time.Second))
	read := func(name string) string {
		t.Helper()
		var msg struct{ Event, Data string }
		if ws.ReadJSON(&msg) != nil || msg.Event != name {
			t.Fatalf("expected %s", name)
		}
		return msg.Data
	}
	var hello map[string]any
	if json.Unmarshal([]byte(read("pusher:connection_established")), &hello) != nil {
		t.Fatal("invalid handshake")
	}
	call(t, "POST", "/api/broadcasting/auth", token, object{"socket_id": hello["socket_id"], "channel_name": "private-player.presence"}, 403)
	const presence = "private-dashboard.presence"
	presenceGrant := call(t, "POST", "/api/broadcasting/auth", token, object{"socket_id": hello["socket_id"], "channel_name": presence}, 200)
	if ws.WriteJSON(object{"event": "pusher:subscribe", "data": object{"channel": presence, "auth": presenceGrant["auth"]}}) != nil {
		t.Fatal("presence subscription failed")
	}
	read("pusher_internal:subscription_succeeded")
	if read("players.online") != `{"count":0}` {
		t.Fatal("unexpected online count or private data")
	}
	const ch = "private-dashboard.events"
	call(t, "POST", "/api/broadcasting/auth", token, object{"socket_id": hello["socket_id"], "channel_name": "private-player.1"}, 403)
	grant := call(t, "POST", "/api/broadcasting/auth", token, object{"socket_id": hello["socket_id"], "channel_name": ch}, 200)
	if ws.WriteJSON(object{"event": "pusher:subscribe", "data": object{"channel": ch, "auth": grant["auth"]}}) != nil {
		t.Fatal("subscribe failed")
	}
	read("pusher_internal:subscription_succeeded")
	call(t, "PUT", "/api/admin/settings/security", token, object{"registration_flow": "email", "require_player_email_verification": true}, 200)
	for {
		var payload struct {
			Event struct {
				Type string `json:"event_type"`
			}
		}
		if json.Unmarshal([]byte(read("admin.event.recorded")), &payload) != nil {
			t.Fatal("invalid broadcast data")
		}
		if payload.Event.Type == "security.settings.updated" {
			break
		}
	}
	for {
		err = reader.QueryRow(ctx, `SELECT count(*)=2 AND bool_and(completed_at IS NOT NULL AND attempts=1) FROM job_outbox j JOIN events e ON e.id=j.source_id WHERE e.event_type='security.settings.updated' AND j.kind IN ('rules','broadcast')`).Scan(&ok)
		if err != nil {
			t.Fatal("outbox unreadable")
		}
		if ok {
			break
		}
		select {
		case <-ctx.Done():
			t.Fatal("outbox unfinished")
		case <-time.After(100 * time.Millisecond):
		}
	}
	// A grant issued before logout must not authorize a new private subscription.
	session := call(t, "POST", "/api/admin/login", "", object{"email": "admin@example.test", "password": os.Getenv("CASINO_ADMIN_PASSWORD")}, 200)["data"].(object)["token"].(string)
	pending := call(t, "POST", "/api/broadcasting/auth", session, object{"socket_id": hello["socket_id"], "channel_name": ch}, 200)
	call(t, "POST", "/api/admin/logout", session, nil, 204)
	call(t, "POST", "/api/broadcasting/auth", session, object{"socket_id": hello["socket_id"], "channel_name": ch}, 401)
	if err := ws.WriteJSON(object{"event": "pusher:subscribe", "data": object{"channel": ch, "auth": pending["auth"]}}); err != nil {
		t.Fatal("subscription write failed")
	}
	ws.SetReadDeadline(time.Now().Add(4 * time.Second))
	if _, _, err := ws.ReadMessage(); err == nil || !websocket.IsCloseError(err, websocket.CloseAbnormalClosure, websocket.CloseNormalClosure, websocket.CloseGoingAway) {
		t.Fatal("revoked session did not close the socket", err)
	}
}

func checkUpload(t *testing.T, token string) {
	t.Helper()
	var b bytes.Buffer
	if png.Encode(&b, image.NewRGBA(image.Rect(0, 0, 1, 1))) != nil {
		t.Fatal("bad test image")
	}
	signed := call(t, "POST", "/api/admin/media/images/presign", token, object{"scope": "branding", "mime_type": "image/png", "size": b.Len()}, 200)["data"].(object)
	path := "/storage/" + signed["path"].(string)
	url := "http://go-api:8080" + path
	for _, status := range []int{200, 409} {
		r, _ := http.NewRequestWithContext(t.Context(), "PUT", url, bytes.NewReader(b.Bytes()))
		r.Header.Set("X-Upload-Token", signed["upload_token"].(string))
		r.Header.Set("Content-Type", "image/png")
		res, err := http.DefaultClient.Do(r)
		if err != nil || res.StatusCode != status {
			t.Fatal("unexpected object write result")
		}
		res.Body.Close()
	}
	call(t, "GET", path, "", nil, 404)
	call(t, "POST", "/api/admin/media/images/complete", token, object{"upload_token": signed["upload_token"]}, 200)
	res, err := http.Get(url)
	if err != nil {
		t.Fatal("cannot read completed image")
	}
	defer res.Body.Close()
	body, err := io.ReadAll(res.Body)
	if err != nil || !bytes.Equal(body, b.Bytes()) {
		t.Fatal("image roundtrip mismatch")
	}
}

func TestRestoredLogin(t *testing.T) {
	isolated(t)
	if os.Getenv("CASINO_CHECK_RESTORED") != "yes" {
		t.Skip("only after restoring into separate databases")
	}
	const origin = "http://go-restored:8080"
	callAt(t, origin, "GET", "/api/public/bootstrap", "", nil, 200)
	callAt(t, origin, "GET", "/api/admin/me", "1|old-installation", nil, 401)
	login := callAt(t, origin, "POST", "/api/admin/login", "", object{"email": "admin@example.test", "password": os.Getenv("CASINO_ADMIN_PASSWORD")}, 200)
	data, _ := login["data"].(object)
	token, _ := data["token"].(string)
	if token == "" {
		t.Fatal("missing restored login token")
	}
	callAt(t, origin, "GET", "/api/admin/me", token, nil, 200)
	callAt(t, origin, "GET", "/ops/jobs", token, nil, 200)
}
