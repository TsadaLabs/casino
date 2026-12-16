-- Read-only diagnostic for synthetic fixtures. A refund with a confirmed
-- settlement requires investigation. Nothing here authorizes a new posting.
WITH refunds AS (
    SELECT w.id, w.currency_id, w.amount_minor,
           (w.status = 'confirmed' OR p.status = 'confirmed' OR t.status = 'confirmed') AS settled,
           count(e.id) AS refund_count, sum(e.amount_minor) AS credited_minor
    FROM withdrawal_requests w
    JOIN payments p ON p.id = w.payment_id
    JOIN transactions t ON t.id = w.transaction_id
    JOIN transactions r ON r.wallet_id = w.wallet_id
        AND r.currency_id = w.currency_id AND r.user_id = w.user_id
        AND r.type = 'deposit' AND r.transaction_scope = 'cash'
        AND r.idempotency_key IN (
            'wr:provider-fail:' || w.id,
            'wr:webhook-fail:' || w.id,
            'wr:reject:' || w.id
        )
    JOIN ledger_entries e ON e.transaction_id = r.id AND e.wallet_id = w.wallet_id
        AND e.currency_id = w.currency_id AND e.direction = 'credit'
    GROUP BY w.id, p.status, t.status
)
SELECT id, currency_id, refund_count, credited_minor::text AS credited_minor,
       CASE WHEN refund_count > 1 THEN 'multiple_refunds'
            WHEN settled THEN 'confirmed_with_refund'
            WHEN credited_minor <> amount_minor THEN 'refund_amount_mismatch'
            ELSE 'refund_without_confirmation' END AS finding
FROM refunds
ORDER BY id
