package commands

import (
	"context"
	"crypto/sha256"
	"encoding/hex"
	"errors"
	"net/http"
	"strings"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/catalogsql"
)

func (s apiService) gamingDbx(w http.ResponseWriter, r *http.Request) {
	if _, ok := s.adminActor(w, r); !ok {
		return
	}
	test := strings.HasSuffix(r.URL.Path, "/test")
	var mode string
	if !test {
		input, ok := catalogInput(w, r)
		if !ok {
			return
		}
		mode, ok = input["mode"].(string)
		mode = strings.TrimSpace(mode)
		switch {
		case input["mode"] == nil || ok && mode == "":
			invalid(w, "mode", "The mode field is required.")
			return
		case !ok:
			invalid(w, "mode", "The mode field must be a string.")
			return
		case mode != "full" && mode != "incremental":
			invalid(w, "mode", "The selected mode is invalid.")
			return
		}
	}
	ctx := r.Context()
	var provider int64
	var result fields
	status := 202
	err := pgx.BeginFunc(ctx, s.main, func(tx pgx.Tx) error {
		var enabled bool
		err := tx.QueryRow(ctx, `SELECT id,is_active FROM providers WHERE slug='gamingdbx' FOR UPDATE`).Scan(&provider, &enabled)
		if errors.Is(err, pgx.ErrNoRows) {
			return missingRow("Provider", "")
		}
		if err != nil {
			return err
		}
		if !test && !enabled {
			return &catalogError{422, fields{"message": "GamingDBX provider is disabled."}}
		}

		s.runtime, err = s.runtime.WithProvider(ctx, tx, "gamingdbx")
		if err != nil {
			return err
		}
		if s.runtime.GamingURL == "" || s.runtime.GamingKey == "" {
			return &catalogError{422, fields{"message": "GamingDBX API key is not configured."}}
		}
		if test {
			return nil
		}

		var id int64
		err = tx.QueryRow(ctx, `SELECT id FROM catalog_sync_runs WHERE provider_id=$1 AND status IN ('queued','running','cancelling') ORDER BY id DESC LIMIT 1 FOR UPDATE`, provider).Scan(&id)
		result = fields{}
		switch {
		case err == nil:
			status = 409
			result["message"] = "A GamingDBX sync run is already active."
		case errors.Is(err, pgx.ErrNoRows):
			if mode == "incremental" {
				var ready bool
				if err := tx.QueryRow(ctx, `SELECT EXISTS(SELECT 1 FROM catalog_sync_runs WHERE provider_id=$1 AND status='completed' AND committed_cursor IS NOT NULL)`, provider).Scan(&ready); err != nil {
					return err
				}
				if !ready {
					return &catalogError{422, fields{"message": "Run a full GamingDBX sync before incremental synchronization."}}
				}
			}
			err = tx.QueryRow(ctx, `INSERT INTO catalog_sync_runs(provider_id,status,mode,per_page,processed_items,total_items,failed_items,heartbeat_at,created_at,updated_at)
    VALUES($1,'queued',$2,250,0,0,0,now(),now(),now()) RETURNING id`, provider, mode).Scan(&id)
			if err != nil {
				return err
			}
			if _, err = tx.Exec(ctx, "INSERT INTO catalog_jobs(run_id) VALUES($1)", id); err != nil {
				return err
			}
		default:
			return err
		}
		result["data"], err = readResource(ctx, tx, catalogsql.CatalogRuns+" WHERE h.id=$1", id)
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
	if test {
		result, err = s.gamingManifest(ctx, provider)
		if err != nil {
			fail(w, err)
			return
		}
		status = 200
	}
	send(w, status, result)
}

func ticketDigest(ticket string) string {
	digest := sha256.Sum256([]byte(ticket))
	return hex.EncodeToString(digest[:])
}

func (s apiService) gamingManifest(ctx context.Context, provider int64) (fields, error) {
	var payload fields
	ctx = context.WithValue(ctx, deliveryContext{}, s.runtime)
	err := providerJSON(ctx, s.runtime.GamingURL, "GET", "/manifest", nil, map[string]string{"Authorization": "Bearer " + s.runtime.GamingKey}, 3, &payload)
	if err != nil {
		return nil, err
	}
	if nested, ok := payload["data"].(map[string]any); ok {
		payload = nested
	}
	counts, _ := payload["counts"].(map[string]any)
	count := func(key string) any {
		if value := payload[key+"_count"]; value != nil {
			return value
		}
		return counts[key]
	}
	cursor, _ := payload["snapshot_cursor"].(string)
	return fields{"data": fields{"provider_id": provider, "schema_version": payload["schema_version"],
		"studios_count": count("studios"), "games_count": count("games"), "has_snapshot_cursor": cursor != ""}}, nil
}
