package commands

import (
	"context"
	"errors"
	"net/http"
	"strconv"
	"strings"

	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgconn"
	"open-casino/api-go/internal/catalogsql"
)

// Rule and bonus definitions share admin access, soft deletion and code
// uniqueness. Issuing player bonuses is a separate financial operation.
type definition struct {
	catalogResource
	projection string
}

func (s apiService) registerDefinitions(mux *routeMux) {
	for _, d := range []definition{{ruleResource, catalogsql.RuleSelect}, {bonusResource, catalogsql.BonusSelect}} {
		path := "/api/admin/" + d.table
		handler := func(w http.ResponseWriter, r *http.Request) { s.editDefinition(w, r, d) }
		mux.HandleFunc("POST "+path, handler)
		mux.HandleFunc("PUT "+path+"/{id}", handler)
		mux.HandleFunc("DELETE "+path+"/{id}", handler)
		mux.HandleFunc("POST "+path+"/{id}/restore", handler)
		if d.table == "bonuses" {
			mux.HandleFunc("POST "+path+"/{id}/deactivate", handler)
		}
	}
}

func (d definition) saveInput(ctx context.Context, tx pgx.Tx, id int64, in fields) (int64, error) {
	var patch fields
	var err error
	if d.table == "bonuses" {
		patch, err = bonusInput(ctx, tx, id, in)
	} else {
		patch, err = ruleInput(in)
	}
	if err != nil {
		return 0, err
	}
	if code, ok := patch["code"]; ok {
		var duplicate bool
		if err = tx.QueryRow(ctx, "SELECT EXISTS(SELECT 1 FROM "+d.table+" WHERE code=$1 AND id<>$2)", code, id).Scan(&duplicate); err != nil {
			return 0, err
		}
		if duplicate {
			return 0, validationError("code", "The code has already been taken.")
		}
	}
	return d.save(ctx, tx, id, patch)
}

func (s apiService) editDefinition(w http.ResponseWriter, r *http.Request, d definition) {
	if _, ok := s.adminActor(w, r); !ok {
		return
	}
	ctx := r.Context()
	restore := strings.HasSuffix(r.URL.Path, "/restore")
	deactivate := strings.HasSuffix(r.URL.Path, "/deactivate")
	raw := r.PathValue("id")
	var in fields
	if !restore && !deactivate && r.Method != "DELETE" {
		var ok bool
		if in, ok = catalogInput(w, r); !ok {
			return
		}
	}
	response := fields{}
	status := 200
	err := pgx.BeginFunc(ctx, s.main, func(tx pgx.Tx) error {
		var id int64
		var deleted bool
		if raw != "" {
			n, err := strconv.ParseInt(raw, 10, 64)
			if err != nil {
				return missingRow(d.model, raw)
			}
			id = n
			err = tx.QueryRow(ctx, "SELECT deleted_at IS NOT NULL FROM "+d.table+" WHERE id=$1 FOR UPDATE", id).Scan(&deleted)
			if errors.Is(err, pgx.ErrNoRows) || deleted && !restore {
				if restore {
					return missingRow(d.model, "")
				}
				return missingRow(d.model, raw)
			}
			if err != nil {
				return err
			}
		}
		switch {
		case r.Method == "DELETE":
			response = fields{"message": d.model + " deleted.", "meta": fields{"deleted": true, strings.ToLower(d.model) + "_id": id}}
			_, err := tx.Exec(ctx, "UPDATE "+d.table+" SET deleted_at=now(),updated_at=now() WHERE id=$1", id)
			return err
		case restore:
			response["message"] = d.model + " is already active."
			if deleted {
				if _, err := tx.Exec(ctx, "UPDATE "+d.table+" SET deleted_at=NULL,updated_at=now() WHERE id=$1", id); err != nil {
					return err
				}
				response["message"] = d.model + " restored."
			}
		case deactivate:
			if _, err := tx.Exec(ctx, "UPDATE bonuses SET status='inactive',updated_at=now() WHERE id=$1 AND status<>'inactive'", id); err != nil {
				return err
			}
			response["message"] = "Bonus deactivated."
		default:
			response["message"] = d.model + " updated."
			if raw == "" {
				status = 201
				response["message"] = d.model + " created."
			}
			var err error
			if id, err = d.saveInput(ctx, tx, id, in); err != nil {
				return err
			}
		}
		data, err := readResource(ctx, tx, d.projection+" AND x.id=$1", id)
		response["data"] = data
		return err
	})
	var rejection *catalogError
	var pgErr *pgconn.PgError
	switch {
	case errors.As(err, &rejection):
		send(w, rejection.status, rejection.body)
	case errors.As(err, &pgErr) && pgErr.Code == "23505" && strings.Contains(pgErr.ConstraintName, "code"):
		invalid(w, "code", "The code has already been taken.")
	case err != nil:
		fail(w, err)
	default:
		send(w, status, response)
	}
}
