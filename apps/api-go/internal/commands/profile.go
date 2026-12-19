package commands

import (
	"context"
	"errors"
	"net/http"
	"open-casino/api-go/internal/catalogsql"
	"time"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/access"
)

func (s apiService) authenticate(w http.ResponseWriter, r *http.Request) (access.Actor, bool) {
	w.Header().Set("Cache-Control", "private, no-store")
	actor, err := access.Authenticate(s.main, r)
	if errors.Is(err, pgx.ErrNoRows) {
		send(w, 401, fields{"message": "Unauthenticated."})
		return actor, false
	}
	if err != nil {
		fail(w, err)
		return actor, false
	}
	tag, err := s.main.Exec(r.Context(), "UPDATE personal_access_tokens SET last_used_at=now() WHERE id=$1 AND tokenable_id=$2 AND (expires_at IS NULL OR expires_at>now())", actor.TokenID, actor.ID)
	if err != nil {
		fail(w, err)
		return actor, false
	}
	if tag.RowsAffected() != 1 {
		send(w, 401, fields{"message": "Unauthenticated."})
		return actor, false
	}
	return actor, true
}

func (s apiService) adminActor(w http.ResponseWriter, r *http.Request) (access.Actor, bool) {
	actor, ok := s.authenticate(w, r)
	if !ok {
		return actor, false
	}
	if actor.Role != "admin" {
		send(w, 403, fields{"message": "Forbidden. Admin access required."})
		return actor, false
	}
	if !actor.Verified {
		send(w, 403, fields{"message": "Email verification is required."})
		return actor, false
	}
	return actor, true
}

func (s apiService) playerAccess(w http.ResponseWriter, r *http.Request) (access.Actor, bool) {
	actor, ok := s.authenticate(w, r)
	if !ok {
		return actor, false
	}
	geo, err := access.CountryDecision(s.main, r, "country_blocked_")
	if err != nil {
		fail(w, err)
		return actor, false
	}
	if geo["is_allowed"] == false {
		delete(geo, "is_allowed")
		send(w, 451, geo)
		return actor, false
	}
	return actor, true
}

func (s apiService) profile(w http.ResponseWriter, r *http.Request) {
	actor, ok := s.playerAccess(w, r)
	if !ok {
		return
	}
	var payload fields
	err := pgx.BeginFunc(r.Context(), s.main, func(tx pgx.Tx) error {
		rank, err := rankProgress(r.Context(), tx, actor.ID, r.URL.Path == "/api/player/ranks/me")
		if err != nil {
			return err
		}
		if r.URL.Path == "/api/player/ranks/me" {
			payload = rank
			return nil
		}
		user, err := profileUser(r.Context(), tx, actor.ID, rank)
		if err != nil {
			return err
		}
		payload = fields{"user": user}
		return nil
	})
	if err != nil {
		fail(w, err)
		return
	}
	send(w, 200, fields{"data": payload})
}

// RankService creates progress lazily on both GET routes. Lock existing
// progress and re-evaluate the active thresholds inside one transaction.
func rankProgress(ctx context.Context, tx pgx.Tx, user int64, full bool) (fields, error) {
	_, err := tx.Exec(ctx, `INSERT INTO user_rank_progress (user_id,lifetime_xp,rank_assigned_at,created_at,updated_at)
    VALUES($1,0,now(),now(),now()) ON CONFLICT(user_id) DO NOTHING`, user)
	if err != nil {
		return nil, err
	}
	var xp int64
	if err = tx.QueryRow(ctx, "SELECT lifetime_xp FROM user_rank_progress WHERE user_id=$1 FOR UPDATE", user).Scan(&xp); err != nil {
		return nil, err
	}
	rows, err := tx.Query(ctx, catalogsql.RankSelect+` WHERE is_active ORDER BY threshold_xp,id`, catalogsql.FrontendOrigin())
	if err != nil {
		return nil, err
	}
	ranks, err := pgx.CollectRows(rows, pgx.RowToMap)
	if err != nil {
		return nil, err
	}
	var current, next map[string]any
	var threshold int64
	for _, rank := range ranks {
		value := rank["threshold_xp"].(int64)
		if value > xp {
			next = rank
			break
		}
		current = rank
		threshold = value
	}
	var assigned *time.Time
	err = tx.QueryRow(ctx, `UPDATE user_rank_progress SET
    rank_assigned_at=CASE WHEN rank_id IS DISTINCT FROM $2::bigint THEN now() ELSE rank_assigned_at END,
    rank_id=$2::bigint, updated_at=now() WHERE user_id=$1 RETURNING rank_assigned_at`, user, current["id"]).Scan(&assigned)
	if err != nil {
		return nil, err
	}
	data := fields{"lifetime_xp": xp, "rank_assigned_at": nil, "current_rank": nil}
	if assigned != nil {
		data["rank_assigned_at"] = assigned.UTC().Format("2006-01-02T15:04:05.000000Z")
	}
	if !full {
		if current != nil {
			summary := fields{}
			for _, key := range []string{"id", "name", "code", "threshold_xp", "avatar_path"} {
				summary[key] = current[key]
			}
			data["current_rank"] = summary
		}
		return data, nil
	}
	data["current_rank"] = current
	data["next_rank"] = next
	data["ranks"] = ranks
	data["xp_into_rank"] = max(0, xp-threshold)
	data["xp_to_next_rank"] = nil
	data["rank_span_xp"] = nil
	if next != nil {
		data["xp_to_next_rank"] = next["threshold_xp"].(int64) - xp
		data["rank_span_xp"] = next["threshold_xp"].(int64) - threshold
	}
	return data, nil
}

func profileUser(ctx context.Context, tx pgx.Tx, id int64, rank fields) (fields, error) {
	rows, err := tx.Query(ctx, `SELECT id,email,phone,username,role,selected_wallet_id,
      to_char(phone_verified_at,'YYYY-MM-DD"T"HH24:MI:SS.US"Z"') AS phone_verified_at,
      to_char(terms_accepted_at,'YYYY-MM-DD"T"HH24:MI:SS.US"Z"') AS terms_accepted_at,
      to_char(email_verified_at,'YYYY-MM-DD"T"HH24:MI:SS.US"Z"') AS email_verified_at
      FROM users WHERE id=$1`, id)
	if err != nil {
		return nil, err
	}
	user, err := pgx.CollectExactlyOneRow(rows, pgx.RowToMap)
	if err != nil {
		return nil, err
	}
	user["rank"] = rank

	return user, nil
}
