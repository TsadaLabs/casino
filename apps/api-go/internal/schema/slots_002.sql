CREATE TABLE projection_jobs(transaction_id bigint REFERENCES slotegrator_transactions(id),phase text DEFAULT 'processed',PRIMARY KEY(transaction_id,phase));
CREATE FUNCTION enqueue_projection() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 INSERT INTO job_outbox(kind,source_id,phase) VALUES('projection',NEW.transaction_id,NEW.phase);
 RETURN NEW;
END $$;
CREATE TRIGGER dispatch_projection AFTER INSERT ON projection_jobs FOR EACH ROW EXECUTE FUNCTION enqueue_projection();
