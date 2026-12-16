package commands

import (
	"context"
	"encoding/json"

	"net/http"
	"regexp"
	"sort"
	"strings"
	"time"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/catalogsql"
)

var tickerPrice = regexp.MustCompile(`^[+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)(?:[eE][+-]?[0-9]+)?$`)

type rateBatch struct {
	seen        int
	base, quote []int64
	price       []string
}

func parseRates(tickers []any, currencies map[string]int64) rateBatch {
	var quotes []string
	for code := range currencies {
		quotes = append(quotes, code)
	}
	sort.Slice(quotes, func(i, j int) bool { return len(quotes[i]) > len(quotes[j]) })
	var batch rateBatch
	for _, item := range tickers {
		row, _ := item.(map[string]any)
		symbol, _ := row["symbol"].(string)
		symbol = strings.ToUpper(symbol)
		price, _ := row["price"].(string)
		if n, ok := row["price"].(json.Number); ok {
			price = n.String()
		}
		price = strings.TrimSpace(price)
		if symbol == "" || !tickerPrice.MatchString(price) {
			continue
		}
		batch.seen++
		mantissa, _, _ := strings.Cut(strings.ToLower(price), "e")
		if strings.HasPrefix(price, "-") || strings.Trim(mantissa, "+0.") == "" {
			continue
		}
		for _, quote := range quotes {
			base, ok := strings.CutSuffix(symbol, quote)
			if !ok || base == quote || currencies[base] == 0 {
				continue
			}
			batch.base = append(batch.base, currencies[base])
			batch.quote = append(batch.quote, currencies[quote])
			batch.price = append(batch.price, price)
			break
		}
	}
	return batch
}

func (s pilot) syncRates(w http.ResponseWriter, r *http.Request) {
	if _, ok := s.adminActor(w, r); !ok {
		return
	}
	ctx := r.Context()
	base := "http://simulator:8090"
	if s.runtime != nil {
		base = s.runtime.RatesURL
	}
	result, err := SyncRates(ctx, s.main, base)
	if err != nil {
		fail(w, err)
		return
	}
	send(w, 200, result)
}

type rateStore interface {
	Query(context.Context, string, ...any) (pgx.Rows, error)
	Begin(context.Context) (pgx.Tx, error)
}

func SyncRates(ctx context.Context, db rateStore, base string) (fields, error) {
	rows, err := db.Query(ctx, "SELECT upper(code),id FROM currencies WHERE is_enabled AND code<>''")
	if err != nil {
		return nil, err
	}
	var code string
	var id int64
	currencies := map[string]int64{}
	_, err = pgx.ForEachRow(rows, []any{&code, &id}, func() error { currencies[code] = id; return nil })
	if err != nil {
		return nil, err
	}
	var batch rateBatch
	if len(currencies) >= 2 {
		data, err := providerList(ctx, base, "/api/v3/ticker/price", nil)
		if err != nil {
			return nil, err
		}
		batch = parseRates(data, currencies)
	}
	now := time.Now().UTC().Truncate(time.Second)
	var latest json.RawMessage
	err = pgx.BeginFunc(ctx, db, func(tx pgx.Tx) error {
		if len(batch.price) > 0 {
			// Keep the entire batch atomic. Preserve arrival order for the latest-ID
			// selection even when the same pair occurs more than once.
			_, err := tx.Exec(ctx, `INSERT INTO exchange_rates(base_currency_id,quote_currency_id,rate,fetched_at,created_at,updated_at)
    SELECT b,q,price::numeric,$4,$4,$4 FROM unnest($1::bigint[],$2::bigint[],$3::text[])
    WITH ORDINALITY AS tick(b,q,price,ordinal) ORDER BY ordinal`, batch.base, batch.quote, batch.price, now)
			if err != nil {
				return err
			}
		}
		return tx.QueryRow(ctx, catalogsql.LatestRates).Scan(&latest)
	})
	if err != nil {
		return nil, err
	}
	return fields{"data": fields{"stats": fields{"symbols_seen": batch.seen, "rows_inserted": len(batch.price), "fetched_at": now.Format("2006-01-02T15:04:05-07:00")}, "latest": latest}}, nil
}
