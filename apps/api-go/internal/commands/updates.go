package commands

import (
	"encoding/json"
	"fmt"
	"net/http"
	"regexp"
	"strconv"
	"strings"
	"unicode/utf8"

	"golang.org/x/crypto/bcrypt"
)

var (
	releaseID     = regexp.MustCompile(`^[a-f0-9]{64}$`)
	updatePlan    = regexp.MustCompile(`^[a-f0-9]{48}$`)
	stableVersion = regexp.MustCompile(`^v[0-9]+\.[0-9]+\.[0-9]+$`)
)

// Compare stable, three-part versions by component, including v0.10 vs
// v0.2. Unknown version formats cannot authorize a compatible upgrade.
func versionCmp(a, b string) (int, bool) {
	if !stableVersion.MatchString(a) || !stableVersion.MatchString(b) {
		return 0, false
	}
	x, y := strings.Split(a[1:], "."), strings.Split(b[1:], ".")
	for i := range x {
		l, r := strings.TrimLeft(x[i], "0"), strings.TrimLeft(y[i], "0")
		if len(l) != len(r) {
			return len(l) - len(r), true
		}
		if l != r {
			return strings.Compare(l, r), true
		}
	}
	return 0, true
}

func updatePreview(current string, owner, enabled bool, state fields) fields {
	preview := fields{"current": current, "owner": owner, "available": false, "compatible": false, "plan": nil, "release": nil, "history": []any{}}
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
		version, _ := release["version"].(string)
		minimum, _ := release["minimum"].(string)
		newer, valid := versionCmp(version, current)
		meets, known := versionCmp(current, minimum)
		available := valid && newer > 0
		preview["available"] = available
		preview["compatible"] = available && known && meets >= 0 && release["verified"] == true && release["compatible"] == true
	}
	return preview
}

// No socket, installer, release download or signing capability exists in
// this command. Only the test table can accept a whitelisted update intent.
func (s pilot) updateStatus(w http.ResponseWriter, r *http.Request) {
	action := r.PathValue("action")
	switch action {
	case "":
		action = "status"
	case "check", "prepare", "install", "cancel":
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
	if s.runtime != nil {
		if !read {
			send(w, 403, fields{"message": ""})
			return
		}
		send(w, 200, fields{"data": updatePreview(s.runtime.Version, false, false, nil)})
		return
	}
	var current string
	var owner, enabled bool
	var state map[string]any
	ctx := r.Context()
	err := s.main.QueryRow(ctx, `SELECT current_version,coalesce(owner_id=$1,false),managed AND NOT demo,state FROM contract_update_agent`, actor.ID).Scan(&current, &owner, &enabled, &state)
	if err != nil {
		fail(w, err)
		return
	}
	if !enabled {
		owner = false
		state = nil
	}
	command := fields{"action": action, "actor": actor.ID, "current": current}
	if !read {
		if !enabled || !owner && action != "check" {
			send(w, 403, fields{"message": ""})
			return
		}
		if action != "check" {
			input, ok := catalogInput(w, r)
			if !ok {
				return
			}
			if action == "prepare" {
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
						command["at"] = at
					}
				}
			}
		}
	}
	if enabled {
		raw, err := json.Marshal(command)
		if err != nil {
			fail(w, err)
			return
		}
		if _, err = s.main.Exec(ctx, "INSERT INTO contract_update_commands(payload) VALUES($1::json)", string(raw)); err != nil {
			fail(w, err)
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
