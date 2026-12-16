CREATE TABLE public.slotegrator_game_images (
    id bigint NOT NULL,
    game_uuid character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    file character varying(255),
    url character varying(255) NOT NULL,
    type character varying(255),
    "position" smallint DEFAULT '0'::smallint NOT NULL,
    source_payload_hash character varying(64),
    synced_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.slotegrator_game_images_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.slotegrator_game_images_id_seq OWNED BY public.slotegrator_game_images.id;
CREATE TABLE public.slotegrator_game_tags (
    id bigint NOT NULL,
    game_uuid character varying(255) NOT NULL,
    code character varying(255) NOT NULL,
    label character varying(255),
    category json,
    source_payload_hash character varying(64),
    synced_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.slotegrator_game_tags_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.slotegrator_game_tags_id_seq OWNED BY public.slotegrator_game_tags.id;
CREATE TABLE public.slotegrator_games (
    id bigint NOT NULL,
    uuid character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    image character varying(255),
    type character varying(255),
    provider character varying(255),
    technology character varying(255),
    has_lobby boolean DEFAULT false NOT NULL,
    is_mobile boolean DEFAULT false NOT NULL,
    has_freespins boolean DEFAULT false NOT NULL,
    has_tables boolean DEFAULT false NOT NULL,
    freespin_valid_until_full_day boolean DEFAULT false NOT NULL,
    label character varying(255),
    parameters json,
    is_active boolean DEFAULT true NOT NULL,
    source_payload_hash character varying(64),
    synced_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    game_id bigint
);
CREATE SEQUENCE public.slotegrator_games_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.slotegrator_games_id_seq OWNED BY public.slotegrator_games.id;
CREATE TABLE public.slotegrator_nonces (
    id bigint NOT NULL,
    merchant_id character varying(191) NOT NULL,
    nonce character varying(191) NOT NULL,
    action character varying(32),
    received_at timestamp(0) without time zone NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.slotegrator_nonces_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.slotegrator_nonces_id_seq OWNED BY public.slotegrator_nonces.id;
CREATE TABLE public.slotegrator_related_games (
    id bigint NOT NULL,
    game_uuid character varying(255) NOT NULL,
    related_uuid character varying(255) NOT NULL,
    is_mobile boolean DEFAULT false NOT NULL,
    source_payload_hash character varying(64),
    synced_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.slotegrator_related_games_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.slotegrator_related_games_id_seq OWNED BY public.slotegrator_related_games.id;
CREATE TABLE public.slotegrator_rollback_items (
    id bigint NOT NULL,
    slotegrator_webhook_transaction_id bigint NOT NULL,
    provider_transaction_id character varying(191) NOT NULL,
    action character varying(32) NOT NULL,
    transaction_type character varying(64),
    raw_amount character varying(64),
    amount_minor bigint,
    ledger_entry_id bigint,
    integrator_transaction_id character varying(191),
    status character varying(32) NOT NULL,
    payload json,
    processed_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.slotegrator_rollback_items_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.slotegrator_rollback_items_id_seq OWNED BY public.slotegrator_rollback_items.id;
CREATE TABLE public.slotegrator_sync_runs (
    id bigint NOT NULL,
    status character varying(32) NOT NULL,
    mode character varying(32) DEFAULT 'auto'::character varying NOT NULL,
    per_page integer DEFAULT 50 NOT NULL,
    current_page integer DEFAULT 1 NOT NULL,
    processed_items bigint DEFAULT '0'::bigint NOT NULL,
    total_items bigint DEFAULT '0'::bigint NOT NULL,
    failed_items bigint DEFAULT '0'::bigint NOT NULL,
    started_at timestamp(0) without time zone,
    finished_at timestamp(0) without time zone,
    cancelled_at timestamp(0) without time zone,
    heartbeat_at timestamp(0) without time zone,
    last_error text,
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    resource character varying(32) DEFAULT 'games'::character varying NOT NULL
);
CREATE SEQUENCE public.slotegrator_sync_runs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.slotegrator_sync_runs_id_seq OWNED BY public.slotegrator_sync_runs.id;
CREATE TABLE public.slotegrator_tags (
    id bigint NOT NULL,
    code character varying(255) NOT NULL,
    label character varying(255),
    category json,
    source_payload_hash character varying(64),
    synced_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.slotegrator_tags_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.slotegrator_tags_id_seq OWNED BY public.slotegrator_tags.id;
CREATE TABLE public.slotegrator_transactions (
    id bigint NOT NULL,
    action character varying(32) NOT NULL,
    provider_transaction_id character varying(191),
    bet_transaction_id character varying(191),
    player_id character varying(191) NOT NULL,
    currency_code character varying(16) NOT NULL,
    game_uuid character varying(191),
    session_id character varying(191),
    round_id character varying(191),
    transaction_type character varying(64),
    raw_amount character varying(64),
    amount_minor bigint,
    ledger_entry_id bigint,
    integrator_transaction_id character varying(191),
    status character varying(32) NOT NULL,
    error_code character varying(64),
    error_description text,
    request_payload json,
    response_payload json,
    processed_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    bet_id bigint
);
CREATE SEQUENCE public.slotegrator_transactions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.slotegrator_transactions_id_seq OWNED BY public.slotegrator_transactions.id;
ALTER TABLE ONLY public.slotegrator_game_images ALTER COLUMN id SET DEFAULT nextval('public.slotegrator_game_images_id_seq'::regclass);
ALTER TABLE ONLY public.slotegrator_game_tags ALTER COLUMN id SET DEFAULT nextval('public.slotegrator_game_tags_id_seq'::regclass);
ALTER TABLE ONLY public.slotegrator_games ALTER COLUMN id SET DEFAULT nextval('public.slotegrator_games_id_seq'::regclass);
ALTER TABLE ONLY public.slotegrator_nonces ALTER COLUMN id SET DEFAULT nextval('public.slotegrator_nonces_id_seq'::regclass);
ALTER TABLE ONLY public.slotegrator_related_games ALTER COLUMN id SET DEFAULT nextval('public.slotegrator_related_games_id_seq'::regclass);
ALTER TABLE ONLY public.slotegrator_rollback_items ALTER COLUMN id SET DEFAULT nextval('public.slotegrator_rollback_items_id_seq'::regclass);
ALTER TABLE ONLY public.slotegrator_sync_runs ALTER COLUMN id SET DEFAULT nextval('public.slotegrator_sync_runs_id_seq'::regclass);
ALTER TABLE ONLY public.slotegrator_tags ALTER COLUMN id SET DEFAULT nextval('public.slotegrator_tags_id_seq'::regclass);
ALTER TABLE ONLY public.slotegrator_transactions ALTER COLUMN id SET DEFAULT nextval('public.slotegrator_transactions_id_seq'::regclass);
ALTER TABLE ONLY public.slotegrator_game_images
    ADD CONSTRAINT slotegrator_game_images_game_uuid_url_unique UNIQUE (game_uuid, url);
ALTER TABLE ONLY public.slotegrator_game_images
    ADD CONSTRAINT slotegrator_game_images_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.slotegrator_game_tags
    ADD CONSTRAINT slotegrator_game_tags_game_uuid_code_unique UNIQUE (game_uuid, code);
ALTER TABLE ONLY public.slotegrator_game_tags
    ADD CONSTRAINT slotegrator_game_tags_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.slotegrator_games
    ADD CONSTRAINT slotegrator_games_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.slotegrator_games
    ADD CONSTRAINT slotegrator_games_uuid_unique UNIQUE (uuid);
ALTER TABLE ONLY public.slotegrator_nonces
    ADD CONSTRAINT slotegrator_nonces_merchant_nonce_unique UNIQUE (merchant_id, nonce);
ALTER TABLE ONLY public.slotegrator_nonces
    ADD CONSTRAINT slotegrator_nonces_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.slotegrator_related_games
    ADD CONSTRAINT slotegrator_related_games_game_uuid_related_uuid_unique UNIQUE (game_uuid, related_uuid);
ALTER TABLE ONLY public.slotegrator_related_games
    ADD CONSTRAINT slotegrator_related_games_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.slotegrator_rollback_items
    ADD CONSTRAINT slotegrator_rollback_items_parent_provider_unique UNIQUE (slotegrator_webhook_transaction_id, provider_transaction_id);
ALTER TABLE ONLY public.slotegrator_rollback_items
    ADD CONSTRAINT slotegrator_rollback_items_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.slotegrator_sync_runs
    ADD CONSTRAINT slotegrator_sync_runs_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.slotegrator_tags
    ADD CONSTRAINT slotegrator_tags_code_unique UNIQUE (code);
ALTER TABLE ONLY public.slotegrator_tags
    ADD CONSTRAINT slotegrator_tags_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.slotegrator_transactions
    ADD CONSTRAINT slotegrator_transactions_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.slotegrator_transactions
    ADD CONSTRAINT slotegrator_transactions_provider_transaction_id_unique UNIQUE (provider_transaction_id);
CREATE INDEX slotegrator_game_images_game_uuid_index ON public.slotegrator_game_images USING btree (game_uuid);
CREATE INDEX slotegrator_game_images_synced_at_index ON public.slotegrator_game_images USING btree (synced_at);
CREATE INDEX slotegrator_game_tags_game_uuid_index ON public.slotegrator_game_tags USING btree (game_uuid);
CREATE INDEX slotegrator_game_tags_synced_at_index ON public.slotegrator_game_tags USING btree (synced_at);
CREATE INDEX slotegrator_games_game_id_index ON public.slotegrator_games USING btree (game_id);
CREATE INDEX slotegrator_games_is_active_index ON public.slotegrator_games USING btree (is_active);
CREATE INDEX slotegrator_games_provider_index ON public.slotegrator_games USING btree (provider);
CREATE INDEX slotegrator_games_synced_at_index ON public.slotegrator_games USING btree (synced_at);
CREATE INDEX slotegrator_games_type_index ON public.slotegrator_games USING btree (type);
CREATE INDEX slotegrator_nonces_action_index ON public.slotegrator_nonces USING btree (action);
CREATE INDEX slotegrator_related_games_game_uuid_index ON public.slotegrator_related_games USING btree (game_uuid);
CREATE INDEX slotegrator_related_games_related_uuid_index ON public.slotegrator_related_games USING btree (related_uuid);
CREATE INDEX slotegrator_related_games_synced_at_index ON public.slotegrator_related_games USING btree (synced_at);
CREATE INDEX slotegrator_rollback_items_action_index ON public.slotegrator_rollback_items USING btree (action);
CREATE INDEX slotegrator_rollback_items_ledger_entry_id_index ON public.slotegrator_rollback_items USING btree (ledger_entry_id);
CREATE INDEX slotegrator_rollback_items_provider_transaction_id_index ON public.slotegrator_rollback_items USING btree (provider_transaction_id);
CREATE INDEX slotegrator_rollback_items_status_index ON public.slotegrator_rollback_items USING btree (status);
CREATE INDEX slotegrator_sync_runs_resource_index ON public.slotegrator_sync_runs USING btree (resource);
CREATE INDEX slotegrator_sync_runs_status_created_at_index ON public.slotegrator_sync_runs USING btree (status, created_at);
CREATE INDEX slotegrator_sync_runs_status_index ON public.slotegrator_sync_runs USING btree (status);
CREATE INDEX slotegrator_tags_synced_at_index ON public.slotegrator_tags USING btree (synced_at);
CREATE INDEX slotegrator_transactions_action_bet_transaction_id_index ON public.slotegrator_transactions USING btree (action, bet_transaction_id);
CREATE INDEX slotegrator_transactions_action_index ON public.slotegrator_transactions USING btree (action);
CREATE INDEX slotegrator_transactions_action_status_created_at_index ON public.slotegrator_transactions USING btree (action, status, created_at);
CREATE INDEX slotegrator_transactions_bet_id_id_index ON public.slotegrator_transactions USING btree (bet_id, id);
CREATE INDEX slotegrator_transactions_bet_id_index ON public.slotegrator_transactions USING btree (bet_id);
CREATE INDEX slotegrator_transactions_bet_transaction_id_index ON public.slotegrator_transactions USING btree (bet_transaction_id);
CREATE INDEX slotegrator_transactions_currency_code_index ON public.slotegrator_transactions USING btree (currency_code);
CREATE INDEX slotegrator_transactions_error_code_index ON public.slotegrator_transactions USING btree (error_code);
CREATE INDEX slotegrator_transactions_ledger_entry_id_index ON public.slotegrator_transactions USING btree (ledger_entry_id);
CREATE INDEX slotegrator_transactions_player_id_index ON public.slotegrator_transactions USING btree (player_id);
CREATE INDEX slotegrator_transactions_round_id_index ON public.slotegrator_transactions USING btree (round_id);
CREATE INDEX slotegrator_transactions_session_id_index ON public.slotegrator_transactions USING btree (session_id);
CREATE INDEX slotegrator_transactions_status_id_index ON public.slotegrator_transactions USING btree (status, id);
CREATE INDEX slotegrator_transactions_status_index ON public.slotegrator_transactions USING btree (status);
ALTER TABLE ONLY public.slotegrator_rollback_items
    ADD CONSTRAINT slotegrator_rollback_items_slotegrator_webhook_transaction_id_f FOREIGN KEY (slotegrator_webhook_transaction_id) REFERENCES public.slotegrator_transactions(id) ON DELETE CASCADE;
