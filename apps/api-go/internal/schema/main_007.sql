-- Register the built-in integrations without enabling external traffic or payments.
INSERT INTO providers (name, slug, type, is_active, config, display_name, deposit_description,
                       withdrawal_description, display_icon, sort_order, created_at, updated_at)
VALUES
('Slotegrator', 'slotegrator', 'game', false,
 '{"slotegrator":{"base_url":null,"merchant_id":null,"timeout":null,"verify_ssl":true}}',
 NULL, NULL, NULL, NULL, 0, now(), now()),
('GamingDBX', 'gamingdbx', 'catalog', false,
 '{"gamingdbx":{"base_url":"https://api.gamingdbx.com/v1/catalog","timeout":15,"verify_ssl":true}}',
 NULL, NULL, NULL, NULL, 0, now(), now()),
('Resend', 'resend', 'email', false, '{"resend":{}}',
 NULL, NULL, NULL, NULL, 0, now(), now()),
('Dummy', 'dummy', 'payment', false,
 '{"dummy":{"mode":"manual","auto_confirm_deposit":true,"auto_confirm_withdrawal":true}}',
 'Test payment', 'Test deposits without real funds.', 'Test withdrawals without real funds.',
 'test-payment', 1000, now(), now()),
('CPAY', 'cpay', 'payment', false,
 '{"cpay":{"base_url":null,"public_key":null,"timeout":10,"verify_ssl":true}}',
 'Cryptocurrency', 'Deposit using a supported cryptocurrency.', 'Withdraw funds to an external crypto wallet.',
 'crypto', 10, now(), now()),
('Google Tag', 'google-tag', 'tracking', false, '{"google_tag":{"tag_id":null}}',
 NULL, NULL, NULL, NULL, 0, now(), now()),
('Google OAuth', 'google-oauth', 'auth', false, '{"oauth":{"provider":"google","client_id":null,"redirect_uri":null,"frontend_callback_url":null}}',
 NULL, NULL, NULL, NULL, 0, now(), now()),
('Facebook OAuth', 'facebook-oauth', 'auth', false, '{"oauth":{"provider":"facebook","client_id":null,"redirect_uri":null,"frontend_callback_url":null}}',
 NULL, NULL, NULL, NULL, 0, now(), now())
ON CONFLICT (slug) DO NOTHING;

-- Leave CPAY IDs unset until the operator binds the provider's currency catalog.
WITH defaults(slug, code, network, label) AS (VALUES
 ('dummy', 'USDT', 'INTERNAL', 'Test route'),
 ('cpay', 'BTC', 'BTC', 'Bitcoin'),
 ('cpay', 'ETH', 'ETH', 'Ethereum'),
 ('cpay', 'BNB', 'BSC', 'BNB Smart Chain'),
 ('cpay', 'USDT', 'TRON', 'Tron (TRC20)'),
 ('cpay', 'USDT', 'ETH', 'Ethereum (ERC20)'),
 ('cpay', 'USDT', 'BSC', 'BNB Smart Chain (BEP20)'),
 ('cpay', 'USDC', 'ETH', 'Ethereum (ERC20)'),
 ('cpay', 'USDC', 'BSC', 'BNB Smart Chain (BEP20)')
)
INSERT INTO provider_currency_routes (provider_id, currency_id, provider_currency_code, network_code,
                                      network_label, direction, is_active, meta, created_at, updated_at)
SELECT p.id, c.id, d.code, d.network, d.label, 'both', false,
       json_strip_nulls(json_build_object('provider', d.slug, 'currency_code', d.code,
           'cpay_node_type', CASE WHEN d.slug = 'cpay' THEN lower(d.network) END)),
       now(), now()
FROM defaults d
JOIN providers p ON p.slug = d.slug AND p.type = 'payment'
JOIN currencies c ON c.code = d.code
-- Respect existing one-way routes and custom provider currency codes.
WHERE NOT EXISTS (
    SELECT 1 FROM provider_currency_routes r
    WHERE r.provider_id = p.id AND r.currency_id = c.id AND r.network_code = d.network
)
ON CONFLICT ON CONSTRAINT provider_currency_routes_unique DO NOTHING;
