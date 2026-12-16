package commands

import (
	"context"
	"crypto/rand"
	"crypto/sha256"
	"encoding/hex"
	"errors"
	"net/http"
	"strings"
	"time"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/catalogsql"
)

// The PHP contract fixture binds a verified ciphertext to the simulator.
// Do not load either the encrypted value or the provider key in Go.
// Callers lock the provider before checking the binding and enqueuing.
func (s pilot) gamingDbx(w http.ResponseWriter, r *http.Request) {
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
	var ticket string
	var result fields
	status := 202
	err := pgx.BeginFunc(ctx, s.main, func(tx pgx.Tx) error {
		var enabled, local bool
		err := tx.QueryRow(ctx, `SELECT id,is_active,coalesce(config #>> '{gamingdbx,base_url}'='http://simulator:8090',false)
   FROM providers WHERE slug='gamingdbx' FOR UPDATE`).Scan(&provider, &enabled, &local)
		if errors.Is(err, pgx.ErrNoRows) {
			return missingRow("Provider", "")
		}
		if err != nil {
			return err
		}
		if !test && !enabled {
			return &catalogError{422, fields{"message": "GamingDBX provider is disabled."}}
		}
		if s.runtime != nil {
			if s.runtime.GamingURL == "" || s.runtime.GamingKey == "" {
				return &catalogError{422, fields{"message": "GamingDBX API key is not configured."}}
			}
			if test {
				return nil
			}
		} else {
			var credential int64
			err = tx.QueryRow(ctx, `SELECT pc.id FROM provider_credentials pc JOIN contract_gamingdbx_bindings b
   ON b.credential_id=pc.id AND b.cipher_hash=encode(sha256(convert_to(pc.value,'UTF8')),'hex')
   WHERE pc.provider_id=$1 AND pc.name='api_key' FOR SHARE OF pc,b`, provider).Scan(&credential)
			if errors.Is(err, pgx.ErrNoRows) {
				return &catalogError{422, fields{"message": "GamingDBX API key is not configured."}}
			}
			if err != nil {
				return err
			}
			if !local {
				return unsupportedProvider()
			}
			if test {
				// Authorize the manifest fixture only. The short-lived ticket cannot
				// call the provider and is discarded as soon as the request ends.
				var random [32]byte
				rand.Read(random[:])
				ticket = hex.EncodeToString(random[:])
				_, err = tx.Exec(ctx, `INSERT INTO contract_manifest_requests(digest,token_hash,expires_at)
    SELECT $1,token_hash,now()+interval '10 seconds' FROM contract_gamingdbx_bindings WHERE credential_id=$2`, ticketDigest(ticket), credential)
				return err
			}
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
		result, err = s.gamingManifest(ctx, provider, ticket)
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

func (s pilot) gamingManifest(ctx context.Context, provider int64, ticket string) (fields, error) {
	var payload fields
	var err error
	if s.runtime != nil {
		err = providerJSON(ctx, s.runtime.GamingURL, "GET", "/manifest", nil, map[string]string{"Authorization": "Bearer " + s.runtime.GamingKey}, 3, &payload)
	} else {
		err = simulatorJSON(ctx, "GET", "/contract/gamingdbx/manifest", nil, map[string]string{"Authorization": "Bearer " + ticket}, 3, &payload)
		cleanup, cancel := context.WithTimeout(context.WithoutCancel(ctx), 2*time.Second)
		defer cancel()
		_, removeErr := s.main.Exec(cleanup, "DELETE FROM contract_manifest_requests WHERE digest=$1 OR expires_at<=now()", ticketDigest(ticket))
		if err != nil {
			return nil, err
		}
		if removeErr != nil {
			return nil, removeErr
		}
	}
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
