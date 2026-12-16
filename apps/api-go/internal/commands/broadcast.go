package commands

import (
	"crypto/hmac"
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"mime"
	"net/http"
	"regexp"
	"strconv"

	"open-casino/api-go/internal/access"
)

var socketID = regexp.MustCompile(`^[0-9]+\.[0-9]+$`)

func AllowsPrivateChannel(actor access.Actor, channel string) bool {
	own := strconv.FormatInt(actor.ID, 10)
	switch channel {
	case "private-admin." + own, "private-dashboard.events":
		return actor.Role == "admin"
	case "private-player." + own:
		return actor.Role == "player"
	case "private-App.Models.User." + own:
		return true
	default:
		return false
	}
}

func privateRequest(w http.ResponseWriter, r *http.Request) (socket, channel string) {
	kind, _, _ := mime.ParseMediaType(r.Header.Get("Content-Type"))
	switch kind {
	case "application/x-www-form-urlencoded":
		r.Body = http.MaxBytesReader(w, r.Body, 16384)
		if r.ParseForm() == nil && len(r.PostForm["socket_id"]) == 1 && len(r.PostForm["channel_name"]) == 1 {
			return r.PostForm.Get("socket_id"), r.PostForm.Get("channel_name")
		}
	case "application/json":
		var body struct {
			Socket  string `json:"socket_id"`
			Channel string `json:"channel_name"`
		}
		if raw, err := readJSON(w, r); err == nil && json.Unmarshal(raw, &body) == nil {
			return body.Socket, body.Channel
		}
	}
	return "", ""
}

// The public test vector is valid only for the synthetic PHP comparison.
// There are no Reverb credentials or live WebSocket connections in this pilot.
func (s pilot) authorizePrivateChannel(w http.ResponseWriter, r *http.Request) {
	actor, ok := s.authenticate(w, r)
	if !ok {
		return
	}
	socket, channel := privateRequest(w, r)
	if (s.runtime != nil && actor.Role == "admin" && !actor.Verified) || !socketID.MatchString(socket) || !AllowsPrivateChannel(actor, channel) {
		send(w, 403, fields{"message": ""})
		return
	}
	if s.runtime != nil {
		auth, err := s.runtime.Authorize(r.Context(), actor, socket, channel)
		if err != nil {
			send(w, 403, fields{"message": ""})
			return
		}
		send(w, 200, fields{"auth": auth})
		return
	}
	fixture := sha256.Sum256([]byte("/api/broadcasting/auth"))
	mac := hmac.New(sha256.New, []byte(hex.EncodeToString(fixture[:])))
	mac.Write([]byte(socket + ":" + channel))
	send(w, 200, fields{"auth": "fixture:" + hex.EncodeToString(mac.Sum(nil))})
}
