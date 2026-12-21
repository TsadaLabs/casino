package main

import (
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"os"
	"strings"
	"testing"
	"time"
)

type testTransport func(*http.Request) (*http.Response, error)

func (f testTransport) RoundTrip(r *http.Request) (*http.Response, error) { return f(r) }

func mockReleases(t *testing.T, h http.HandlerFunc) {
	t.Helper()
	prev := client.Transport
	client.Transport = testTransport(func(req *http.Request) (*http.Response, error) {
		w := httptest.NewRecorder()
		h(w, req)
		return w.Result(), nil
	})
	t.Cleanup(func() { client.Transport = prev })
}

func TestChannelSelection(t *testing.T) {
	mockReleases(t, func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path == "/repos/TsadaLabs/casino/releases/latest" {
			json.NewEncoder(w).Encode(githubRelease{Tag: "v0.2.2"})
			return
		}
		if r.URL.Query().Get("page") == "1" {
			rows := make([]githubRelease, 50)
			rows[0] = githubRelease{Tag: "v0.3.0-rc.9", Prerelease: true}
			rows[1] = githubRelease{Tag: "v0.4.0", Draft: true}
			rows[2] = githubRelease{Tag: "v9.0.0-beta.1", Prerelease: true}
			rows[3] = githubRelease{Tag: "v0.3.0", Prerelease: true}
			rows[4] = githubRelease{Tag: "v0.2.2"}
			json.NewEncoder(w).Encode(rows)
			return
		}
		json.NewEncoder(w).Encode([]githubRelease{{Tag: "v0.3.0-rc.10", Prerelease: true}})
	})
	for channel, want := range map[string]string{"stable": "v0.2.2", "preview": "v0.3.0-rc.10"} {
		if got, err := channelLatest(channel); err != nil || got != want {
			t.Fatalf("%s got %s: %v", channel, got, err)
		}
	}
}

func TestAgentChannelChange(t *testing.T) {
	o, _ := testOperator(t)
	o.current = candidate(t)
	if channel, err := o.updateChannel(); channel != "stable" || err != nil {
		t.Fatal("missing default")
	}
	a := agent{owner: 1, op: o, phase: "ready", channel: "stable", target: o.current, plan: "old"}
	i := intent{Current: first, Actor: 1, Action: "set_channel", Channel: "preview"}
	for _, phase := range []string{"checking", "preparing", "scheduled", "draining", "recovery"} {
		a.phase = phase
		if a.submit(i) {
			t.Fatal(phase)
		}
	}
	a.phase = "ready"
	for _, bad := range []intent{
		{Current: first, Actor: 2, Action: "set_channel", Channel: "preview"},
		{Current: first, Actor: 1, Action: "set_channel", Channel: "nightly"},
		{Current: "v0.2.2", Actor: 1, Action: "set_channel", Channel: "preview"},
	} {
		if a.submit(bad) {
			t.Fatal("accepted invalid command")
		}
	}
	if a.plan != "old" {
		t.Fatal("lost ready plan")
	}
	mockReleases(t, func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path == "/repos/TsadaLabs/casino/releases" {
			json.NewEncoder(w).Encode([]githubRelease{{Tag: "v0.3.0-rc.3", Prerelease: true}, {Tag: "v0.3.0"}})
			return
		}
		if !strings.Contains(r.URL.Path, "/download/v0.3.0/") {
			t.Error("expected final release")
		}
		w.Write([]byte("invalid signature"))
	})
	w := httptest.NewRecorder()
	a.ServeHTTP(w, httptest.NewRequest("POST", "/", strings.NewReader(`{"actor":1,"current":"v0.3.0-rc.1","action":"set_channel","channel":"preview"}`)))
	var state map[string]any
	if w.Code != 200 || json.Unmarshal(w.Body.Bytes(), &state) != nil || state["plan"] != nil || state["release"] != nil || state["phase"] != "checking" || state["channel"] != "preview" {
		t.Fatal(w.Body.String())
	}
	for deadline := time.Now().Add(3 * time.Second); ; {
		a.mu.Lock()
		phase := a.phase
		a.mu.Unlock()
		if phase != "checking" {
			break
		}
		if time.Now().After(deadline) {
			t.Fatal("check timed out")
		}
		time.Sleep(time.Millisecond)
	}
	if a.message == "" || a.target.Version != "" || a.plan != "" || a.submit(intent{Current: first, Actor: 1, Action: "install", Plan: "old"}) {
		t.Fatal("unverified release or stale plan")
	}
	if channel, err := o.updateChannel(); err != nil || channel != "preview" {
		t.Fatal("channel not persisted")
	}
	if err := os.WriteFile(o.path("update-channel"), []byte("unexpected"), 0600); err != nil {
		t.Fatal(err)
	}
	if _, err := o.updateChannel(); err == nil {
		t.Fatal("accepted unknown channel")
	}
}
