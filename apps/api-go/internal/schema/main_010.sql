-- Optional Tsada RGS test connection. Credentials are kept outside the database.
CREATE TABLE igsp_studios(
 operator text NOT NULL, external_id text NOT NULL, publisher_id bigint UNIQUE NOT NULL REFERENCES publishers ON DELETE CASCADE, source_name text,
 PRIMARY KEY(operator,external_id));
CREATE TABLE igsp_games(
 operator text NOT NULL, external_id text NOT NULL, game_id bigint NOT NULL UNIQUE REFERENCES games ON DELETE CASCADE,
 provider_id bigint NOT NULL REFERENCES providers, image_id bigint REFERENCES images ON DELETE SET NULL,
 card jsonb NOT NULL, available boolean NOT NULL, synced_at timestamptz NOT NULL DEFAULT now(),
 PRIMARY KEY(operator,external_id));
CREATE TABLE igsp_players(
 operator text NOT NULL, user_id bigint NOT NULL REFERENCES users, external_id uuid NOT NULL UNIQUE DEFAULT gen_random_uuid(),
 PRIMARY KEY(operator,user_id));
CREATE TABLE igsp_sessions(
 session_id bigint PRIMARY KEY REFERENCES game_sessions,
 external_id uuid NOT NULL UNIQUE DEFAULT gen_random_uuid(), operator text NOT NULL,
 player_id uuid REFERENCES igsp_players(external_id), game text NOT NULL,
 wallet_id bigint REFERENCES wallets, country text NOT NULL, currency text NOT NULL,
 session_ref text, expires timestamptz NOT NULL DEFAULT now()+interval '2 hours',
 FOREIGN KEY(operator,game) REFERENCES igsp_games(operator,external_id), UNIQUE(operator,session_ref));
CREATE TABLE igsp_nonces(
 tag text, kid text, nonce text, expires timestamptz NOT NULL, PRIMARY KEY(tag,kid,nonce));
CREATE INDEX igsp_nonce_expiry ON igsp_nonces(expires);
CREATE TABLE igsp_receipts(
 id bigserial PRIMARY KEY, operator text NOT NULL, external_id text NOT NULL, session_id bigint NOT NULL REFERENCES igsp_sessions,
 round_id text NOT NULL, action text NOT NULL, original text, amount_minor bigint NOT NULL CHECK(amount_minor>0),
 request jsonb NOT NULL, response jsonb NOT NULL, bet_id bigint REFERENCES bets, entry_id bigint UNIQUE REFERENCES ledger_entries,
 created_at timestamptz NOT NULL DEFAULT now(), checked_at timestamptz,
 UNIQUE(operator,external_id),FOREIGN KEY(operator,original) REFERENCES igsp_receipts(operator,external_id));
CREATE UNIQUE INDEX igsp_round_debit ON igsp_receipts(operator,round_id) WHERE action='bet' AND entry_id IS NOT NULL;
CREATE UNIQUE INDEX igsp_round_credit ON igsp_receipts(operator,original) WHERE original IS NOT NULL AND entry_id IS NOT NULL;
CREATE INDEX igsp_bet_details ON igsp_receipts(bet_id);
CREATE INDEX igsp_reconcile ON igsp_receipts(operator,checked_at) WHERE action='bet' AND entry_id IS NOT NULL;
