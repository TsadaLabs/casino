package catalogsql

const CpayCurrencies = `SELECT id,NULL AS provider_id,cpay_currency_id,name,title,node_type,currency_type,
 main_currency_id,replenish_minimum_value::numeric(38,8)::text AS replenish_minimum_value,decimals,
 support_swap,support_multisend,support_recurring_payment,is_in_checkout,contract_address,
 to_char(last_synced_at,` + isoFormat + `) AS last_synced_at FROM cpay_currencies ORDER BY name,title,node_type,cpay_currency_id`
