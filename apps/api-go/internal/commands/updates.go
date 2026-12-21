package commands

import (
	"bufio"
	"bytes"
	"encoding/json"
	"fmt"
	"net"
	"net/http"
	"open-casino/api-go/internal/version"
	"regexp"
	"strconv"
	"strings"
	"time"
	"unicode/utf8"

	"golang.org/x/crypto/bcrypt"
)

var (
	releaseID  = regexp.MustCompile(`^[a-f0-9]{64}$`)
	updatePlan = regexp.MustCompile(`^[a-f0-9]{48}$`)
)

func versionCmp(a, b string) (int, bool) {
	if !version.Pattern.MatchString(a) || !version.Pattern.MatchString(b) {
		return 0, false
	}
	if version.Newer(a, b) {
		return 1, true
	}
	if version.Newer(b, a) {
		return -1, true
	}
	return 0, true
}
func updatePreview(current string, owner, enabled bool, state fields) fields {
	preview := fields{"current": current, "owner": owner, "available": false, "compatible": false, "plan": nil, "release": nil, "history": []any{}}
	channel, _ := state["channel"].(string)
	preview["can_change_channel"] = owner && state["current"] == current && version.ValidChannel(channel)
	if !version.ValidChannel(channel) {
		channel = version.Stable
	}
	preview["channel"] = channel
	for _, k := range []string{"phase", "checked_at", "error", "migrations", "scheduled_at"} {
		preview[k] = state[k]
	}
	if preview["phase"] == nil {
		preview["phase"] = "offline"
		if !enabled {
			preview["phase"] = "disabled"
		}
	}
	if state["history"] != nil {
		preview["history"] = state["history"]
	}
	if owner && state["current"] == current {
		preview["plan"] = state["plan"]
	}
	if release, ok := state["release"].(map[string]any); ok && len(release) > 0 {
		visible := fields{}
		for _, k := range []string{"version", "verified", "id", "notes", "minimum"} {
			if value, present := release[k]; present {
				visible[k] = value
			}
		}
		preview["release"] = visible
		tag, _ := release["version"].(string)
		minimum, _ := release["minimum"].(string)
		newer, valid := versionCmp(tag, current)
		meets, known := versionCmp(current, minimum)
		available := valid && version.Allowed(channel, tag) && newer > 0
		preview["available"] = available
		preview["compatible"] = available && known && meets >= 0 && release["verified"] == true && release["compatible"] == true
	}
	return preview
}

// The API forwards only authorized intents. No Docker or signing credentials.
func sendIntent(cmd fields) (map[string]any, int) {
	raw, err := json.Marshal(cmd)
	if err != nil {
		return nil, 400
	}
	conn, err := net.DialTimeout("unix", "/run/casino/update.sock", time.Second)
	if err != nil {
		return nil, 503
	}
	defer conn.Close()
	conn.SetDeadline(time.Now().Add(4 * time.Second))
	req, _ := http.NewRequest("POST", "http://localhost/", bytes.NewReader(raw))
	if req.Write(conn) != nil {
		return nil, 503
	}
	res, err := http.ReadResponse(bufio.NewReader(conn), req)
	if err != nil {
		return nil, 503
	}
	defer res.Body.Close()
	if res.StatusCode == 409 {
		return nil, 409
	}
	var data map[string]any
	if res.StatusCode != 200 || json.NewDecoder(res.Body).Decode(&data) != nil {
		return nil, 503
	}
	return data, 200
}
func (s apiService) updateStatus(w http.ResponseWriter, r *http.Request) {
	action := r.PathValue("action")
	switch action {
	case "":
		action = "status"
	case "check", "prepare", "install", "cancel", "set_channel":
	default:
		w.WriteHeader(404)
		return
	}
	actor, ok := s.adminActor(w, r)
	if !ok {
		return
	}
	read := action == "status"
	if read {
		if !s.allowRequest(w, r, actor.ID, "updates-read", 90) {
			return
		}
	} else if !s.allowRequest(w, r, actor.ID, "updates-write", 5) {
		return
	}
	current := s.runtime.Version
	ctx := r.Context()
	id, err := strconv.ParseInt(s.runtime.UpdateOwner, 10, 64)
	enabled := err == nil && id > 0
	owner := enabled && actor.ID == id
	var state map[string]any
	command := fields{"action": action, "actor": actor.ID, "current": current}
	if !read {
		if !owner {
			send(w, 403, fields{"message": ""})
			return
		}
		if action != "check" {
			input, ok := catalogInput(w, r)
			if !ok {
				return
			}
			if action == "set_channel" {
				channel, _ := input["channel"].(string)
				if !version.ValidChannel(channel) {
					invalid(w, "channel", "Choose stable or preview.")
					return
				}
				command["channel"] = channel
			} else if action == "prepare" {
				id, ok := updateIdentifier(w, input, "id", releaseID)
				if !ok {
					return
				}
				command["id"] = id
			} else {
				password, isString := input["password"].(string)
				switch {
				case input["password"] == nil || isString && password == "":
					invalid(w, "password", "The password field is required.")
					return
				case !isString:
					invalid(w, "password", "The password field must be a string.")
					return
				case utf8.RuneCountInString(password) > 255:
					invalid(w, "password", "The password field must not be greater than 255 characters.")
					return
				}
				var hash *string
				if err := s.main.QueryRow(ctx, "SELECT password FROM users WHERE id=$1 AND role='admin'", actor.ID).Scan(&hash); err != nil {
					fail(w, err)
					return
				}
				if hash == nil || bcrypt.CompareHashAndPassword([]byte(*hash), []byte(password)) != nil {
					invalid(w, "password", "The password is incorrect.")
					return
				}
				if action == "install" {
					plan, ok := updateIdentifier(w, input, "plan", updatePlan)
					if !ok {
						return
					}
					command["plan"] = plan
					if at, exists := input["at"]; exists {
						if at != nil {
							if _, err := strconv.ParseInt(fmt.Sprint(at), 10, 64); err != nil {
								invalid(w, "at", "The at field must be an integer.")
								return
							}
						}
						if at != nil {
							command["at"], _ = strconv.ParseInt(fmt.Sprint(at), 10, 64)
						}
					}
				}
			}
		}
	}
	if enabled {
		var code int
		state, code = sendIntent(command)
		if code != 200 && !read {
			send(w, code, fields{"message": "Update request unavailable or expired."})
			return
		}
	}
	status := 200
	if !read {
		if len(state) == 0 {
			send(w, 503, fields{"message": "The updater is unavailable. Check status before retrying."})
			return
		}
		status = 202
	}
	send(w, status, fields{"data": updatePreview(current, owner, enabled, state)})
}

func updateIdentifier(w http.ResponseWriter, input fields, key string, pattern *regexp.Regexp) (string, bool) {
	value, isString := input[key].(string)
	value = strings.TrimSpace(value)
	switch {
	case input[key] == nil || isString && value == "":
		invalid(w, key, "The "+key+" field is required.")
	case !isString:
		invalid(w, key, "The "+key+" field must be a string.")
	case !pattern.MatchString(value):
		invalid(w, key, "The "+key+" field format is invalid.")
	default:
		return value, true
	}
	return "", false
}
