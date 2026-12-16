package catalogsql

// The latest inserted ID per pair and the largest timestamp across all
// rows are independent, including when a batch arrives out of order.
const LatestRates = `WITH latest AS (
           SELECT DISTINCT ON (base_currency_id,quote_currency_id) *
           FROM exchange_rates ORDER BY base_currency_id,quote_currency_id,id DESC
        ) SELECT json_build_object(
         'last_fetched_at',(SELECT to_char(max(fetched_at),'YYYY-MM-DD"T"HH24:MI:SS"+00:00"') FROM exchange_rates),
         'rates',coalesce(json_agg(json_build_object(
           'base_currency',upper(b.code),'quote_currency',upper(c.code),'rate',e.rate::text,
           'fetched_at',to_char(e.fetched_at,'YYYY-MM-DD"T"HH24:MI:SS"+00:00"'))
           ORDER BY e.fetched_at DESC,e.id),'[]'::json))
         FROM latest e JOIN currencies b ON b.id=e.base_currency_id JOIN currencies c ON c.id=e.quote_currency_id
         WHERE b.code<>'' AND c.code<>''`
