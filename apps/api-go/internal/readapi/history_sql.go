package readapi

const historyDate = `'YYYY-MM-DD"T"HH24:MI:SS.US"Z"'`
const historyID = `SELECT h.id,to_char(h.created_at,` + historyDate + `) AS created_at,`
const methodFields = `
 CASE WHEN p.id IS NOT NULL THEN json_build_object(
 'display_name',coalesce(nullif(p.display_name,''),'Payment method'),'display_icon',p.display_icon) END AS payment_method`
const majorAmount = `trim_scale((h.amount_minor::text||'e-'||coalesce(c.precision,0))::numeric)::text AS amount_major`

const transactionsSQL = historyID + `
 trim_scale((h.amount::text||'e-'||coalesce(c.precision,0))::numeric)::text AS amount_major,
 c.code AS currency_code,h.status,b.status AS withdrawal_status,
 b.requires_manual_approval AS approval_required,h.transaction_scope,h.type
 FROM transactions h LEFT JOIN currencies c ON c.id=h.currency_id
 LEFT JOIN withdrawal_requests b ON b.transaction_id=h.id AND b.user_id=h.user_id`

const paymentsSQL = historyID + majorAmount + `,
 h.type,coalesce(b.status,d.status,h.status) AS status,h.status AS payment_status,
 coalesce(b.status,d.status) AS request_status,
 to_char(coalesce(b.processed_at,d.processed_at,h.confirmed_at,h.failed_at),` + historyDate + `) AS processed_at,
 h.provider_payment_id,h.provider_transaction_id,h.tx_hash,
 coalesce(b.requested_to,h.to_address) AS requested_to,
 coalesce(d.requested_from,h.from_address) AS requested_from,
 coalesce(b.requested_comment,d.requested_comment) AS requested_comment,
 coalesce(b.requires_manual_approval,false) AS requires_manual_approval,
 CASE WHEN c.id IS NOT NULL THEN json_build_object('id',c.id,'code',c.code,'symbol',c.symbol,'precision',c.precision) END AS currency,
 ` + methodFields + `
 FROM payments h LEFT JOIN currencies c ON c.id=h.currency_id LEFT JOIN providers p ON p.id=h.provider_id
 LEFT JOIN withdrawal_requests b ON b.payment_id=h.id AND b.user_id=h.user_id
 LEFT JOIN deposit_requests d ON d.payment_id=h.id AND d.user_id=h.user_id`

// Laravel eagerly loads only id, status and type on the nested transaction.
// Its resource serializes the omitted amount as integer zero. The withdrawal
// projection also omits provider_transaction_id on the nested payment.
const requestFields = historyID + `
 h.user_id,h.wallet_id,h.currency_id,h.provider_currency_route_id,h.transaction_id,h.payment_id,
 h.status,h.idempotency_key,h.requested_comment,
 to_char(h.processed_at,` + historyDate + `) AS processed_at,to_char(h.updated_at,` + historyDate + `) AS updated_at,
 CASE WHEN t.id IS NOT NULL THEN json_build_object('id',t.id,'status',t.status,'type',t.type,'amount',0) END AS transaction,
 ` + methodFields + `,`
const requestJoins = ` h LEFT JOIN currencies c ON c.id=h.currency_id LEFT JOIN providers p ON p.id=h.provider_id
 LEFT JOIN payments a ON a.id=h.payment_id AND a.user_id=h.user_id
 LEFT JOIN transactions t ON t.id=h.transaction_id AND t.user_id=h.user_id`
const depositSQL = requestFields + majorAmount + `,h.requested_from,
 CASE WHEN c.id IS NOT NULL THEN json_build_object('id',c.id,'code',c.code,'name',c.name,'symbol',c.symbol,'precision',c.precision) END AS currency,
 CASE WHEN a.id IS NOT NULL THEN json_build_object('id',a.id,'status',a.status,'provider_payment_id',a.provider_payment_id,
 'provider_transaction_id',a.provider_transaction_id) END AS payment
 FROM deposit_requests` + requestJoins

const withdrawalSQL = requestFields + `
 h.amount_minor,h.requires_manual_approval,h.requested_to,h.approved_by,h.rejected_by,h.rejection_reason,
 to_char(h.approved_at,` + historyDate + `) AS approved_at,to_char(h.rejected_at,` + historyDate + `) AS rejected_at,
 CASE WHEN c.id IS NOT NULL THEN json_build_object('id',c.id,'code',c.code,'name',c.name,'symbol',c.symbol) END AS currency,
 CASE WHEN a.id IS NOT NULL THEN json_build_object('id',a.id,'status',a.status,'provider_payment_id',a.provider_payment_id,
 'provider_transaction_id',null) END AS payment
 FROM withdrawal_requests` + requestJoins
