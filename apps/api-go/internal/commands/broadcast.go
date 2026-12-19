package commands

import (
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
	case "private-admin." + own, "private-dashboard.events", "private-dashboard.presence":
		return actor.Role == "admin"
	case "private-player." + own, "private-player.presence":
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

func (s apiService) authorizePrivateChannel(w http.ResponseWriter, r *http.Request) {
	actor, ok := s.authenticate(w, r)
	if !ok {
		return
	}
	socket, channel := privateRequest(w, r)
	if (actor.Role == "admin" && !actor.Verified) || !socketID.MatchString(socket) || !AllowsPrivateChannel(actor, channel) {
		send(w, 403, fields{"message": ""})
		return
	}
	if s.runtime.Authorize == nil {
		send(w, 403, fields{"message": ""})
		return
	}
	auth, err := s.runtime.Authorize(r.Context(), actor, socket, channel)
	if err != nil {
		send(w, 403, fields{"message": ""})
		return
	}
	send(w, 200, fields{"auth": auth})
}
