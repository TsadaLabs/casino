package commands

import (
	"context"
	"errors"
	"net/http"
	"strconv"
	"strings"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/catalogsql"
)

type syncCommand struct {
	resource string
	conflict string
}

func (s pilot) registerSyncCommands(mux *routeMux) {
	for suffix, c := range map[string]syncCommand{
		"slotegrator/sync-runs":         {"games", "Sync run is already active."},
		"slotegrator/tags/sync-runs":    {"tags", "Tags sync run is already active."},
		"slotegrator/catalog-link-runs": {"catalog-link", "Catalog link run is already active."},
		"gamingdbx/sync-runs":           {"catalog", ""},
	} {
		path := "POST /api/admin/providers/" + suffix
		mux.HandleFunc(path+"/{id}/cancel", func(w http.ResponseWriter, r *http.Request) { s.cancelRun(w, r, c.resource) })
		if c.resource == "catalog" {
			mux.HandleFunc(path, s.gamingDbx)
			mux.HandleFunc("POST /api/admin/providers/gamingdbx/test", s.gamingDbx)
		} else {
			mux.HandleFunc(path, func(w http.ResponseWriter, r *http.Request) { s.startRun(w, r, c) })
		}
	}
}

func (s pilot) startRun(w http.ResponseWriter, r *http.Request, c syncCommand) {
	if _, ok := s.adminActor(w, r); !ok {
		return
	}
	in, ok := catalogInput(w, r)
	if !ok {
		return
	}
	mode, isString := in["mode"].(string)
	if in["mode"] != nil && !isString {
		invalid(w, "mode", "The mode field must be a string.")
		return
	}
	mode = strings.TrimSpace(mode)
	size := 50
	if c.resource == "catalog-link" {
		if mode == "" {
			mode = "manual"
		}
		if mode != "manual" {
			invalid(w, "mode", "The selected mode is invalid.")
			return
		}
		size = 100
	} else {
		if mode == "" {
			mode = "auto"
		}
		if mode != "auto" && mode != "full" && mode != "incremental" {
			invalid(w, "mode", "The selected mode is invalid.")
			return
		}
	}
	ctx := r.Context()
	if s.runtime != nil {
		key, e := s.slotFixtureKey(ctx)
		if e != nil || key == "" {
			send(w, 422, fields{"message": "Slotegrator provider config is not configured."})
			return
		}
	}
	response := fields{}
	status := 202
	// The default Slotegrator connection stays read-only. Only the isolated
	// sync transactions may change runs and their test delivery records.
	err := pgx.BeginTxFunc(ctx, s.slots, pgx.TxOptions{AccessMode: pgx.ReadWrite}, func(tx pgx.Tx) error {
		id, err := activeSlotRun(ctx, tx, c.resource)
		switch {
		case errors.Is(err, pgx.ErrNoRows):
			err = tx.QueryRow(ctx, `INSERT INTO slotegrator_sync_runs(status,mode,resource,per_page,current_page,processed_items,total_items,failed_items,heartbeat_at,created_at,updated_at)
    VALUES('queued',$1,$2,$3,1,0,0,0,now(),now(),now()) RETURNING id`, mode, c.resource, size).Scan(&id)
			if err != nil {
				return err
			}
			if _, err = tx.Exec(ctx, "INSERT INTO slot_sync_jobs(run_id,resource) VALUES($1,$2)", id, c.resource); err != nil {
				return err
			}
		case err != nil:
			return err
		default:
			status = 409
			response["message"] = c.conflict
		}
		response["data"], err = readResource(ctx, tx, catalogsql.SlotRuns+" WHERE h.id=$1", id)
		return err
	})
	if err != nil {
		fail(w, err)
		return
	}
	send(w, status, response)
}

func (s pilot) cancelRun(w http.ResponseWriter, r *http.Request, resource string) {
	if _, ok := s.adminActor(w, r); !ok {
		return
	}
	pool, model, table, projection := s.slots, "SlotegratorSyncRun", "slotegrator_sync_runs", catalogsql.SlotRuns
	if resource == "catalog" {
		pool, model, table, projection = s.main, "CatalogSyncRun", "catalog_sync_runs", catalogsql.CatalogRuns
	}
	raw := r.PathValue("id")
	ctx := r.Context()
	var result map[string]any
	err := pgx.BeginTxFunc(ctx, pool, pgx.TxOptions{AccessMode: pgx.ReadWrite}, func(tx pgx.Tx) error {
		id, err := strconv.ParseInt(raw, 10, 64)
		if err != nil {
			return missingRow(model, raw)
		}
		if err = checkRunScope(ctx, tx, id, resource); errors.Is(err, pgx.ErrNoRows) {
			return missingRow(model, raw)
		} else if err != nil {
			return err
		}
		_, err = tx.Exec(ctx, "UPDATE "+table+` SET status='cancelling',cancelled_at=coalesce(cancelled_at,now()),
    heartbeat_at=now(),updated_at=now() WHERE id=$1 AND status IN ('queued','running')`, id)
		if err != nil {
			return err
		}
		result, err = readResource(ctx, tx, projection+" WHERE h.id=$1", id)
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
	send(w, 200, fields{"data": result})
}

func checkRunScope(ctx context.Context, tx pgx.Tx, id int64, resource string) error {
	var allowed bool
	var err error
	if resource == "catalog" {
		var providerID int64
		err = tx.QueryRow(ctx, "SELECT provider_id FROM catalog_sync_runs WHERE id=$1 FOR UPDATE", id).Scan(&providerID)
		if err != nil {
			return err
		}
		err = tx.QueryRow(ctx, "SELECT id=$1 FROM providers WHERE slug='gamingdbx' FOR SHARE", providerID).Scan(&allowed)
		if errors.Is(err, pgx.ErrNoRows) {
			return missingRow("Provider", "")
		}
	} else {
		err = tx.QueryRow(ctx, "SELECT coalesce(resource,'games')=$1 FROM slotegrator_sync_runs WHERE id=$2 FOR UPDATE", resource, id).Scan(&allowed)
	}
	if err != nil {
		return err
	}
	if !allowed {
		return &catalogError{404, fields{"message": ""}}
	}
	return nil
}

func activeSlotRun(ctx context.Context, tx pgx.Tx, resource string) (int64, error) {
	// Lock even when no active row exists. Check again after taking the lock.
	if _, err := tx.Exec(ctx, "SELECT pg_advisory_xact_lock(9051,hashtext($1))", resource); err != nil {
		return 0, err
	}
	var id int64
	err := tx.QueryRow(ctx, `SELECT h.id FROM slotegrator_sync_runs h WHERE `+catalogsql.SlotFilter(resource)+`
    AND h.status IN ('queued','running','cancelling') ORDER BY h.id DESC LIMIT 1 FOR UPDATE`, resource).Scan(&id)

	return id, err
}
