package catalogsql

import (
	"os"
	"strings"
)

const RankSelect = `SELECT id,code,name,threshold_xp::bigint,sort_order,is_active,benefits,avatar_path,
    CASE WHEN btrim(avatar_path)<>'' THEN $1::text||'/'||ltrim(avatar_path,'/') END AS avatar_url,
    to_char(created_at,'YYYY-MM-DD"T"HH24:MI:SS.US"Z"') AS created_at,
    to_char(updated_at,'YYYY-MM-DD"T"HH24:MI:SS.US"Z"') AS updated_at
    FROM casino_ranks`

func FrontendOrigin() string { return strings.TrimRight(os.Getenv("FRONTEND_APP_URL"), "/") }
