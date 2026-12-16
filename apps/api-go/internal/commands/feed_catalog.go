package commands

import (
	"context"
	"encoding/json"
	"github.com/jackc/pgx/v5"
	"net/url"
	"strings"
)

func (o Options) catalogPage(ctx context.Context, tx pgx.Tx, id int64, page int) error {
	var resource, cursor, snapshot, mode string
	if o.GamingKey == "" || o.GamingURL == "" {
		return invalidPage
	}
	err := tx.QueryRow(ctx, `SELECT coalesce(r.meta->>'resource',''),coalesce(r.meta->>'cursor',''),coalesce(snapshot_cursor,''),mode
 FROM catalog_sync_runs r JOIN providers p ON p.id=r.provider_id WHERE r.id=$1 AND p.is_active AND p.slug='gamingdbx'`, id).Scan(&resource, &cursor, &snapshot, &mode)
	if err != nil {
		return err
	}
	headers := map[string]string{"Authorization": "Bearer " + o.GamingKey}
	if page == 1 {
		if mode == "full" {
			var obj fields
			if err = providerJSON(ctx, o.GamingURL, "GET", "/manifest", nil, headers, 3, &obj); err != nil {
				return err
			}
			if data, ok := obj["data"].(map[string]any); ok {
				obj = data
			}
			snapshot = fieldText(obj, "snapshot_cursor")
			if snapshot == "" {
				return invalidPage
			}
			resource = "studios"
		} else {
			resource = "changes"
			if err = tx.QueryRow(ctx, `SELECT committed_cursor FROM catalog_sync_runs WHERE provider_id=(SELECT provider_id FROM catalog_sync_runs WHERE id=$1) AND status='completed' AND committed_cursor IS NOT NULL ORDER BY id DESC LIMIT 1`, id).Scan(&cursor); err != nil {
				return err
			}
		}
	}
	if resource != "studios" && resource != "games" && resource != "changes" {
		return invalidPage
	}
	q := url.Values{"limit": {"250"}}
	if cursor != "" {
		q.Set("cursor", cursor)
	}
	var result struct {
		Data []fields
		Meta struct {
			More bool   `json:"has_more"`
			Next string `json:"next_cursor"`
		}
	}
	if err = providerJSON(ctx, o.GamingURL, "GET", "/"+resource+"?"+q.Encode(), nil, headers, 3, &result); err != nil {
		return err
	}
	if result.Data == nil || result.Meta.More && (result.Meta.Next == "" || result.Meta.Next == cursor) {
		return invalidPage
	}
	for _, item := range result.Data {
		if err = applyCatalogItem(ctx, tx, id, resource, item); err != nil {
			return err
		}
	}
	if result.Meta.Next != "" {
		cursor = result.Meta.Next
	}
	status := "running"
	if !result.Meta.More {
		switch resource {
		case "studios":
			resource, cursor = "games", ""
		case "games":
			resource, cursor = "changes", snapshot
		case "changes":
			status = "completed"
		}
	}
	if status == "running" {
		if err = nextPage(ctx, tx, "catalog", id, page+1); err != nil {
			return err
		}
	}
	meta, _ := json.Marshal(fields{"resource": resource, "cursor": cursor, "pages": page})
	_, err = tx.Exec(ctx, `UPDATE catalog_sync_runs SET status=$2::text,processed_items=processed_items+$3,total_items=processed_items+$3,meta=$4::jsonb,snapshot_cursor=nullif($5,''),
 committed_cursor=CASE WHEN $2='completed' THEN $6::text END,started_at=coalesce(started_at,now()),finished_at=CASE WHEN $2='completed' THEN now() END,heartbeat_at=now(),updated_at=now() WHERE id=$1`, id, status, len(result.Data), string(meta), snapshot, cursor)
	return err
}
func applyCatalogItem(ctx context.Context, tx pgx.Tx, run int64, resource string, row fields) error {
	if resource == "changes" {
		typ := strings.ToLower(fieldText(row, "type"))
		resource = strings.TrimSuffix(strings.ToLower(fieldText(row, "resource_type", "entity_type")), "s")
		if resource == "" {
			for _, kind := range []string{"studio", "game"} {
				if strings.Contains(typ, kind) {
					resource = kind
				}
			}
		}
		if resource != "studio" && resource != "game" {
			return invalidPage
		}
		action := strings.ToLower(fieldText(row, "action", "operation", "event"))
		if action == "" {
			for _, a := range []string{"upsert", "delete"} {
				if strings.Contains(typ, a) {
					action = a
				}
			}
		}
		var data fields
		for _, key := range []string{"data", "resource_snapshot", "snapshot", "payload"} {
			if v, ok := row[key].(map[string]any); ok {
				data = v
				break
			}
		}
		if action == "delete" {
			uuid := fieldText(row, "uuid")
			if uuid == "" {
				uuid = fieldText(data, "uuid")
			}
			_, err := tx.Exec(ctx, "UPDATE gamingdbx_"+resource+"s SET is_active=false,tombstoned_at=now(),updated_at=now() WHERE uuid=$1::uuid", uuid)
			return err
		}
		if action != "upsert" || data == nil {
			return invalidPage
		}
		row, resource = data, resource+"s"
	}
	uuid, name, slug := fieldText(row, "uuid"), fieldText(row, "name"), fieldText(row, "slug")
	if uuid == "" || name == "" || slug == "" {
		return invalidPage
	}
	var link int64
	if resource == "studios" {
		err := tx.QueryRow(ctx, `SELECT coalesce((SELECT publisher_id FROM gamingdbx_studios WHERE uuid=$1::uuid),(SELECT id FROM publishers WHERE slug=$2),0)`, uuid, slug).Scan(&link)
		if err != nil {
			return err
		}
		if link == 0 {
			err = tx.QueryRow(ctx, "INSERT INTO publishers(name,slug,created_at,updated_at) VALUES($1,$2,now(),now()) RETURNING id", name, slug).Scan(&link)
			if err != nil {
				return err
			}
		}
		_, err = tx.Exec(ctx, `INSERT INTO gamingdbx_studios(uuid,publisher_id,last_seen_run_id,name,slug,source_payload_hash,synced_at,created_at,updated_at)
 VALUES($1::uuid,$2,$3,$4,$5,$6,now(),now(),now()) ON CONFLICT(uuid) DO UPDATE SET publisher_id=excluded.publisher_id,name=excluded.name,slug=excluded.slug,
 last_seen_run_id=excluded.last_seen_run_id,source_payload_hash=excluded.source_payload_hash,is_active=true,tombstoned_at=NULL,synced_at=now(),updated_at=now()`, uuid, link, run, name, slug, feedHash(row))
		return err
	}
	if resource != "games" {
		return invalidPage
	}
	studio, public := fieldText(row, "studio_uuid"), fieldText(row, "public_slug", "slug")
	var publisher int64
	var managed bool
	err := tx.QueryRow(ctx, `SELECT publisher_id,coalesce((SELECT game_id FROM gamingdbx_games WHERE uuid=$2::uuid),(SELECT id FROM games WHERE slug=$3),0),
 coalesce((SELECT is_game_managed FROM gamingdbx_games WHERE uuid=$2::uuid AND game_id IS NOT NULL),false)
 FROM gamingdbx_studios WHERE uuid=$1::uuid AND is_active`, studio, uuid, public).Scan(&publisher, &link, &managed)
	if err != nil {
		return err
	}
	if link == 0 {
		managed = true
		err = tx.QueryRow(ctx, "INSERT INTO games(publisher_id,name,slug,is_active,created_at,updated_at) VALUES($1,$2,$3,false,now(),now()) RETURNING id", publisher, name, public).Scan(&link)
		if err != nil {
			return err
		}
	}
	_, err = tx.Exec(ctx, `INSERT INTO gamingdbx_games(uuid,studio_uuid,game_id,last_seen_run_id,is_game_managed,name,slug,public_slug,source_payload_hash,synced_at,created_at,updated_at)
 VALUES($1::uuid,$2::uuid,$3,$4,$5,$6,$7,$8,$9,now(),now(),now()) ON CONFLICT(uuid) DO UPDATE SET studio_uuid=excluded.studio_uuid,game_id=excluded.game_id,
 last_seen_run_id=excluded.last_seen_run_id,is_game_managed=excluded.is_game_managed,name=excluded.name,slug=excluded.slug,public_slug=excluded.public_slug,
 source_payload_hash=excluded.source_payload_hash,is_active=true,tombstoned_at=NULL,synced_at=now(),updated_at=now()`, uuid, studio, link, run, managed, name, slug, public, feedHash(row))
	return err
}
