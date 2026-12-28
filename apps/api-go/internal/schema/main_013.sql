-- Keep existing player aliases for same-currency play. Distinguish wallets
-- funding the same game currency so an open round follows its original wallet.
ALTER TABLE igsp_players
 ADD COLUMN wallet_scope bigint NOT NULL DEFAULT 0 CHECK(wallet_scope>=0),
 DROP CONSTRAINT igsp_players_pkey,
 ADD PRIMARY KEY(operator,user_id,wallet_scope);
-- The game uses two decimals. Historical sessions were all same-currency.
ALTER TABLE igsp_sessions
 ADD COLUMN wallet_precision smallint NOT NULL DEFAULT 2 CHECK(wallet_precision BETWEEN 0 AND 24),
 ADD COLUMN wallet_per_game text NOT NULL DEFAULT '1',
 ADD COLUMN rate_source text NOT NULL DEFAULT 'identity';
ALTER TABLE igsp_receipts ADD COLUMN wallet_amount_minor bigint CHECK(wallet_amount_minor >= 0);
-- Keep sub-minor payouts across sessions of the same wallet.
CREATE TABLE igsp_win_remainders (
 wallet_id bigint PRIMARY KEY REFERENCES wallets,
 fraction numeric(19,18) NOT NULL CHECK(fraction>=0 AND fraction<1)
);
