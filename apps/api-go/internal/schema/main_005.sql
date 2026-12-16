CREATE TABLE catalog_jobs(run_id bigint PRIMARY KEY REFERENCES catalog_sync_runs(id));
CREATE FUNCTION enqueue_catalog() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 INSERT INTO job_outbox(kind,source_id,phase) VALUES('catalog',NEW.run_id,'1');
 RETURN NEW;
END $$;
CREATE TRIGGER dispatch_catalog AFTER INSERT ON catalog_jobs FOR EACH ROW EXECUTE FUNCTION enqueue_catalog();
