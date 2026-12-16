CREATE TABLE event_deliveries (
 event_id bigint REFERENCES events(id), kind text NOT NULL CHECK(kind IN ('broadcast','rules')), PRIMARY KEY(event_id,kind)
);
CREATE FUNCTION enqueue_delivery() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 INSERT INTO job_outbox(kind,source_id) VALUES(NEW.kind,NEW.event_id);
 RETURN NEW;
END $$;
CREATE TRIGGER dispatch_event AFTER INSERT ON event_deliveries FOR EACH ROW EXECUTE FUNCTION enqueue_delivery();

CREATE TABLE game_bet_links(transaction_id bigint PRIMARY KEY,bet_id bigint NOT NULL REFERENCES bets(id));
CREATE INDEX game_bet_by_id ON game_bet_links(bet_id);
CREATE TABLE game_receipts(seq bigint GENERATED ALWAYS AS IDENTITY, external_id text PRIMARY KEY,wallet_id bigint NOT NULL REFERENCES wallets(id),request jsonb NOT NULL,result jsonb NOT NULL,reversed_by text);
CREATE INDEX game_receipts_wallet ON game_receipts(wallet_id, seq DESC);
CREATE TABLE withdrawal_jobs(request_id bigint PRIMARY KEY REFERENCES withdrawal_requests(id));
CREATE FUNCTION enqueue_withdrawal() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 INSERT INTO job_outbox(kind,source_id) VALUES('withdrawal',NEW.request_id);
 RETURN NEW;
END $$;
CREATE TRIGGER dispatch_withdrawal AFTER INSERT ON withdrawal_jobs FOR EACH ROW EXECUTE FUNCTION enqueue_withdrawal();
CREATE TABLE api_rate_limits(bucket text NOT NULL,user_id bigint NOT NULL,hits integer NOT NULL,expires timestamptz NOT NULL,PRIMARY KEY(bucket,user_id));
CREATE TABLE login_limits(bucket text PRIMARY KEY,hits integer NOT NULL,expires bigint NOT NULL,limited boolean NOT NULL DEFAULT false);
CREATE TABLE login_challenges(id uuid PRIMARY KEY,channel text NOT NULL,address text NOT NULL,intent text NOT NULL,device text NOT NULL,
 country_id bigint,terms timestamptz,code_hash text NOT NULL,attempts integer NOT NULL,resends integer NOT NULL,last_sent bigint NOT NULL,expires bigint NOT NULL);
CREATE TABLE account_challenges(user_id bigint PRIMARY KEY REFERENCES users(id),purpose text NOT NULL,address text NOT NULL,code_hash text NOT NULL,
 attempts integer NOT NULL,resend_count integer NOT NULL,window_start bigint NOT NULL,last_sent bigint NOT NULL,expires bigint NOT NULL);
CREATE TABLE scheduler_runs(task text NOT NULL,slot timestamptz NOT NULL,completed_at timestamptz,PRIMARY KEY(task,slot));
