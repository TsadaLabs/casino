package commands

import (
	"context"
	"crypto/sha256"
	"encoding/json"
	"errors"
	"fmt"
	"net/url"
	"strconv"
	"strings"

	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"
)

// Each committed page creates the next durable work item. Page data,
// counters and the continuation roll back together on any failure.
var invalidPage = errors.New("invalid catalog page")

func fieldText(row fields, keys ...string) string {
	for _, key := range keys {
		if v, _ := row[key].(string); strings.TrimSpace(v) != "" {
			return strings.TrimSpace(v)
		}
	}
	return ""
}
func feedHash(row fields) string {
	b, _ := json.Marshal(row)
	return fmt.Sprintf("%x", sha256.Sum256(b))
}
func nextPage(ctx context.Context, tx pgx.Tx, kind string, id int64, page int) error {
	if page > 100000 {
		return invalidPage
	}
	_, err := tx.Exec(ctx, "INSERT INTO job_outbox(kind,source_id,phase) VALUES($1,$2,$3)", kind, id, strconv.Itoa(page))
	return err
}
func (o Options) FeedPage(ctx context.Context, tx pgx.Tx, main *pgxpool.Pool, kind string, id int64, phase string) error {
	page, err := strconv.Atoi(phase)
	if err != nil || page < 1 {
		return invalidPage
	}
	table := "slotegrator_sync_runs"
	if kind == "catalog" {
		table = "catalog_sync_runs"
	}
	var state string
	if err = tx.QueryRow(ctx, "SELECT status FROM "+table+" WHERE id=$1 FOR UPDATE", id).Scan(&state); err != nil {
		return err
	}
	switch state {
	case "cancelling":
		_, err = tx.Exec(ctx, "UPDATE "+table+" SET status='cancelled',finished_at=now(),updated_at=now() WHERE id=$1", id)
		return err
	case "queued", "running":
	default:
		return nil
	}
	if kind == "catalog" {
		options, e := o.WithProvider(ctx, tx, "gamingdbx")
		if e != nil {
			return e
		}
		return options.catalogPage(context.WithValue(ctx, deliveryContext{}, options), tx, id, page)
	}
	options, e := o.WithProvider(ctx, main, "slotegrator")
	if e != nil {
		return e
	}
	o = *options
	ctx = context.WithValue(ctx, deliveryContext{}, options)
	var resource string
	if err = tx.QueryRow(ctx, "SELECT resource FROM slotegrator_sync_runs WHERE id=$1 AND current_page=$2", id, page).Scan(&resource); err != nil {
		return err
	}
	if o.MerchantID == "" || o.MerchantKey == "" || o.SlotURL == "" {
		return invalidPage
	}
	var processed, total int
	more := false
	switch resource {
	case "validation":
		var reply struct{ Success *bool }
		if err = providerJSON(ctx, o.SlotURL, "POST", "/self-validate", nil, slotHeaders(url.Values{}, o.MerchantKey, o.MerchantID), 1, &reply); err != nil {
			return err
		}
		if reply.Success == nil {
			return invalidPage
		}
		_, err = tx.Exec(ctx, `UPDATE slotegrator_sync_runs SET meta=jsonb_set(meta::jsonb,'{success}',to_jsonb($2::boolean))::json WHERE id=$1`, id, *reply.Success)
		if err != nil {
			return err
		}
		processed, total = 1, 1
	case "catalog-link":
		processed, more, err = linkCatalog(ctx, main, tx, page)
		if err != nil {
			return err
		}
		total = (page-1)*100 + processed
	case "games", "tags":
		path, expand := "/games", "tags,parameters,images,related_games"
		if resource == "tags" {
			path, expand = "/game-tags", "category"
		}
		query := url.Values{"page": {strconv.Itoa(page)}, "expand": {expand}}
		path += "?" + query.Encode()
		var reply struct {
			Items []fields
			Meta  struct{ TotalCount, PageCount, CurrentPage int } `json:"_meta"`
		}
		if err = providerJSON(ctx, o.SlotURL, "GET", path, nil, slotHeaders(query, o.MerchantKey, o.MerchantID), 3, &reply); err != nil {
			return err
		}
		if reply.Items == nil || reply.Meta.CurrentPage != page || reply.Meta.TotalCount < len(reply.Items) || reply.Meta.PageCount < page && reply.Meta.TotalCount > 0 {
			return invalidPage
		}
		for _, item := range reply.Items {
			if err = applySlotItem(ctx, tx, resource, item); err != nil {
				return err
			}
		}
		processed, total, more = len(reply.Items), reply.Meta.TotalCount, page < reply.Meta.PageCount
		if more && processed == 0 {
			return invalidPage
		}
	default:
		return invalidPage
	}
	status := "completed"
	if more {
		status = "running"
		if err = nextPage(ctx, tx, "slotsync", id, page+1); err != nil {
			return err
		}
		page++
	}
	_, err = tx.Exec(ctx, `UPDATE slotegrator_sync_runs SET current_page=$2,processed_items=processed_items+$3,total_items=$4,status=$5::text,
 started_at=coalesce(started_at,now()),finished_at=CASE WHEN $5='completed' THEN now() END,updated_at=now(),heartbeat_at=now() WHERE id=$1`, id, page, processed, total, status)
	return err
}
func applySlotItem(ctx context.Context, tx pgx.Tx, resource string, row fields) error {
	b, _ := json.Marshal(row)
	if resource == "tags" {
		if fieldText(row, "code") == "" {
			return invalidPage
		}
		_, err := tx.Exec(ctx, `INSERT INTO slotegrator_tags(code,label,category,source_payload_hash,synced_at,created_at,updated_at)
 SELECT j->>'code',j->>'label',j->'category',$2,now(),now(),now() FROM (SELECT $1::json j) s
 ON CONFLICT(code) DO UPDATE SET label=excluded.label,category=excluded.category,source_payload_hash=excluded.source_payload_hash,synced_at=now(),updated_at=now()`, string(b), feedHash(row))
		return err
	}
	if fieldText(row, "uuid") == "" || fieldText(row, "name") == "" {
		return invalidPage
	}
	_, err := tx.Exec(ctx, `INSERT INTO slotegrator_games(uuid,name,image,type,provider,technology,is_mobile,has_lobby,has_freespins,has_tables,label,parameters,source_payload_hash,synced_at,created_at,updated_at)
 SELECT j->>'uuid',j->>'name',j->>'image',j->>'type',j->>'provider',j->>'technology',coalesce((j->>'is_mobile')::boolean,false),coalesce((j->>'has_lobby')::boolean,false),
 coalesce((j->>'has_freespins')::boolean,false),coalesce((j->>'has_tables')::boolean,false),j->>'label',j->'parameters',$2,now(),now(),now() FROM (SELECT $1::json j) s
 ON CONFLICT(uuid) DO UPDATE SET name=excluded.name,image=excluded.image,type=excluded.type,provider=excluded.provider,technology=excluded.technology,
 is_mobile=excluded.is_mobile,has_lobby=excluded.has_lobby,has_freespins=excluded.has_freespins,has_tables=excluded.has_tables,label=excluded.label,
 parameters=excluded.parameters,source_payload_hash=excluded.source_payload_hash,synced_at=now(),updated_at=now()`, string(b), feedHash(row))
	return err
}

// Only unambiguous publisher and title pairs may link across databases.
// Manual links are never overwritten.
func linkCatalog(ctx context.Context, main *pgxpool.Pool, tx pgx.Tx, page int) (int, bool, error) {
	rows, err := tx.Query(ctx, "SELECT id,name,coalesce(provider,'') FROM slotegrator_games WHERE is_active ORDER BY id LIMIT 101 OFFSET $1", (page-1)*100)
	if err != nil {
		return 0, false, err
	}
	data, err := pgx.CollectRows(rows, pgx.RowToStructByPos[struct {
		ID              int64
		Name, Publisher string
	}])
	if err != nil {
		return 0, false, err
	}
	more := len(data) > 100
	if more {
		data = data[:100]
	}
	for _, g := range data {
		var id *int64
		if g.Publisher == "" {
			continue
		}
		err = main.QueryRow(ctx, `SELECT CASE WHEN count(*)=1 THEN min(g.id) END FROM games g JOIN publishers p ON p.id=g.publisher_id WHERE lower(trim(g.name))=lower(trim($1)) AND lower(trim(p.name))=lower(trim($2))`, g.Name, g.Publisher).Scan(&id)
		if err != nil {
			return 0, false, err
		}
		if id != nil {
			if _, err = tx.Exec(ctx, "UPDATE slotegrator_games SET game_id=$2,updated_at=now() WHERE id=$1 AND game_id IS NULL", g.ID, *id); err != nil {
				return 0, false, err
			}
		}
	}
	return len(data), more, nil
}
