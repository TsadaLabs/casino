package catalogsql

const CurrencyFields = "c.id,c.code,c.name,c.symbol,c.precision,c.is_default,c.is_enabled,c.sort_order"

const CurrencyRouteSelect = `SELECT h.id,h.provider_id,h.currency_id,h.provider_currency_code,h.cpay_currency_id,h.network_code,
 h.network_label,h.direction,h.is_active,h.meta,
 json_build_object('id',p.id,'name',p.name,'slug',p.slug,'type',p.type) AS provider,
 (SELECT row_to_json(cur) FROM (SELECT ` + CurrencyFields + `) cur) AS currency,
 CASE WHEN cc.id IS NOT NULL THEN json_build_object('cpay_currency_id',cc.cpay_currency_id,'name',cc.name,'title',cc.title,
 'node_type',cc.node_type,'currency_type',cc.currency_type) END AS cpay_currency
 FROM provider_currency_routes h JOIN providers p ON p.id=h.provider_id JOIN currencies c ON c.id=h.currency_id
 LEFT JOIN cpay_currencies cc ON cc.cpay_currency_id=h.cpay_currency_id WHERE true`
