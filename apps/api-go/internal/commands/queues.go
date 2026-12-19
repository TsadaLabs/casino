package commands

import (
	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"
	"net/http"
)

// This endpoint has no job payloads, actor identifiers or provider responses.
func (s apiService) queueStatus(w http.ResponseWriter, r *http.Request) {
	if _, ok := s.adminActor(w, r); !ok {
		return
	}
	data := fields{}
	for name, db := range map[string]*pgxpool.Pool{"main": s.main, "slots": s.slots} {
		rows, err := db.Query(r.Context(), `SELECT kind,
 count(*) FILTER(WHERE failed_at IS NULL) AS pending,
 count(*) FILTER(WHERE failed_at IS NOT NULL) AS failed,
 count(*) FILTER(WHERE attempts>0 AND failed_at IS NULL) AS retrying,
 coalesce(max(greatest(0,extract(epoch FROM now()-created_at)::bigint)) FILTER(WHERE failed_at IS NULL),0) AS oldest_seconds
 FROM job_outbox WHERE completed_at IS NULL GROUP BY kind ORDER BY kind`)
		if err != nil {
			fail(w, err)
			return
		}
		list, err := pgx.CollectRows(rows, pgx.RowToMap)
		if err != nil {
			fail(w, err)
			return
		}
		data[name] = list
	}
	send(w, 200, fields{"data": data})
}
