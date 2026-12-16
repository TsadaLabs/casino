package catalogsql

const runFields = `SELECT h.id,to_char(h.created_at,` + isoFormat + `) AS created_at,` + `h.status,h.mode,h.per_page,h.processed_items,h.total_items,h.failed_items,
 to_char(h.started_at,` + isoFormat + `) AS started_at,to_char(h.finished_at,` + isoFormat + `) AS finished_at,
 to_char(h.cancelled_at,` + isoFormat + `) AS cancelled_at,to_char(h.heartbeat_at,` + isoFormat + `) AS heartbeat_at,
 to_char(h.updated_at,` + isoFormat + `) AS updated_at,h.last_error,h.meta,
 CASE WHEN h.total_items>0 THEN least(100,floor(h.processed_items::double precision/h.total_items*100))::bigint`

// Provider cursors never leave PostgreSQL. Only the two presence flags are public.
const CatalogRuns = runFields + ` WHEN h.status='completed' THEN 100 ELSE 0 END AS progress_percent,
 h.provider_id,coalesce(h.snapshot_cursor,'')<>'' AS has_snapshot_cursor,
 coalesce(h.committed_cursor,'')<>'' AS has_committed_cursor FROM catalog_sync_runs h`

const SlotRuns = runFields + ` ELSE 0 END AS progress_percent,h.resource,h.current_page FROM slotegrator_sync_runs h`

func SlotFilter(resource string) string {
	if resource == "games" {
		return "(h.resource=$1 OR h.resource IS NULL)"
	}
	return "h.resource=$1"
}
