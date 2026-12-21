package commands

import (
	"context"
	"encoding/json"
	"fmt"
	"net/url"
	"strconv"
	"strings"

	"github.com/jackc/pgx/v5"
)

// Keep artwork-heavy pages below the provider response size limit.
const catalogPageSize = 50

func catalogInt(value any) int {
	n, err := strconv.ParseInt(fmt.Sprint(value), 10, 32)
	if err != nil || n < 0 {
		return 0
	}
	return int(n)
}

type catalogProgress struct {
	FullImportDone    bool   `json:"full_import_done"`
	Resource          string `json:"resource"`
	Cursor            string `json:"cursor"`
	Pages             int    `json:"pages"`
	Studios           int    `json:"manifest_studios"`
	Games             int    `json:"manifest_games"`
	CatalogStudios    int    `json:"catalog_studios"`
	CatalogGames      int    `json:"catalog_games"`
	CatalogCategories int    `json:"catalog_categories"`
	WithCovers        int    `json:"with_covers"`
	Uncategorized     int    `json:"uncategorized"`
	Created           int    `json:"created_games"`
	Matched           int    `json:"matched_games"`
}

func (o Options) catalogPage(ctx context.Context, tx pgx.Tx, id int64, page int) error {
	var snapshot, mode string
	var progress catalogProgress
	if o.GamingKey == "" || o.GamingURL == "" {
		return invalidPage
	}
	err := tx.QueryRow(ctx, `SELECT coalesce(r.meta,'{}'::jsonb),coalesce(snapshot_cursor,''),mode
 FROM catalog_sync_runs r JOIN providers p ON p.id=r.provider_id WHERE r.id=$1 AND p.is_active AND p.slug='gamingdbx'`, id).Scan(&progress, &snapshot, &mode)
	if err != nil {
		return err
	}
	headers := map[string]string{"Authorization": "Bearer " + o.GamingKey}
	resource, cursor := progress.Resource, progress.Cursor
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
			progress.Studios = catalogInt(obj["studios_count"])
			progress.Games = catalogInt(obj["games_count"])
			resource = "studios"
		} else {
			resource = "changes"
			if err = tx.QueryRow(ctx, `SELECT committed_cursor,coalesce(meta->>'full_import_done'='true',false) FROM catalog_sync_runs WHERE provider_id=(SELECT provider_id FROM catalog_sync_runs WHERE id=$1) AND status='completed' AND committed_cursor IS NOT NULL ORDER BY id DESC LIMIT 1`, id).Scan(&cursor, &progress.FullImportDone); err != nil {
				return err
			}
		}
	}
	if resource != "studios" && resource != "games" && resource != "changes" {
		return invalidPage
	}
	q := url.Values{"limit": {strconv.Itoa(catalogPageSize)}}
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
		if err = applyCatalogItem(ctx, tx, id, resource, item, &progress); err != nil {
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
			if mode == "full" {
				// Only a finished snapshot can retire missing source entries. Local games
				// and their activation settings remain under the operator's control.
				for _, table := range []string{"gamingdbx_games", "gamingdbx_studios"} {
					if _, err = tx.Exec(ctx, "UPDATE "+table+" SET is_active=false,tombstoned_at=now(),updated_at=now() WHERE is_active AND last_seen_run_id IS DISTINCT FROM $1", id); err != nil {
						return err
					}
				}
				progress.FullImportDone = true
			}
			err = tx.QueryRow(ctx, `WITH synced AS (
 SELECT DISTINCT d.game_id FROM gamingdbx_games d JOIN gamingdbx_studios s ON s.uuid=d.studio_uuid
 WHERE d.is_active AND s.is_active AND d.game_id IS NOT NULL)
 SELECT (SELECT count(DISTINCT publisher_id) FROM gamingdbx_studios WHERE is_active),
 (SELECT count(*) FROM synced),
 (SELECT count(DISTINCT cg.category_id) FROM category_game cg JOIN synced USING(game_id) JOIN categories c ON c.id=cg.category_id WHERE c.gamingdbx_code IS NOT NULL),
 (SELECT count(DISTINCT i.imageable_id) FROM images i JOIN synced ON synced.game_id=i.imageable_id WHERE i.imageable_type='App\Models\Game' AND i.is_primary),
 (SELECT count(*) FROM synced s WHERE NOT EXISTS(SELECT 1 FROM category_game cg WHERE cg.game_id=s.game_id))`).Scan(&progress.CatalogStudios, &progress.CatalogGames, &progress.CatalogCategories, &progress.WithCovers, &progress.Uncategorized)
			if err != nil {
				return err
			}
		}
	}
	if status == "running" {
		if err = nextPage(ctx, tx, "catalog", id, page+1); err != nil {
			return err
		}
	}
	progress.Resource, progress.Cursor, progress.Pages = resource, cursor, page
	meta, _ := json.Marshal(progress)
	_, err = tx.Exec(ctx, `UPDATE catalog_sync_runs SET status=$2::text,processed_items=processed_items+$3,per_page=$7,total_items=CASE WHEN $2='completed' THEN processed_items+$3 ELSE $8 END,meta=$4::jsonb,snapshot_cursor=nullif($5,''),
 committed_cursor=CASE WHEN $2='completed' THEN $6::text END,started_at=coalesce(started_at,now()),finished_at=CASE WHEN $2='completed' THEN now() END,heartbeat_at=now(),updated_at=now() WHERE id=$1`, id, status, len(result.Data), string(meta), snapshot, cursor, catalogPageSize, progress.Studios+progress.Games)
	return err
}

func applyCatalogItem(ctx context.Context, tx pgx.Tx, run int64, resource string, row fields, progress *catalogProgress) error {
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
			uuid := fieldText(row, "resource_uuid", "uuid")
			if uuid == "" {
				uuid = fieldText(data, "uuid")
			}
			if uuid == "" {
				return invalidPage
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
	if resource == "studios" {
		return importStudio(ctx, tx, run, row)
	}
	if resource != "games" {
		return invalidPage
	}
	return importGame(ctx, tx, run, row, progress)
}
