package commands

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"net/http"
	"regexp"
	"strconv"
	"strings"
	"unicode/utf8"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/catalogsql"
)

func (s apiService) registerTags(mux *routeMux) {
	for _, path := range []string{"POST /api/admin/tags", "DELETE /api/admin/tags/{tag}", "POST /api/admin/players/{player}/tags", "DELETE /api/admin/players/{player}/tags/{tag}"} {
		mux.HandleFunc(path, s.editTag)
	}
}

func (s apiService) editTag(w http.ResponseWriter, r *http.Request) {
	actor, ok := s.adminActor(w, r)
	if !ok {
		return
	}
	var in fields
	if r.Method == "POST" {
		in, ok = catalogInput(w, r)
		if !ok {
			return
		}
	}
	ctx := r.Context()
	var response fields
	status := 200
	err := pgx.BeginFunc(ctx, s.main, func(tx pgx.Tx) error {
		var err error
		switch {
		case r.PathValue("player") != "":
			response, err = changeAssignment(ctx, tx, actor.ID, r.PathValue("player"), r.PathValue("tag"), in)
		case r.Method == "POST":
			response, status, err = upsertTag(ctx, tx, in)
		default:
			response, err = deleteTag(ctx, tx, r.PathValue("tag"))
		}
		return err
	})
	var rejection *catalogError
	if errors.As(err, &rejection) {
		send(w, rejection.status, rejection.body)
		return
	}
	if err != nil {
		fail(w, err)
		return
	}
	send(w, status, response)
}

var tagCode = regexp.MustCompile("^[a-z0-9_]+$")

func textField(in fields, key string, max int, required bool) (string, error) {
	label := strings.ReplaceAll(key, "_", " ")
	text, ok := in[key].(string)
	text = strings.TrimSpace(text)
	if !ok && in[key] != nil {
		return "", validationError(key, "The "+label+" field must be a string.")
	}
	if required && text == "" {
		return "", validationError(key, "The "+label+" field is required.")
	}
	if max > 0 && utf8.RuneCountInString(text) > max {
		return "", validationError(key, fmt.Sprintf("The %s field must not be greater than %d characters.", label, max))
	}
	return text, nil
}

func activeFlag(v any) (bool, error) {
	switch v {
	case nil, "", true, "1", json.Number("1"):
		return true, nil
	case false, "0", json.Number("0"):
		return false, nil
	}
	return false, validationError("is_active", "The is active field must be true or false.")
}

func upsertTag(ctx context.Context, tx pgx.Tx, in fields) (fields, int, error) {
	code, err := textField(in, "code", 191, true)
	if err != nil {
		return nil, 0, err
	}
	if !tagCode.MatchString(code) {
		return nil, 0, validationError("code", "The code field format is invalid.")
	}
	name, err := textField(in, "name", 191, true)
	if err != nil {
		return nil, 0, err
	}
	desc, err := textField(in, "description", 0, false)
	if err != nil {
		return nil, 0, err
	}
	active, err := activeFlag(in["is_active"])
	if err != nil {
		return nil, 0, err
	}
	// Serialize this code before deciding whether to create, update or restore.
	if _, err = tx.Exec(ctx, "SELECT pg_advisory_xact_lock(hashtextextended($1,0))", "tag:"+code); err != nil {
		return nil, 0, err
	}
	var id int64
	err = tx.QueryRow(ctx, "SELECT id FROM tags WHERE code=$1 FOR UPDATE", code).Scan(&id)
	created := errors.Is(err, pgx.ErrNoRows)
	status, message := 200, "Tag upserted."
	if created {
		status, message = 201, "Tag created."
		err = tx.QueryRow(ctx, `INSERT INTO tags(code,name,description,is_active,created_at,updated_at)
      VALUES($1,$2,nullif($3,''),$4,now(),now()) RETURNING id`, code, name, desc, active).Scan(&id)
	} else if err == nil {
		_, err = tx.Exec(ctx, "UPDATE tags SET name=$2,description=nullif($3,''),is_active=$4,deleted_at=NULL,updated_at=now() WHERE id=$1", id, name, desc, active)
	}
	if err != nil {
		return nil, 0, err
	}
	data, err := readResource(ctx, tx, catalogsql.TagSelect+" AND x.id=$1", id)
	return fields{"data": data, "message": message, "meta": fields{"created": created}}, status, err
}

func readResource(ctx context.Context, tx pgx.Tx, query string, id int64) (map[string]any, error) {
	rows, err := tx.Query(ctx, query, id)
	if err != nil {
		return nil, err
	}
	return pgx.CollectExactlyOneRow(rows, pgx.RowToMap)
}

func deleteTag(ctx context.Context, tx pgx.Tx, raw string) (fields, error) {
	id, err := strconv.ParseInt(raw, 10, 64)
	if err != nil {
		return nil, missingRow("Tag", raw)
	}
	err = tx.QueryRow(ctx, "SELECT id FROM tags WHERE id=$1 AND deleted_at IS NULL FOR UPDATE", id).Scan(&id)
	if errors.Is(err, pgx.ErrNoRows) {
		return nil, missingRow("Tag", raw)
	}
	if err != nil {
		return nil, err
	}
	var assigned, used bool
	if err = tx.QueryRow(ctx, `SELECT EXISTS(SELECT 1 FROM user_tags WHERE tag_id=$1 AND removed_at IS NULL),
 EXISTS(SELECT 1 FROM rule_tag_outcomes WHERE tag_id=$1 AND is_active)`, id).Scan(&assigned, &used); err != nil {
		return nil, err
	}
	if assigned {
		return nil, &catalogError{422, fields{"message": "Cannot delete tag with active assignments.", "error_code": "tags.delete.active_assignments"}}
	}
	if used {
		return nil, &catalogError{422, fields{"message": "Cannot delete tag used by active rule outcomes.", "error_code": "tags.delete.active_outcomes"}}
	}
	_, err = tx.Exec(ctx, "UPDATE tags SET deleted_at=now(),updated_at=now() WHERE id=$1", id)
	return fields{"message": "Tag deleted.", "meta": fields{"deleted": true}}, err
}

func changeAssignment(ctx context.Context, tx pgx.Tx, admin int64, raw, remove string, in fields) (fields, error) {
	player, err := strconv.ParseInt(raw, 10, 64)
	if err != nil {
		return nil, missingRow("User", raw)
	}
	var role string
	err = tx.QueryRow(ctx, "SELECT role FROM users WHERE id=$1 FOR SHARE", player).Scan(&role)
	if errors.Is(err, pgx.ErrNoRows) {
		return nil, missingRow("User", raw)
	}
	if err != nil {
		return nil, err
	}
	if role != "player" {
		return nil, &catalogError{404, fields{"message": ""}}
	}
	value := remove
	if remove == "" {
		if in["tag_id"] == nil || in["tag_id"] == "" {
			return nil, validationError("tag_id", "The tag id field is required.")
		}
		value = fmt.Sprint(in["tag_id"])
	}
	tag, err := strconv.ParseInt(value, 10, 64)
	if err != nil {
		if remove != "" {
			return nil, missingRow("Tag", value)
		}
		return nil, validationError("tag_id", "The tag id field must be an integer.")
	}
	var active, deleted bool
	err = tx.QueryRow(ctx, "SELECT is_active,deleted_at IS NOT NULL FROM tags WHERE id=$1 FOR UPDATE", tag).Scan(&active, &deleted)
	if errors.Is(err, pgx.ErrNoRows) {
		if remove != "" {
			return nil, missingRow("Tag", value)
		}
		return nil, validationError("tag_id", "The selected tag id is invalid.")
	}
	if err != nil {
		return nil, err
	}
	if remove != "" && deleted {
		return nil, missingRow("Tag", value)
	}
	if remove == "" && (!active || deleted) {
		return nil, &catalogError{422, fields{"message": "Tag is not active or does not exist.", "error_code": "tags.assign.invalid_tag"}}
	}
	operation, query := "assign", catalogsql.AssignedTag
	if remove != "" {
		operation, query = "remove", catalogsql.RemovedTag
	}
	change, err := applyAssignment(ctx, tx, player, tag, operation, admin, nil)
	if err != nil {
		return nil, err
	}
	var data map[string]any
	if change.ID != nil {
		data, err = readResource(ctx, tx, query+" WHERE x.id=$1", *change.ID)
	}
	message := map[string]string{"assigned": "Tag assigned.", "already_assigned": "Tag already assigned.", "removed": "Tag removed.", "not_assigned": "Tag is not assigned."}[change.Reason]
	return fields{"data": data, "meta": fields{"applied": change.Applied, "reason": change.Reason}, "message": message}, err
}

type assignmentChange struct {
	ID      *int64
	Applied bool
	Reason  string
}

// Both callers hold the tag row lock. Check before inserting so a replay
// does not advance the sequence. Keep the unique index as the final guard.
func applyAssignment(ctx context.Context, tx pgx.Tx, user, tag int64, operation string, sourceID int64, execution *int64) (assignmentChange, error) {
	source := "manual"
	if execution != nil {
		source = "rule"
	}
	var id int64
	var err error
	var reason string
	switch operation {
	case "assign":
		reason = "assigned"
		err = tx.QueryRow(ctx, `INSERT INTO user_tags(user_id,tag_id,source_type,source_id,rule_execution_id,assigned_at,created_at,updated_at)
    SELECT $1,$2,$3,$4,$5,now(),now(),now()
    WHERE NOT EXISTS(SELECT 1 FROM user_tags WHERE user_id=$1 AND tag_id=$2 AND removed_at IS NULL)
    ON CONFLICT (user_id,tag_id) WHERE removed_at IS NULL DO NOTHING RETURNING id`, user, tag, source, sourceID, execution).Scan(&id)
		if errors.Is(err, pgx.ErrNoRows) {
			err = tx.QueryRow(ctx, "SELECT id FROM user_tags WHERE user_id=$1 AND tag_id=$2 AND removed_at IS NULL", user, tag).Scan(&id)
			return assignmentChange{ID: &id, Reason: "already_assigned"}, err
		}
	case "remove":
		reason = "removed"
		err = tx.QueryRow(ctx, `UPDATE user_tags SET removed_at=now(),removed_source_type=$3,removed_source_id=$4,
    removed_rule_execution_id=$5,updated_at=now() WHERE user_id=$1 AND tag_id=$2 AND removed_at IS NULL RETURNING id`, user, tag, source, sourceID, execution).Scan(&id)
		if errors.Is(err, pgx.ErrNoRows) {
			return assignmentChange{Reason: "not_assigned"}, nil
		}
	default:
		return assignmentChange{}, &catalogError{409, fields{"message": "Unsupported tag operation."}}
	}
	if err != nil {
		return assignmentChange{}, err
	}
	return assignmentChange{ID: &id, Reason: reason, Applied: true}, nil
}
