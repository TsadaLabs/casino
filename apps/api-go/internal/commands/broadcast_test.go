package commands

import (
	"net/http/httptest"
	"strings"
	"testing"

	"open-casino/api-go/internal/access"
)

func TestBroadcastRequestRejectsAmbiguousFormAndInvalidSocket(t *testing.T) {
	for _, tc := range []struct{ kind, body string }{
		{"application/x-www-form-urlencoded", "socket_id=1.2&socket_id=3.4&channel_name=private-player.1"},
		{"application/x-www-form-urlencoded", "socket_id=1.2&channel_name=private-player.1&channel_name=private-admin.1"},
		{"application/json", `{"socket_id":"1.2","channel_name":"private-player.1"}{}`},
		{"application/json", `{"socket_id":"1x2","channel_name":"private-player.1"}`},
		{"text/plain", `{"socket_id":"1.2","channel_name":"private-player.1"}`},
	} {
		r := httptest.NewRequest("POST", "/api/broadcasting/auth?socket_id=1.2&channel_name=private-player.1", strings.NewReader(tc.body))
		r.Header.Set("Content-Type", tc.kind)
		socket, channel := privateRequest(httptest.NewRecorder(), r)
		if socketID.MatchString(socket) && AllowsPrivateChannel(access.Actor{ID: 1, Role: "player"}, channel) {
			t.Error("accepted invalid request", tc.kind)
		}
	}
}
