package readapi

import (
	_ "embed"
	"fmt"
	"net/http"
	"slices"
	"strconv"
	"strings"
	"time"
	"unicode/utf8"

	"open-casino/api-go/internal/catalogsql"
	"open-casino/api-go/internal/rules"
)

// All SQL identifiers come from the server-side view definitions. Request
// values, including search terms and cursor keys, are bound separately.
type adminListView struct {
	sql, key    string
	active      string
	refs        []string
	text        []string
	search, ids string
	filters     map[string][]string
}

//go:embed event_types.txt
var knownEventTypes string

func (api catalog) eventTypes(w http.ResponseWriter, r *http.Request, _ identity) {
	rows, err := api.query(r.Context(), `SELECT event_type FROM (
   SELECT unnest($1::text[]) AS event_type UNION SELECT DISTINCT event_type FROM events
 ) types ORDER BY event_type COLLATE "C"`, strings.Fields(knownEventTypes))
	if err != nil {
		failure(w, err)
		return
	}
	for _, row := range rows {
		if name, _ := row["event_type"].(string); rules.AnalyticsOnly(name) {
			row["analytics_only"] = true
		}
	}
	respond(w, 200, map[string]any{"data": rows})
}

func (api catalog) registerAdminLists(mux *routeMux) {
	mux.HandleFunc("GET /api/admin/bonuses/{id}", api.adminDetail("Bonus", catalogsql.BonusSelect+" AND x.id=$1"))
	mux.HandleFunc("GET /api/admin/events/types", api.protected(true, api.eventTypes))
	mux.HandleFunc("GET /api/admin/rules/{id}", api.adminDetail("Rule", catalogsql.RuleSelect+" AND x.id=$1"))
	mux.HandleFunc("GET /api/admin/players/{id}/tags", api.protected(true, api.playerTags))
	for path, v := range map[string]adminListView{
		"bonuses":           {sql: catalogsql.BonusSelect, key: "code", refs: []string{"currency_id"}, text: []string{"type", "status"}, search: "x.code x.name x.description", ids: "x.id", filters: catalogsql.BonusFilters},
		"events":            {sql: catalogsql.EventSelect, key: "timestamp", refs: []string{"user_id"}, text: []string{"event_type"}, search: "x.event_id x.event_type x.incident_id x.error_code x.provider_name x.source", ids: "x.id x.user_id"},
		"tags":              {sql: catalogsql.TagSelect, key: "code", active: "x.is_active", search: "x.code x.name x.description", ids: "x.id"},
		"rules":             {sql: catalogsql.RuleSelect, key: "priority", active: "x.is_active", text: []string{"trigger_type", "event_type", "outcome_type", "entity_type"}, search: "x.name x.code x.description x.event_type x.trigger_type x.outcome_type", ids: "x.id"},
		"rule-tag-outcomes": {sql: catalogsql.OutcomeSelect, key: "rule_id", active: "x.is_active", refs: []string{"rule_id", "tag_id"}, text: []string{"operation"}, search: "x.operation r.code r.name t.code t.name", ids: "x.id x.rule_id x.tag_id"},
		"user-tags":         {sql: catalogsql.TagHistory, key: "assigned_at", active: "(x.removed_at IS NULL)", refs: []string{"user_id", "tag_id", "rule_execution_id"}, text: []string{"source_type"}, search: "x.source_type x.removed_source_type t.code t.name u.email", ids: "x.id x.user_id x.tag_id x.rule_execution_id x.removed_rule_execution_id"},
		"rule-executions":   {sql: catalogsql.ExecutionSelect, key: "created_at", refs: []string{"rule_id", "user_id", "event_id"}, text: []string{"status"}, search: "x.status x.dedupe_key x.error_message r.name r.code e.event_id e.event_type", ids: "x.id x.rule_id x.user_id x.event_id"},
	} {
		mux.HandleFunc("GET /api/admin/"+path, api.protected(true, func(w http.ResponseWriter, r *http.Request, _ identity) { api.adminList(w, r, v) }))
	}
}

func (api catalog) playerTags(w http.ResponseWriter, r *http.Request, _ identity) {
	raw := r.PathValue("id")
	id, err := strconv.ParseInt(raw, 10, 64)
	var rows []map[string]any
	if err == nil {
		rows, err = api.query(r.Context(), `SELECT role,COALESCE((SELECT json_agg(a ORDER BY a.assigned_at DESC,a.id DESC)
 FROM (`+catalogsql.AssignedTag+` WHERE x.user_id=u.id AND x.removed_at IS NULL) a),'[]'::json) AS data FROM users u WHERE u.id=$1`, id)
		if err != nil {
			failure(w, err)
			return
		}
	}
	if len(rows) == 0 {
		respond(w, 404, map[string]string{"message": `No query results for model [App\Models\User] ` + raw})
		return
	}
	if rows[0]["role"] != "player" {
		respond(w, 404, map[string]string{"message": ""})
		return
	}
	respond(w, 200, map[string]any{"data": rows[0]["data"]})
}

func (api catalog) adminList(w http.ResponseWriter, r *http.Request, v adminListView) {
	p, ok := parsePage(w, r, 20, v.key)
	if !ok {
		return
	}
	p.filters = v.filters
	q := historyQuery{sql: v.sql}
	query := r.URL.Query()
	get := func(key string) string { return strings.TrimSpace(query.Get(key)) }
	term := get("search")
	if utf8.RuneCountInString(term) > 255 {
		invalidField(w, "search", "The search field must not be greater than 255 characters.")
		return
	}
	if active := get("is_active"); v.active != "" && active != "" {
		if active != "0" && active != "1" {
			invalidField(w, "is_active", "The is active field must be true or false.")
			return
		}
		q.sql += " AND " + v.active + "=" + q.bind(active == "1")
	}
	for _, key := range v.refs {
		s := get(key)
		if s == "" {
			continue
		}
		id, err := strconv.ParseInt(s, 10, 64)
		label := strings.ReplaceAll(key, "_", " ")
		if err != nil {
			invalidField(w, key, "The "+label+" field must be an integer.")
			return
		}
		if v.key == "timestamp" { // Event filters accept IDs without requiring a current user.
			q.matchAdminField(key, id)
			continue
		}
		table := strings.TrimSuffix(key, "_id") + "s"
		if key == "currency_id" {
			table = "currencies"
		}
		var exists bool
		if err = api.db.QueryRow(r.Context(), "SELECT EXISTS(SELECT 1 FROM "+table+" WHERE id=$1)", id).Scan(&exists); err != nil {
			failure(w, err)
			return
		}
		if !exists {
			invalidField(w, key, "The selected "+label+" is invalid.")
			return
		}
		q.matchAdminField(key, id)
	}
	for _, key := range v.text {
		s := get(key)
		if s == "" {
			continue
		}
		if allowed := v.filters[key+"_options"]; allowed != nil && !slices.Contains(allowed, s) {
			invalidField(w, key, "The selected "+key+" is invalid.")
			return
		}
		max := map[string]int{"event_type": 128, "operation": 16, "source_type": 32, "status": 32}[key]
		if max == 0 {
			max = 64
		}
		if utf8.RuneCountInString(s) > max {
			invalidField(w, key, fmt.Sprintf("The %s field must not be greater than %d characters.", strings.ReplaceAll(key, "_", " "), max))
			return
		}
		q.matchAdminField(key, s)
	}
	desc := v.key == "created_at" || v.key == "assigned_at" || v.key == "timestamp"
	if desc && !q.adminDates(w, r, "x."+v.key) {
		return
	}
	q.adminSearch(term, v.search, v.ids)
	dir, op := " ASC", ">"
	if desc != p.backwards {
		dir, op = " DESC", "<"
	}
	if p.id != nil {
		var value any = p.sortOrder
		if v.key == "code" {
			value = p.code
		} else if desc {
			value = p.created
		}
		q.sql += " AND (x." + v.key + ",x.id)" + op + "(" + q.bind(value) + "," + q.bind(p.id) + ")"
	}
	q.sql += " ORDER BY x." + v.key + dir + ",x.id" + dir + " LIMIT " + q.bind(p.size+1)
	rows, err := api.query(r.Context(), q.sql, q.args...)
	if err != nil {
		failure(w, err)
		return
	}
	p.send(w, r, rows)
}

func (q *historyQuery) matchAdminField(key string, value any) {
	arg := q.bind(value)
	q.sql += " AND (x." + key + "=" + arg
	if key == "rule_execution_id" || key == "source_type" {
		q.sql += " OR x.removed_" + key + "=" + arg
	}
	q.sql += ")"
}

func (q *historyQuery) adminDates(w http.ResponseWriter, r *http.Request, column string) bool {
	for _, key := range []string{"from", "to"} {
		s := strings.TrimSpace(r.URL.Query().Get(key))
		if s == "" {
			continue
		}
		var stamp time.Time
		var err error
		for _, format := range []string{time.DateOnly, time.DateTime, time.RFC3339} {
			stamp, err = time.Parse(format, s)
			if err == nil {
				break
			}
		}
		if err != nil {
			invalidField(w, key, "The "+key+" field must be a valid date.")
			return false
		}
		op := ">="
		if key == "to" {
			op = "<="
		}
		q.sql += " AND " + column + op + q.bind(stamp.UTC())
	}
	return true
}

func (q *historyQuery) adminSearch(term, columns, ids string) {
	if term == "" {
		return
	}
	var alternatives []string
	pattern := q.bind("%" + term + "%")
	for _, column := range strings.Fields(columns) {
		alternatives = append(alternatives, column+"::text ILIKE "+pattern)
	}
	if n, err := strconv.ParseUint(term, 10, 63); err == nil && ids != "" {
		id := q.bind(int64(n))
		for _, key := range strings.Fields(ids) {
			alternatives = append(alternatives, key+"="+id)
		}
	}
	q.sql += " AND (" + strings.Join(alternatives, " OR ") + ")"
}
