package commands

import (
	"context"
	"encoding/json"
	"errors"
	"net/http"
	"strconv"
	"strings"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/catalogsql"
)

// Only the isolated simulator can supply this catalog. Read a complete,
// non-empty snapshot before replacing any cached currencies or mappings.
func paymentEndpoint(ctx context.Context) (string, string) {
	if o, _ := ctx.Value(deliveryContext{}).(*Options); o != nil {
		return o.PaymentURL, o.PaymentPublic
	}
	return "http://simulator:8090", "fixture"
}
func cpayHeaders(ctx context.Context, key string) (map[string]string, error) {
	base, public := paymentEndpoint(ctx)
	auth, err := json.Marshal(fields{"publicKey": public, "privateKey": key})
	if err != nil {
		return nil, err
	}
	var session struct{ Token string }
	if err = providerJSON(ctx, base, "POST", "/api/public/auth", auth, nil, 2, &session); err != nil || session.Token == "" {
		return nil, errors.New("simulator authentication failed")
	}
	return map[string]string{"Authorization": "Bearer " + session.Token}, nil
}

func fetchCpayCatalog(ctx context.Context, key string) ([]fields, error) {
	headers, err := cpayHeaders(ctx, key)
	if err != nil {
		return nil, err
	}
	return listCpayCurrencies(ctx, headers)
}
func listCpayCurrencies(ctx context.Context, headers map[string]string) ([]fields, error) {
	var items []fields
	seen := map[string]bool{}
	for page, pages := 1, 1; page <= pages; page++ {
		var reply struct {
			Data struct {
				Pages      int
				Currencies []fields
			}
		}
		path := "/api/public/currency?page=" + strconv.Itoa(page) + "&limit=200"
		base, _ := paymentEndpoint(ctx)
		if err := providerJSON(ctx, base, "GET", path, nil, headers, 2, &reply); err != nil {
			return nil, err
		}
		if reply.Data.Pages < 1 || reply.Data.Pages > 100 || page > 1 && reply.Data.Pages != pages || len(reply.Data.Currencies) == 0 || len(reply.Data.Currencies) > 200 {
			return nil, nil
		}
		pages = reply.Data.Pages
		for _, item := range reply.Data.Currencies {
			id, _ := item["_id"].(string)
			id = strings.TrimSpace(id)
			if id == "" || seen[id] {
				return nil, nil
			}
			seen[id] = true
			items = append(items, item)
		}
	}
	return items, nil
}

func (s pilot) refreshCpay(w http.ResponseWriter, r *http.Request) {
	if _, ok := s.adminActor(w, r); !ok {
		return
	}
	ctx := r.Context()
	if s.runtime != nil {
		ctx = context.WithValue(ctx, deliveryContext{}, s.runtime)
	}
	var provider int64
	var configured bool
	var key string
	err := s.main.QueryRow(ctx, `SELECT id,coalesce(jsonb_typeof(config::jsonb->'cpay')='object',false),
 CASE WHEN config #>> '{cpay,base_url}'='http://simulator:8090' AND config #>> '{cpay,public_key}'='fixture'
 THEN coalesce(config #>> '{cpay,private_key}','') ELSE '' END
 FROM providers WHERE slug='cpay' AND type='payment'`).Scan(&provider, &configured, &key)
	if s.runtime != nil {
		key = s.runtime.PaymentKey
		configured = key != ""
	}
	switch {
	case errors.Is(err, pgx.ErrNoRows):
		send(w, 404, fields{"message": `No query results for model [App\Models\Provider].`})
		return
	case err != nil:
		fail(w, err)
		return
	case !configured:
		invalid(w, "provider", "CPAY provider config is not configured.")
		return
	case key == "":
		send(w, 500, fields{"message": "Server Error"})
		return
	}
	items, err := fetchCpayCatalog(ctx, key)
	if err != nil {
		fail(w, err)
		return
	}
	if len(items) == 0 {
		send(w, 502, fields{"message": "Incomplete currency catalog."})
		return
	}
	raw, err := json.Marshal(items)
	if err != nil {
		fail(w, err)
		return
	}
	var data []map[string]any
	var deleted int
	err = pgx.BeginFunc(ctx, s.main, func(tx pgx.Tx) error {
		var locked int64
		if s.runtime != nil {
			if err := tx.QueryRow(ctx, `SELECT id FROM providers WHERE id=$1 AND slug='cpay' AND type='payment' AND is_active FOR UPDATE`, provider).Scan(&locked); err != nil {
				return err
			}
		} else if err := tx.QueryRow(ctx, `SELECT id FROM providers WHERE id=$1 AND slug='cpay' AND type='payment'
  AND config #>> '{cpay,base_url}'='http://simulator:8090' AND config #>> '{cpay,public_key}'='fixture'
  AND config #>> '{cpay,private_key}'=$2 FOR UPDATE`, provider, key).Scan(&locked); err != nil {
			return err
		}
		rows, err := tx.Query(ctx, mergeCpay, string(raw))
		if err != nil {
			return err
		}
		var action string
		_, err = pgx.ForEachRow(rows, []any{&action}, func() error {
			if action == "DELETE" {
				deleted++
			}
			return nil
		})
		if err != nil {
			return err
		}
		if err = matchCpayRoutes(ctx, tx, provider, items); err != nil {
			return err
		}
		rows, err = tx.Query(ctx, catalogsql.CpayCurrencies)
		if err != nil {
			return err
		}
		data, err = pgx.CollectRows(rows, pgx.RowToMap)
		return err
	})
	if err != nil {
		fail(w, err)
		return
	}
	send(w, 200, fields{"data": data, "meta": fields{"summary": fields{"synced_count": len(items), "deleted_count": deleted}}})
}

// PostgreSQL 17 MERGE preserves existing IDs and created_at values. Keep
// decimal text in PostgreSQL numeric columns throughout the conversion.
const mergeCpay = `MERGE INTO cpay_currencies AS c USING (
 SELECT trim(j->>'_id') id,nullif(trim(j->>'name'),'') name,nullif(trim(j->>'title'),'') title,
 nullif(trim(j->>'nodeType'),'') node_type,nullif(trim(j->>'currencyType'),'') kind,
 nullif(trim(j->>'mainCurrency'),'') parent,
 CASE WHEN trim(j->>'replenishMinimumValue') ~ '^[+-]?([0-9]+([.][0-9]*)?|[.][0-9]+)([eE][+-]?[0-9]+)?$'
 THEN (j->>'replenishMinimumValue')::numeric END minimum,
 CASE WHEN trim(j->>'decimals') ~ '^[0-9]+$' THEN (j->>'decimals')::integer END decimals,
 coalesce((j->>'supportSwap')::boolean,false) swap,coalesce((j->>'supportMultisend')::boolean,false) multi,
 coalesce((j->>'supportRecurringPayment')::boolean,false) recurring,coalesce((j->>'isInCheckout')::boolean,false) checkout,
 CASE WHEN jsonb_typeof(j->'contractAddress') IN ('object','array') THEN j->'contractAddress' END address,j
 FROM jsonb_array_elements($1::jsonb) WITH ORDINALITY AS a(j,ordinal) ORDER BY ordinal
) AS n ON c.cpay_currency_id=n.id
WHEN MATCHED THEN UPDATE SET name=n.name,title=n.title,node_type=n.node_type,currency_type=n.kind,main_currency_id=n.parent,
 replenish_minimum_value=n.minimum,decimals=n.decimals,support_swap=n.swap,support_multisend=n.multi,
 support_recurring_payment=n.recurring,is_in_checkout=n.checkout,contract_address=n.address,meta=n.j,
 last_synced_at=now(),updated_at=now()
WHEN NOT MATCHED BY TARGET THEN INSERT(cpay_currency_id,name,title,node_type,currency_type,main_currency_id,
 replenish_minimum_value,decimals,support_swap,support_multisend,support_recurring_payment,is_in_checkout,contract_address,
 meta,last_synced_at,created_at,updated_at)
 VALUES(n.id,n.name,n.title,n.node_type,n.kind,n.parent,n.minimum,n.decimals,n.swap,n.multi,n.recurring,n.checkout,
 n.address,n.j,now(),now(),now())
WHEN NOT MATCHED BY SOURCE THEN DELETE RETURNING merge_action()`

func canonicalNetwork(raw string) string {
	network := strings.ToUpper(strings.TrimSpace(raw))
	switch network {
	case "BTC", "BITCOIN":
		return "BTC"
	case "ETH", "ERC20", "ETHEREUM":
		return "ETH"
	case "TRON", "TRX", "TRC20":
		return "TRON"
	case "BSC", "BEP20", "BINANCESMARTCHAIN":
		return "BSC"
	}
	return network
}

func matchCpayRoutes(ctx context.Context, tx pgx.Tx, provider int64, items []fields) error {
	type pair struct{ code, network string }
	matches := map[pair][]string{}
	ids := map[string]bool{}
	for _, item := range items {
		id := strings.TrimSpace(item["_id"].(string))
		ids[id] = true
		name, _ := item["name"].(string)
		node, _ := item["nodeType"].(string)
		k := pair{strings.ToUpper(strings.TrimSpace(name)), canonicalNetwork(node)}
		matches[k] = append(matches[k], id)
	}
	rows, err := tx.Query(ctx, `SELECT id,cpay_currency_id,provider_currency_code,
 coalesce(nullif(nullif(meta->>'cpay_node_type',''),'0'),network_code)
 FROM provider_currency_routes WHERE provider_id=$1 ORDER BY id FOR UPDATE`, provider)
	if err != nil {
		return err
	}
	var route int64
	var existing *string
	var code, node string
	batch := &pgx.Batch{}
	_, err = pgx.ForEachRow(rows, []any{&route, &existing, &code, &node}, func() error {
		if existing != nil && ids[*existing] {
			return nil
		}
		options := matches[pair{strings.ToUpper(strings.TrimSpace(code)), canonicalNetwork(node)}]
		var selected any
		if len(options) == 1 {
			selected = options[0]
		} else if existing == nil {
			return nil
		}
		batch.Queue("UPDATE provider_currency_routes SET cpay_currency_id=$2,updated_at=now() WHERE id=$1", route, selected)
		return nil
	})
	if err != nil || batch.Len() == 0 {
		return err
	}
	return tx.SendBatch(ctx, batch).Close()
}
