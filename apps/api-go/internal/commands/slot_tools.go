package commands

import (
	"context"
	"encoding/json"
	"errors"
	"net/http"
	"net/url"
	"strconv"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/catalogsql"
)

func (s pilot) slotFixtureKey(ctx context.Context) (string, error) {
	if s.runtime != nil {
		if s.runtime.SlotURL == "" || s.runtime.MerchantID == "" {
			return "", pgx.ErrNoRows
		}
		var active bool
		err := s.main.QueryRow(ctx, "SELECT is_active FROM providers WHERE slug='slotegrator' AND type='game' AND is_active").Scan(&active)
		return s.runtime.MerchantKey, err
	}
	var key string
	err := s.main.QueryRow(ctx, `SELECT coalesce(config #>> '{slotegrator,merchant_key}','') FROM providers
   WHERE slug='slotegrator' AND type='game' AND is_active
   AND config #>> '{slotegrator,base_url}'='http://simulator:8090'
   AND config #>> '{slotegrator,merchant_id}'='fixture'`).Scan(&key)

	return key, err
}

func (s pilot) registerSlotTools(mux *routeMux) {
	const prefix = "/api/admin/providers/slotegrator/"
	for _, name := range []string{"jackpots", "free-vouchers", "free-spins", "limits", "validation"} {
		mux.HandleFunc("GET "+prefix+name, func(w http.ResponseWriter, r *http.Request) { s.slotTool(w, r, name) })
	}
	mux.HandleFunc("POST "+prefix+"validation", func(w http.ResponseWriter, r *http.Request) { s.slotTool(w, r, "validation") })
}

func (s pilot) slotTool(w http.ResponseWriter, r *http.Request, name string) {
	if _, ok := s.adminActor(w, r); !ok {
		return
	}
	if name == "jackpots" || name == "free-vouchers" {
		// Both Laravel controllers unconditionally return an empty collection.
		send(w, 200, fields{"data": []any{}})
		return
	}
	ctx := r.Context()
	var configured bool
	err := s.main.QueryRow(ctx, `SELECT EXISTS(SELECT 1 FROM providers WHERE slug='slotegrator'
  AND type='game' AND is_active AND jsonb_typeof(config::jsonb->'slotegrator') IN ('object','array'))`).Scan(&configured)
	if err != nil {
		fail(w, err)
		return
	}
	if s.runtime != nil {
		key, e := s.slotFixtureKey(ctx)
		configured = e == nil && key != ""
	}
	if !configured {
		send(w, 422, fields{"message": "Slotegrator provider config is not configured."})
		return
	}
	if name == "validation" {
		s.validation(w, r)
		return
	}
	path, label := "/limits", "limits"
	if name == "free-spins" {
		path, label = "/limits/freespin", "freespin limits"
	}
	key, err := s.slotFixtureKey(ctx)
	if err != nil && !errors.Is(err, pgx.ErrNoRows) {
		fail(w, err)
		return
	}
	var raw []any
	if key != "" {
		if s.runtime != nil {
			raw, err = providerList(ctx, s.runtime.SlotURL, path, slotHeaders(url.Values{}, key, s.runtime.MerchantID))
		} else {
			raw, err = simulatorList(ctx, path, simulatorHeaders(url.Values{}, key))
		}
	}
	if raw == nil || err != nil {
		send(w, 502, fields{"message": "Failed to load " + label + " from Slotegrator."})
		return
	}
	items := []fields{}
	for _, v := range raw {
		row, ok := v.(map[string]any)
		if !ok {
			if _, array := v.([]any); !array {
				continue
			}
		}
		providers := []string{}
		list, _ := row["providers"].([]any)
		for _, provider := range list {
			if p, ok := provider.(string); ok && p != "" && p != "0" {
				providers = append(providers, p)
			}
		}
		item := fields{"providers": providers, "currency": limitText(row["currency"])}
		if name == "free-spins" {
			quantity, _ := strconv.ParseInt(limitText(row["quantity"]), 10, 64)
			item["quantity"] = quantity
		} else {
			item["amount"] = limitText(row["amount"])
		}
		items = append(items, item)
	}
	send(w, 200, fields{"data": items})
}

func limitText(v any) string {
	switch value := v.(type) {
	case string:
		return value
	case json.Number:
		return value.String()
	case bool:
		if value {
			return "1"
		}
	}
	return ""
}

const sessionRequired = "Validation requires a successful real game session opened within the last 15 minutes."

func (s pilot) validation(w http.ResponseWriter, r *http.Request) {
	ctx := r.Context()
	var session json.RawMessage
	err := s.main.QueryRow(ctx, `SELECT json_build_object('id',s.id,'user_id',s.user_id,'game_id',s.game_id,
 'currency_id',s.currency_id,'session_type',s.session_type,'status',s.status,
 'created_at',to_char(s.created_at,'YYYY-MM-DD"T"HH24:MI:SS.US"Z"'),
 'user',CASE WHEN u.id IS NOT NULL THEN json_build_object('id',u.id,'email',u.email) END,
 'game',CASE WHEN g.id IS NOT NULL THEN json_build_object('id',g.id,'name',g.name,'slug',g.slug) END,
 'currency',CASE WHEN c.id IS NOT NULL THEN json_build_object('id',c.id,'code',c.code,'name',c.name) END)
 FROM game_sessions s LEFT JOIN users u ON u.id=s.user_id LEFT JOIN games g ON g.id=s.game_id
 LEFT JOIN currencies c ON c.id=s.currency_id WHERE s.session_type='real' AND s.status='success'
 AND s.created_at>=date_trunc('second',now())-interval '15 minutes' ORDER BY s.id DESC LIMIT 1`).Scan(&session)
	if err != nil && !errors.Is(err, pgx.ErrNoRows) {
		fail(w, err)
		return
	}
	if r.Method == http.MethodGet {
		rows, err := s.slots.Query(ctx, catalogsql.SlotRuns+" WHERE h.resource='validation' ORDER BY h.id DESC LIMIT 1")
		if err != nil {
			fail(w, err)
			return
		}
		run, err := pgx.CollectExactlyOneRow(rows, pgx.RowToMap)
		if err != nil && !errors.Is(err, pgx.ErrNoRows) {
			fail(w, err)
			return
		}
		message := sessionRequired
		if session != nil {
			message = "Validation can be started."
		}
		send(w, 200, fields{"data": fields{"eligible": session != nil, "message": message, "session": session, "run": run}})
		return
	}
	if session == nil {
		send(w, 422, fields{"message": sessionRequired, "error_code": "slotegrator.validation.session_required"})
		return
	}
	var result map[string]any
	err = pgx.BeginTxFunc(ctx, s.slots, pgx.TxOptions{AccessMode: pgx.ReadWrite}, func(tx pgx.Tx) error {
		id, err := activeSlotRun(ctx, tx, "validation")
		if errors.Is(err, pgx.ErrNoRows) {
			err = tx.QueryRow(ctx, `INSERT INTO slotegrator_sync_runs(status,mode,resource,per_page,current_page,processed_items,total_items,failed_items,meta,created_at,updated_at)
   VALUES('queued','manual','validation',1,1,0,1,0,json_build_object('session',$1::json,'success',null,'log','[]'::json),now(),now()) RETURNING id`, string(session)).Scan(&id)
			if err == nil {
				_, err = tx.Exec(ctx, "INSERT INTO slot_sync_jobs(run_id,resource) VALUES($1,'validation')", id)
			}
		}
		if err != nil {
			return err
		}
		result, err = readResource(ctx, tx, catalogsql.SlotRuns+" WHERE h.id=$1", id)
		return err
	})
	if err != nil {
		fail(w, err)
		return
	}
	send(w, 202, fields{"data": result})
}
