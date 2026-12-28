package commands

import (
	"encoding/json"
	"errors"
	"fmt"
	"net/http"
	"strconv"
	"strings"

	"github.com/jackc/pgx/v5"
)

// These two resources share the same single-enabled-default lifecycle.
// SQL identifiers come exclusively from these static descriptors.
type defaultResource struct {
	table, model    string
	kind            referenceKind
	columns, unique []string
}

var languages = defaultResource{"languages", "Language", languageKind,
	[]string{"code", "name", "native_name", "locale", "is_default", "is_enabled", "sort_order"}, []string{"code", "locale"}}
var currencies = defaultResource{"currencies", "Currency", currencyKind,
	[]string{"code", "name", "symbol", "precision", "is_default", "is_enabled", "sort_order"}, []string{"code"}}

func (s apiService) saveDefaultResource(w http.ResponseWriter, r *http.Request, resource defaultResource) {
	if _, ok := s.adminActor(w, r); !ok {
		return
	}
	ctx := r.Context()
	create := r.Method == "POST"
	rawID := r.PathValue("id")
	noun := string(resource.kind)
	table := resource.table
	columns := strings.Join(resource.columns, ",")
	fieldsSQL := "id," + columns
	if resource.kind == currencyKind {
		fieldsSQL += ",auto_create_wallets"
	}
	missing := func() {
		send(w, 404, fields{"message": `No query results for model [App\Models\` + resource.model + `] ` + rawID})
	}
	var patch fields
	if r.Method != "DELETE" {
		input := fields{}
		raw, err := readJSON(w, r)
		if err != nil || (string(raw) != "[]" && json.Unmarshal(raw, &input) != nil) || input == nil {
			send(w, 422, fields{"message": "Invalid request."})
			return
		}
		var ok bool
		patch, ok = referenceInput(w, input, create, resource.kind)
		if !ok {
			return
		}
	}
	tx, err := s.main.Begin(ctx)
	if err != nil {
		fail(w, err)
		return
	}
	defer tx.Rollback(ctx)
	// Selecting the first default must also work on an empty table. Serialize
	// these rare admin changes while allowing normal catalog reads.
	if _, err = tx.Exec(ctx, "LOCK TABLE "+table+" IN SHARE ROW EXCLUSIVE MODE"); err != nil {
		fail(w, err)
		return
	}
	var id int64
	current := map[string]any{"is_enabled": true, "is_default": false, "sort_order": int32(0)}
	if resource.kind == currencyKind {
		current["precision"] = int32(8)
	}
	if !create {
		id, err = strconv.ParseInt(rawID, 10, 64)
		if err != nil {
			missing()
			return
		}
		rows, err := tx.Query(ctx, "SELECT "+fieldsSQL+" FROM "+table+" WHERE id=$1 FOR UPDATE", id)
		if err != nil {
			fail(w, err)
			return
		}
		current, err = pgx.CollectExactlyOneRow(rows, pgx.RowToMap)
		if errors.Is(err, pgx.ErrNoRows) {
			missing()
			return
		}
		if err != nil {
			fail(w, err)
			return
		}
	}
	wasDefault := current["is_default"] == true
	if r.Method == "DELETE" {
		if wasDefault {
			invalid(w, noun, "Default "+noun+" cannot be deleted. Set another default "+noun+" first.")
			return
		}
		if resource.kind == currencyKind {
			used, err := currencyInUse(ctx, tx, id)
			if err != nil {
				fail(w, err)
				return
			}
			if used {
				invalid(w, "currency", "A currency used by wallets or games cannot be deleted. Disable it instead.")
				return
			}
		}
		if _, err = tx.Exec(ctx, "DELETE FROM "+table+" WHERE id=$1", id); err != nil {
			fail(w, err)
			return
		}
		if err = tx.Commit(ctx); err != nil {
			fail(w, err)
			return
		}
		w.WriteHeader(204)
		return
	}
	if resource.kind == currencyKind && !create {
		if precision, ok := patch["precision"].(int32); ok && fmt.Sprint(precision) != fmt.Sprint(current["precision"]) {
			used, err := currencyInUse(ctx, tx, id)
			if err != nil {
				fail(w, err)
				return
			}
			if used {
				send(w, 409, fields{"message": "Currency precision cannot change while wallets or games use it."})
				return
			}
		}
	}
	for key, value := range patch {
		if value != nil || key == "native_name" || key == "symbol" {
			current[key] = value
		}
	}
	for _, key := range resource.unique {
		var exists bool
		if err = tx.QueryRow(ctx, "SELECT EXISTS(SELECT 1 FROM "+table+" WHERE id<>$1 AND "+key+"=$2)", id, current[key]).Scan(&exists); err != nil {
			fail(w, err)
			return
		}
		if exists {
			invalid(w, key, "The "+key+" has already been taken.")
			return
		}
	}
	if wasDefault && current["is_enabled"] == false {
		invalid(w, "is_enabled", "Default "+noun+" cannot be disabled. Set another default "+noun+" first.")
		return
	}
	if wasDefault && current["is_default"] == false {
		invalid(w, "is_default", "Default "+noun+" cannot be unset directly. Set another default "+noun+" first.")
		return
	}
	if create && resource.kind != currencyKind {
		var hasDefault bool
		if err = tx.QueryRow(ctx, "SELECT EXISTS(SELECT 1 FROM "+table+" WHERE is_default)").Scan(&hasDefault); err != nil {
			fail(w, err)
			return
		}
		if !hasDefault {
			current["is_default"] = true
		}
	}
	if current["is_default"] == true {
		if resource.kind == currencyKind && current["auto_create_wallets"] != true {
			invalid(w, "is_default", "Create player wallets before setting this currency as the default.")
			return
		}
		current["is_enabled"] = true
		if _, err = tx.Exec(ctx, "UPDATE "+table+" SET is_default=false,updated_at=now() WHERE id<>$1 AND is_default", id); err != nil {
			fail(w, err)
			return
		}
	}
	args := make([]any, 0, len(resource.columns)+1)
	params := make([]string, 0, len(resource.columns))
	for _, column := range resource.columns {
		args = append(args, current[column])
		params = append(params, "$"+strconv.Itoa(len(args)))
	}
	placeholders := strings.Join(params, ",")
	sql := "INSERT INTO " + table + "(" + columns + ",created_at,updated_at) VALUES(" + placeholders + ",now(),now())"
	status := 201
	if !create {
		status = 200
		args = append(args, id)
		sql = "UPDATE " + table + " SET (" + columns + ")=(" + placeholders + "), updated_at=now() WHERE id=$" + strconv.Itoa(len(args))
	}
	rows, err := tx.Query(ctx, sql+" RETURNING "+fieldsSQL, args...)
	if err != nil {
		fail(w, err)
		return
	}
	result, err := pgx.CollectExactlyOneRow(rows, pgx.RowToMap)
	if err != nil {
		fail(w, err)
		return
	}
	if err = tx.Commit(ctx); err != nil {
		fail(w, err)
		return
	}
	send(w, status, fields{"data": result})
}
