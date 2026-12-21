-- Reuse the ID sequence so unexpired WebSocket grants cannot point to new sessions.
-- The old bearer format is retired. All users must sign in once after this upgrade.
ALTER SEQUENCE public.personal_access_tokens_id_seq OWNED BY NONE;
ALTER SEQUENCE public.personal_access_tokens_id_seq RENAME TO access_tokens_id_seq;
CREATE TABLE public.access_tokens (
    id bigint PRIMARY KEY DEFAULT nextval('public.access_tokens_id_seq'),
    user_id bigint NOT NULL REFERENCES public.users(id) ON DELETE CASCADE,
    token_hash bytea NOT NULL UNIQUE CHECK (octet_length(token_hash) = 32),
    device_name varchar(255) NOT NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    last_used_at timestamptz,
    expires_at timestamptz NOT NULL
);
ALTER SEQUENCE public.access_tokens_id_seq OWNED BY public.access_tokens.id;
CREATE INDEX access_tokens_user_idx ON public.access_tokens (user_id, id DESC);
CREATE INDEX access_tokens_expiry_idx ON public.access_tokens (expires_at);
DROP TABLE public.personal_access_tokens;

-- Also covers an operator password reset outside the API.
CREATE FUNCTION public.revoke_password_sessions() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    DELETE FROM public.access_tokens WHERE user_id = NEW.id;
    DELETE FROM public.account_challenges WHERE user_id = NEW.id AND purpose = 'admin';
    RETURN NEW;
END $$;
CREATE TRIGGER revoke_password_sessions AFTER UPDATE OF password ON public.users
    FOR EACH ROW WHEN (OLD.password IS DISTINCT FROM NEW.password)
    EXECUTE FUNCTION public.revoke_password_sessions();
