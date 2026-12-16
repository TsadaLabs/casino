CREATE TABLE slot_sync_jobs(run_id bigint PRIMARY KEY REFERENCES slotegrator_sync_runs(id),resource text NOT NULL);
CREATE FUNCTION enqueue_slot_sync() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 INSERT INTO job_outbox(kind,source_id,phase) VALUES('slotsync',NEW.run_id,'1');
 RETURN NEW;
END $$;
CREATE TRIGGER dispatch_slot_sync AFTER INSERT ON slot_sync_jobs FOR EACH ROW EXECUTE FUNCTION enqueue_slot_sync();
