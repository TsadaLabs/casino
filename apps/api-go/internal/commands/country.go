package commands

import (
	"encoding/json"
	"errors"
	"net/http"
	"strconv"
	"strings"

	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgconn"
)

const countryFields = "id,code,name,phone_code,is_restricted,is_enabled,sort_order"

func (s apiService) country(w http.ResponseWriter, r *http.Request) {
	if _, ok := s.adminActor(w, r); !ok {
		return
	}
	ctx := r.Context()
	rawID := r.PathValue("country")
	missing := func() { send(w, 404, fields{"message": `No query results for model [App\Models\Country] ` + rawID}) }
	create := r.Method == "POST"
	var id int64
	if !create {
		var err error
		id, err = strconv.ParseInt(rawID, 10, 64)
		if err != nil {
			missing()
			return
		}
		if r.Method == "DELETE" {
			result, err := s.main.Exec(ctx, "DELETE FROM countries WHERE id=$1", id)
			if err != nil {
				fail(w, err)
				return
			}
			if result.RowsAffected() == 0 {
				missing()
				return
			}
			w.WriteHeader(http.StatusNoContent)
			return
		}
		var found bool
		if err := s.main.QueryRow(ctx, "SELECT EXISTS(SELECT 1 FROM countries WHERE id=$1)", id).Scan(&found); err != nil {
			fail(w, err)
			return
		}
		if !found {
			missing()
			return
		}
	}
	raw, err := readJSON(w, r)
	input := fields{}
	// PHP's JSON test helper encodes an empty set of fields as [].
	if err != nil || (string(raw) != "[]" && json.Unmarshal(raw, &input) != nil) || input == nil {
		send(w, 422, fields{"message": "Invalid request."})
		return
	}
	patch, ok := countryInput(w, input, create)
	if !ok {
		return
	}
	var sql string
	var args []any
	if create {
		sql = `INSERT INTO countries(code,name,phone_code,is_restricted,is_enabled,sort_order,created_at,updated_at)
  VALUES($1,$2,$3,coalesce($4::boolean,false),coalesce($5::boolean,true),coalesce($6::integer,0),now(),now())`
		args = []any{patch["code"], patch["name"], patch["phone_code"], patch["is_restricted"], patch["is_enabled"], patch["sort_order"]}
	} else {
		args = []any{id}
		assignments := []string{"updated_at=now()"}
		// Only constants from the resource schema can become SQL identifiers.
		for _, key := range []string{"code", "name", "phone_code", "is_restricted", "is_enabled", "sort_order"} {
			if value, present := patch[key]; present {
				args = append(args, value)
				assignments = append(assignments, key+"=$"+strconv.Itoa(len(args)))
			}
		}
		sql = "UPDATE countries SET " + strings.Join(assignments, ",") + " WHERE id=$1"
	}
	rows, err := s.main.Query(ctx, sql+" RETURNING "+countryFields, args...)
	var result map[string]any
	if err == nil {
		result, err = pgx.CollectExactlyOneRow(rows, pgx.RowToMap)
	}
	var pgErr *pgconn.PgError
	switch {
	case errors.Is(err, pgx.ErrNoRows):
		missing()
	case errors.As(err, &pgErr) && pgErr.Code == "23505":
		invalid(w, "code", "The code has already been taken.")
	case err != nil:
		fail(w, err)
	case create:
		send(w, 201, fields{"data": result})
	default:
		send(w, 200, fields{"data": result})
	}
}
