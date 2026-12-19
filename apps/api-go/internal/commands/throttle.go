package commands

import (
	"net/http"
	"strconv"
)

func (s apiService) allowRequest(w http.ResponseWriter, r *http.Request, user int64, bucket string, maximum int) bool {
	var hits, seconds int
	err := s.main.QueryRow(r.Context(), `INSERT INTO api_rate_limits AS m(user_id,bucket,hits,expires)
 VALUES ($1,$2,1,now()+interval '60 seconds') ON CONFLICT (bucket,user_id) DO UPDATE SET
 hits=CASE WHEN m.expires<=now() THEN 1 ELSE least($3::int+1,m.hits+1) END,
 expires=CASE WHEN m.expires<=now() THEN excluded.expires ELSE m.expires END
 RETURNING hits,ceil(extract(epoch FROM expires-now()))::integer`, user, bucket, maximum).Scan(&hits, &seconds)
	if err != nil {
		fail(w, err)
		return false
	}
	w.Header().Set("X-RateLimit-Limit", strconv.Itoa(maximum))
	w.Header().Set("X-RateLimit-Remaining", strconv.Itoa(max(0, maximum-hits)))
	if hits > maximum {
		w.Header().Set("Retry-After", strconv.Itoa(seconds))
		send(w, 429, fields{"message": "Too Many Attempts."})
		return false
	}

	return true
}
