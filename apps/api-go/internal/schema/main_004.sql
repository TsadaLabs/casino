CREATE TABLE oauth_state(digest text PRIMARY KEY,provider text NOT NULL,intent text NOT NULL,country_id bigint REFERENCES countries(id),terms timestamptz,expires timestamptz NOT NULL);
CREATE TABLE oauth_exchange(digest text PRIMARY KEY,user_id bigint NOT NULL REFERENCES users(id),expires timestamptz NOT NULL);
CREATE TABLE media_uploads(digest text PRIMARY KEY, user_id bigint NOT NULL REFERENCES users(id), path text UNIQUE NOT NULL, size integer NOT NULL CHECK(size BETWEEN 1 AND 10485760), mime text NOT NULL, expires bigint NOT NULL, completed_at timestamptz);
CREATE TABLE media_objects(path text PRIMARY KEY REFERENCES media_uploads(path) ON DELETE CASCADE,content text NOT NULL);
CREATE INDEX media_expiry ON media_uploads(expires) WHERE completed_at IS NULL;
CREATE INDEX oauth_exchange_expiry ON oauth_exchange(expires);
CREATE INDEX oauth_state_expiry ON oauth_state(expires);
