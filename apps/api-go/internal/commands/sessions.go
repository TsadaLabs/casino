package commands

import (
	"net/http"
	"strconv"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/access"
)

// Login sessions are separate from the player's game launch sessions.
func (s apiService) registerSessions(mux *routeMux) {
	for _, role := range []string{"admin", "player"} {
		prefix := "/api/" + role
		handle := func(fn func(http.ResponseWriter, *http.Request, access.Actor)) http.HandlerFunc {
			return func(w http.ResponseWriter, r *http.Request) {
				auth := s.playerAccess
				if role == "admin" {
					auth = s.adminActor
				}
				actor, ok := auth(w, r)
				if !ok {
					return
				}
				if actor.Role != role {
					send(w, http.StatusForbidden, fields{"message": "Forbidden."})
					return
				}
				fn(w, r, actor)
			}
		}
		mux.HandleFunc("GET "+prefix+"/auth/sessions", handle(s.listSessions))
		mux.HandleFunc("DELETE "+prefix+"/auth/sessions/{session}", handle(s.revokeSession))
		mux.HandleFunc("POST "+prefix+"/logout", handle(s.revokeSession))
	}
}

func (s apiService) listSessions(w http.ResponseWriter, r *http.Request, actor access.Actor) {
	rows, err := s.main.Query(r.Context(), `SELECT id::text AS id, device_name, created_at, last_used_at, expires_at,
 id=$2 AS "current" FROM access_tokens WHERE user_id=$1 AND expires_at>now()
 ORDER BY (id=$2) DESC, id DESC`, actor.ID, actor.TokenID)
	if err != nil {
		fail(w, err)
		return
	}
	sessions, err := pgx.CollectRows(rows, pgx.RowToMap)
	if err != nil {
		fail(w, err)
		return
	}
	send(w, http.StatusOK, fields{"data": sessions})
}

func (s apiService) revokeSession(w http.ResponseWriter, r *http.Request, actor access.Actor) {
	target := r.PathValue("session")
	if target == "others" {
		_, err := s.main.Exec(r.Context(), "DELETE FROM access_tokens WHERE user_id=$1 AND id<>$2", actor.ID, actor.TokenID)
		if err != nil {
			fail(w, err)
			return
		}
	} else {
		id := actor.TokenID
		if r.Method == http.MethodDelete {
			var err error
			id, err = strconv.ParseInt(target, 10, 64)
			if err != nil || id <= 0 || strconv.FormatInt(id, 10) != target {
				send(w, http.StatusNotFound, fields{"message": "Session not found."})
				return
			}
			if id == actor.TokenID {
				invalid(w, "session", "Use logout to end the current session.")
				return
			}
		}
		tag, err := s.main.Exec(r.Context(), "DELETE FROM access_tokens WHERE user_id=$1 AND id=$2 AND expires_at>now()", actor.ID, id)
		if err != nil {
			fail(w, err)
			return
		}
		if tag.RowsAffected() != 1 {
			send(w, http.StatusNotFound, fields{"message": "Session not found."})
			return
		}
	}
	w.WriteHeader(http.StatusNoContent)
}
