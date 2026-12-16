CREATE TABLE job_outbox (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 kind text NOT NULL,
 source_id bigint NOT NULL,
 phase text NOT NULL DEFAULT '',
 version integer NOT NULL DEFAULT 1,
 created_at timestamptz NOT NULL DEFAULT now(),
 available_at timestamptz NOT NULL DEFAULT now(),
 published_at timestamptz,
 attempts int NOT NULL DEFAULT 0,
 completed_at timestamptz,
 failed_at timestamptz,
 failure_code text,
 UNIQUE(kind,source_id,phase)
);
CREATE INDEX job_outbox_ready ON job_outbox(available_at,id) WHERE completed_at IS NULL AND failed_at IS NULL;
