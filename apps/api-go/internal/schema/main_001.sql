CREATE TABLE public.banner_placement_items (
    id bigint NOT NULL,
    banner_id bigint NOT NULL,
    placement_id bigint NOT NULL,
    sort_order integer DEFAULT 100 NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    starts_at timestamp(0) without time zone,
    ends_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.banner_placement_items_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.banner_placement_items_id_seq OWNED BY public.banner_placement_items.id;
CREATE TABLE public.banner_placements (
    id bigint NOT NULL,
    key character varying(191) NOT NULL,
    label character varying(255) NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    include_in_bootstrap boolean DEFAULT false NOT NULL,
    max_items integer,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.banner_placements_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.banner_placements_id_seq OWNED BY public.banner_placements.id;
CREATE TABLE public.banners (
    id bigint NOT NULL,
    title json NOT NULL,
    subtitle json,
    cta_label json,
    image_url character varying(2048) NOT NULL,
    link_type character varying(255) DEFAULT 'none'::character varying NOT NULL,
    link_target character varying(2048),
    bonus_id bigint,
    status character varying(255) DEFAULT 'draft'::character varying NOT NULL,
    starts_at timestamp(0) without time zone,
    ends_at timestamp(0) without time zone,
    audience character varying(255) DEFAULT 'all'::character varying NOT NULL,
    metadata json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    mobile_image_url character varying(2048),
    CONSTRAINT banners_audience_check CHECK (((audience)::text = ANY ((ARRAY['all'::character varying, 'guests'::character varying, 'authenticated'::character varying])::text[]))),
    CONSTRAINT banners_link_type_check CHECK (((link_type)::text = ANY ((ARRAY['none'::character varying, 'internal'::character varying, 'external'::character varying, 'bonus'::character varying, 'game'::character varying, 'category'::character varying])::text[]))),
    CONSTRAINT banners_status_check CHECK (((status)::text = ANY ((ARRAY['draft'::character varying, 'active'::character varying, 'inactive'::character varying])::text[])))
);
CREATE SEQUENCE public.banners_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.banners_id_seq OWNED BY public.banners.id;
CREATE TABLE public.bets (
    id bigint NOT NULL,
    player_id bigint NOT NULL,
    status character varying(32) DEFAULT 'open'::character varying NOT NULL,
    is_closed boolean DEFAULT false NOT NULL,
    close_reason character varying(64),
    has_final_flag boolean DEFAULT false NOT NULL,
    started_at timestamp(0) without time zone,
    last_transaction_at timestamp(0) without time zone,
    closed_at timestamp(0) without time zone,
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    provider_id bigint NOT NULL,
    currency_id bigint NOT NULL,
    game_id bigint,
    bet_minor bigint DEFAULT '0'::bigint NOT NULL,
    payout_minor bigint DEFAULT '0'::bigint NOT NULL,
    session_id bigint
);
CREATE SEQUENCE public.bets_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.bets_id_seq OWNED BY public.bets.id;
CREATE TABLE public.bonuses (
    id bigint NOT NULL,
    code character varying(191) NOT NULL,
    name character varying(191) NOT NULL,
    description text,
    type character varying(64) NOT NULL,
    status character varying(32) NOT NULL,
    currency_id bigint,
    amount_minor bigint,
    percentage numeric(7,2),
    max_bonus_amount_minor bigint,
    min_deposit_amount_minor bigint,
    wagering_multiplier numeric(8,2),
    validity_hours integer,
    bonus_config_json json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    wallet_mode character varying(64),
    bonus_mode character varying(64),
    win_mode character varying(64),
    completion_mode character varying(128),
    is_claimable boolean DEFAULT false NOT NULL
);
CREATE SEQUENCE public.bonuses_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.bonuses_id_seq OWNED BY public.bonuses.id;
CREATE TABLE public.casino_ranks (
    id bigint NOT NULL,
    code character varying(64) NOT NULL,
    name character varying(128) NOT NULL,
    threshold_xp bigint DEFAULT '0'::bigint NOT NULL,
    sort_order integer DEFAULT 0 NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    benefits json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    avatar_path character varying(512)
);
CREATE SEQUENCE public.casino_ranks_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.casino_ranks_id_seq OWNED BY public.casino_ranks.id;
CREATE TABLE public.catalog_sync_runs (
    id bigint NOT NULL,
    provider_id bigint NOT NULL,
    status character varying(32) NOT NULL,
    mode character varying(32) DEFAULT 'incremental'::character varying NOT NULL,
    per_page integer DEFAULT 250 NOT NULL,
    processed_items bigint DEFAULT '0'::bigint NOT NULL,
    total_items bigint DEFAULT '0'::bigint NOT NULL,
    failed_items bigint DEFAULT '0'::bigint NOT NULL,
    snapshot_cursor text,
    committed_cursor text,
    started_at timestamp(0) without time zone,
    finished_at timestamp(0) without time zone,
    cancelled_at timestamp(0) without time zone,
    heartbeat_at timestamp(0) without time zone,
    last_error text,
    meta jsonb,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.catalog_sync_runs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.catalog_sync_runs_id_seq OWNED BY public.catalog_sync_runs.id;
CREATE TABLE public.categories (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    slug character varying(255) NOT NULL,
    image_url character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    sort_order integer DEFAULT 100 NOT NULL
);
CREATE SEQUENCE public.categories_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.categories_id_seq OWNED BY public.categories.id;
CREATE TABLE public.category_game (
    category_id bigint NOT NULL,
    game_id bigint NOT NULL
);
CREATE TABLE public.countries (
    id bigint NOT NULL,
    code character varying(2) NOT NULL,
    name character varying(255) NOT NULL,
    phone_code character varying(8),
    is_restricted boolean DEFAULT false NOT NULL,
    is_enabled boolean DEFAULT true NOT NULL,
    sort_order integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.countries_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.countries_id_seq OWNED BY public.countries.id;
CREATE TABLE public.cpay_currencies (
    id bigint NOT NULL,
    cpay_currency_id character varying(64) NOT NULL,
    name character varying(64),
    title character varying(255),
    node_type character varying(64),
    currency_type character varying(64),
    main_currency_id character varying(64),
    replenish_minimum_value numeric(24,8),
    decimals integer,
    support_swap boolean DEFAULT false NOT NULL,
    support_multisend boolean DEFAULT false NOT NULL,
    support_recurring_payment boolean DEFAULT false NOT NULL,
    is_in_checkout boolean DEFAULT false NOT NULL,
    contract_address json,
    meta json,
    last_synced_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.cpay_currencies_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.cpay_currencies_id_seq OWNED BY public.cpay_currencies.id;
CREATE TABLE public.currencies (
    id bigint NOT NULL,
    code character varying(10) NOT NULL,
    name character varying(255) NOT NULL,
    symbol character varying(20),
    "precision" smallint DEFAULT '8'::smallint NOT NULL,
    is_default boolean DEFAULT false NOT NULL,
    is_enabled boolean DEFAULT true NOT NULL,
    sort_order integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.currencies_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.currencies_id_seq OWNED BY public.currencies.id;
CREATE TABLE public.deposit_requests (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    wallet_id bigint NOT NULL,
    currency_id bigint NOT NULL,
    provider_id bigint NOT NULL,
    provider_currency_route_id bigint NOT NULL,
    transaction_id bigint,
    payment_id bigint NOT NULL,
    status character varying(32) NOT NULL,
    amount_minor bigint NOT NULL,
    idempotency_key character varying(128) NOT NULL,
    requested_from character varying(255),
    requested_comment character varying(255),
    processed_at timestamp(0) without time zone,
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.deposit_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.deposit_requests_id_seq OWNED BY public.deposit_requests.id;
CREATE TABLE public.events (
    id bigint NOT NULL,
    event_id uuid NOT NULL,
    event_type character varying(128) NOT NULL,
    user_id bigint,
    "timestamp" timestamp(0) without time zone NOT NULL,
    event_details json,
    incident_id character varying(191),
    error_code character varying(64),
    provider_name character varying(64),
    source character varying(128),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.events_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.events_id_seq OWNED BY public.events.id;
CREATE TABLE public.exchange_rates (
    id bigint NOT NULL,
    base_currency_id bigint NOT NULL,
    quote_currency_id bigint NOT NULL,
    rate numeric(24,12) NOT NULL,
    fetched_at timestamp(0) without time zone NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.exchange_rates_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.exchange_rates_id_seq OWNED BY public.exchange_rates.id;
CREATE TABLE public.footer_links (
    id bigint NOT NULL,
    footer_section_id bigint NOT NULL,
    label jsonb NOT NULL,
    link_type character varying(20) NOT NULL,
    target jsonb NOT NULL,
    sort_order integer DEFAULT 0 NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT footer_links_link_type_check CHECK (((link_type)::text = ANY ((ARRAY['internal'::character varying, 'external'::character varying, 'email'::character varying])::text[])))
);
CREATE SEQUENCE public.footer_links_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.footer_links_id_seq OWNED BY public.footer_links.id;
CREATE TABLE public.footer_sections (
    id bigint NOT NULL,
    title jsonb NOT NULL,
    sort_order integer DEFAULT 0 NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.footer_sections_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.footer_sections_id_seq OWNED BY public.footer_sections.id;
CREATE TABLE public.frontend_sessions (
    id bigint NOT NULL,
    session_id uuid NOT NULL,
    visitor_id bigint NOT NULL,
    user_id bigint,
    started_at timestamp(0) without time zone NOT NULL,
    last_activity_at timestamp(0) without time zone NOT NULL,
    entry_url text,
    entry_path character varying(2048),
    entry_referrer text,
    entry_user_agent text,
    entry_accept_language character varying(255),
    entry_ip character varying(64),
    entry_country character varying(2),
    entry_cf_ray character varying(128),
    utm_source character varying(255),
    utm_medium character varying(255),
    utm_campaign character varying(255),
    utm_content character varying(255),
    utm_term character varying(255),
    gclid character varying(255),
    fbclid character varying(255),
    ttclid character varying(255),
    msclkid character varying(255),
    affiliate_code character varying(255),
    promo_code character varying(255),
    is_first_session_for_visitor boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.frontend_sessions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.frontend_sessions_id_seq OWNED BY public.frontend_sessions.id;
CREATE TABLE public.game_currency (
    game_id bigint NOT NULL,
    currency_id bigint NOT NULL
);
CREATE TABLE public.game_sessions (
    id bigint NOT NULL,
    user_id bigint,
    game_id bigint NOT NULL,
    currency_id bigint NOT NULL,
    session_type character varying(20) NOT NULL,
    redirect_url character varying(2048) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    status character varying(32) DEFAULT 'success'::character varying NOT NULL,
    error_code character varying(64),
    failed_at timestamp(0) without time zone
);
CREATE SEQUENCE public.game_sessions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.game_sessions_id_seq OWNED BY public.game_sessions.id;
CREATE TABLE public.games (
    id bigint NOT NULL,
    publisher_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    slug character varying(255) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    provider_id bigint,
    is_active boolean DEFAULT true NOT NULL,
    description text,
    game_type character varying(64)
);
CREATE SEQUENCE public.games_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.games_id_seq OWNED BY public.games.id;
CREATE TABLE public.gamingdbx_games (
    id bigint NOT NULL,
    uuid uuid NOT NULL,
    studio_uuid uuid NOT NULL,
    game_id bigint,
    last_seen_run_id bigint,
    is_game_managed boolean DEFAULT false NOT NULL,
    name character varying(255) NOT NULL,
    slug character varying(255) NOT NULL,
    public_slug character varying(255) NOT NULL,
    description text,
    game_type character varying(64),
    image_url character varying(2048),
    vertical_image_url character varying(2048),
    vertical_image_variants jsonb,
    is_active boolean DEFAULT true NOT NULL,
    source_updated_at timestamp(0) without time zone,
    synced_at timestamp(0) without time zone,
    tombstoned_at timestamp(0) without time zone,
    source_payload_hash character(64) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.gamingdbx_games_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.gamingdbx_games_id_seq OWNED BY public.gamingdbx_games.id;
CREATE TABLE public.gamingdbx_studios (
    id bigint NOT NULL,
    uuid uuid NOT NULL,
    publisher_id bigint,
    last_seen_run_id bigint,
    name character varying(255) NOT NULL,
    slug character varying(255) NOT NULL,
    about text,
    website_url character varying(2048),
    logo_url character varying(2048),
    logo_background_color character varying(32),
    social_links jsonb,
    is_active boolean DEFAULT true NOT NULL,
    source_updated_at timestamp(0) without time zone,
    synced_at timestamp(0) without time zone,
    tombstoned_at timestamp(0) without time zone,
    source_payload_hash character(64) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.gamingdbx_studios_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.gamingdbx_studios_id_seq OWNED BY public.gamingdbx_studios.id;
CREATE TABLE public.image_variants (
    id bigint NOT NULL,
    image_id bigint NOT NULL,
    width integer,
    height integer,
    url character varying(2048) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.image_variants_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.image_variants_id_seq OWNED BY public.image_variants.id;
CREATE TABLE public.images (
    id bigint NOT NULL,
    imageable_type character varying(255) NOT NULL,
    imageable_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    is_primary boolean DEFAULT false NOT NULL
);
CREATE SEQUENCE public.images_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.images_id_seq OWNED BY public.images.id;
CREATE TABLE public.languages (
    id bigint NOT NULL,
    code character varying(10) NOT NULL,
    name character varying(255) NOT NULL,
    native_name character varying(255),
    locale character varying(16) NOT NULL,
    is_default boolean DEFAULT false NOT NULL,
    is_enabled boolean DEFAULT true NOT NULL,
    sort_order integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.languages_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.languages_id_seq OWNED BY public.languages.id;
CREATE TABLE public.ledger_entries (
    id bigint NOT NULL,
    wallet_id bigint NOT NULL,
    transaction_id bigint NOT NULL,
    direction character varying(16) NOT NULL,
    amount_minor bigint NOT NULL,
    balance_before_minor bigint NOT NULL,
    balance_after_minor bigint NOT NULL,
    currency_id bigint NOT NULL,
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    user_bonus_id bigint,
    entry_type character varying(64) DEFAULT 'legacy'::character varying NOT NULL,
    reference_type character varying(64),
    reference_id bigint
);
CREATE SEQUENCE public.ledger_entries_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.ledger_entries_id_seq OWNED BY public.ledger_entries.id;
CREATE TABLE public.payments (
    id bigint NOT NULL,
    provider_id bigint NOT NULL,
    wallet_id bigint NOT NULL,
    user_id bigint NOT NULL,
    currency_id bigint NOT NULL,
    wallet_address_id bigint,
    provider_currency_route_id bigint,
    type character varying(32) NOT NULL,
    status character varying(32) DEFAULT 'pending'::character varying NOT NULL,
    amount_minor bigint NOT NULL,
    provider_payment_id character varying(255),
    provider_transaction_id character varying(255),
    idempotency_key character varying(128) NOT NULL,
    requested_network_code character varying(64),
    tx_hash character varying(255),
    from_address character varying(255),
    to_address character varying(255),
    confirmed_at timestamp(0) without time zone,
    failed_at timestamp(0) without time zone,
    request_payload json,
    response_payload json,
    callback_payload json,
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    amount character varying(255)
);
CREATE SEQUENCE public.payments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.payments_id_seq OWNED BY public.payments.id;
CREATE TABLE public.personal_access_tokens (
    id bigint NOT NULL,
    tokenable_type character varying(255) NOT NULL,
    tokenable_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    token character varying(64) NOT NULL,
    abilities text,
    last_used_at timestamp(0) without time zone,
    expires_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.personal_access_tokens_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.personal_access_tokens_id_seq OWNED BY public.personal_access_tokens.id;
CREATE TABLE public.provider_credentials (
    id bigint NOT NULL,
    provider_id bigint NOT NULL,
    name character varying(128) NOT NULL,
    value text NOT NULL,
    rotated_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.provider_credentials_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.provider_credentials_id_seq OWNED BY public.provider_credentials.id;
CREATE TABLE public.provider_currency_routes (
    id bigint NOT NULL,
    provider_id bigint NOT NULL,
    currency_id bigint NOT NULL,
    provider_currency_code character varying(64) NOT NULL,
    network_code character varying(64) NOT NULL,
    network_label character varying(128),
    direction character varying(16) DEFAULT 'both'::character varying NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    cpay_currency_id character varying(64)
);
CREATE SEQUENCE public.provider_currency_routes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.provider_currency_routes_id_seq OWNED BY public.provider_currency_routes.id;
CREATE TABLE public.providers (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    slug character varying(255) NOT NULL,
    type character varying(255) NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    config json,
    display_name character varying(255),
    deposit_description text,
    withdrawal_description text,
    display_icon character varying(255),
    sort_order integer DEFAULT 0 NOT NULL
);
CREATE SEQUENCE public.providers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.providers_id_seq OWNED BY public.providers.id;
CREATE TABLE public.publishers (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    slug character varying(255) NOT NULL,
    image_url character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    about text,
    website_url character varying(2048),
    logo_background_color character varying(32),
    social_links jsonb
);
CREATE SEQUENCE public.publishers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.publishers_id_seq OWNED BY public.publishers.id;
CREATE TABLE public.rank_currency_xp_rates (
    id bigint NOT NULL,
    currency_id bigint NOT NULL,
    xp_per_major_unit numeric(18,6) DEFAULT '1'::numeric NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.rank_currency_xp_rates_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.rank_currency_xp_rates_id_seq OWNED BY public.rank_currency_xp_rates.id;
CREATE TABLE public.rank_xp_entries (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    rank_id bigint,
    currency_id bigint,
    bet_id bigint,
    source_type character varying(64) NOT NULL,
    source_id bigint,
    xp_delta bigint DEFAULT '0'::bigint NOT NULL,
    awarded_wager_minor bigint DEFAULT '0'::bigint NOT NULL,
    xp_per_major_unit numeric(18,6) DEFAULT '1'::numeric NOT NULL,
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.rank_xp_entries_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.rank_xp_entries_id_seq OWNED BY public.rank_xp_entries.id;
CREATE TABLE public.rule_executions (
    id bigint NOT NULL,
    rule_id bigint NOT NULL,
    user_id bigint,
    event_id bigint,
    status character varying(32) NOT NULL,
    matched_at timestamp(0) without time zone,
    context_json json,
    error_message text,
    dedupe_key character varying(191),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.rule_executions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.rule_executions_id_seq OWNED BY public.rule_executions.id;
CREATE TABLE public.rule_tag_outcomes (
    id bigint NOT NULL,
    rule_id bigint NOT NULL,
    tag_id bigint NOT NULL,
    operation character varying(16) NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.rule_tag_outcomes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.rule_tag_outcomes_id_seq OWNED BY public.rule_tag_outcomes.id;
CREATE TABLE public.rules (
    id bigint NOT NULL,
    name character varying(191) NOT NULL,
    code character varying(191) NOT NULL,
    description text,
    entity_type character varying(64) DEFAULT 'user'::character varying NOT NULL,
    trigger_type character varying(64) DEFAULT 'event'::character varying NOT NULL,
    event_type character varying(128),
    conditions_json json NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    priority integer DEFAULT 100 NOT NULL,
    cooldown_seconds integer DEFAULT 0 NOT NULL,
    outcome_type character varying(64),
    outcome_payload_json json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone
);
CREATE SEQUENCE public.rules_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.rules_id_seq OWNED BY public.rules.id;
CREATE TABLE public.settings (
    id bigint NOT NULL,
    "group" character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    locked boolean DEFAULT false NOT NULL,
    payload json NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.settings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.settings_id_seq OWNED BY public.settings.id;
CREATE TABLE public.social_accounts (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    provider character varying(32) NOT NULL,
    provider_user_id character varying(255) NOT NULL,
    email character varying(255),
    avatar_url character varying(2048),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.social_accounts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.social_accounts_id_seq OWNED BY public.social_accounts.id;
CREATE TABLE public.tags (
    id bigint NOT NULL,
    code character varying(191) NOT NULL,
    name character varying(191) NOT NULL,
    description text,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone
);
CREATE SEQUENCE public.tags_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.tags_id_seq OWNED BY public.tags.id;
CREATE TABLE public.transactions (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    currency_id bigint NOT NULL,
    type character varying(32) NOT NULL,
    amount bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    wallet_id bigint,
    status character varying(32) DEFAULT 'confirmed'::character varying NOT NULL,
    idempotency_key character varying(128),
    meta json,
    transaction_scope character varying(16) DEFAULT 'cash'::character varying NOT NULL
);
CREATE SEQUENCE public.transactions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.transactions_id_seq OWNED BY public.transactions.id;
CREATE TABLE public.user_bonuses (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    bonus_id bigint NOT NULL,
    currency_id bigint NOT NULL,
    status character varying(32) NOT NULL,
    source_type character varying(32),
    source_id bigint,
    bonus_amount_minor bigint DEFAULT '0'::bigint NOT NULL,
    bonus_balance_minor bigint DEFAULT '0'::bigint NOT NULL,
    locked_winnings_minor bigint DEFAULT '0'::bigint NOT NULL,
    wagering_multiplier numeric(8,2),
    wagering_required_minor bigint DEFAULT '0'::bigint NOT NULL,
    wagering_completed_minor bigint DEFAULT '0'::bigint NOT NULL,
    activated_at timestamp(0) without time zone,
    expires_at timestamp(0) without time zone,
    completed_at timestamp(0) without time zone,
    cancelled_at timestamp(0) without time zone,
    cancel_reason character varying(255),
    snapshot_json json,
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    is_claimable boolean DEFAULT false NOT NULL
);
CREATE SEQUENCE public.user_bonuses_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.user_bonuses_id_seq OWNED BY public.user_bonuses.id;
CREATE TABLE public.user_rank_progress (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    rank_id bigint,
    lifetime_xp bigint DEFAULT '0'::bigint NOT NULL,
    rank_assigned_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.user_rank_progress_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.user_rank_progress_id_seq OWNED BY public.user_rank_progress.id;
CREATE TABLE public.user_tags (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    tag_id bigint NOT NULL,
    source_type character varying(32),
    source_id bigint,
    rule_execution_id bigint,
    assigned_at timestamp(0) without time zone,
    removed_at timestamp(0) without time zone,
    removed_source_type character varying(32),
    removed_source_id bigint,
    removed_rule_execution_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.user_tags_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.user_tags_id_seq OWNED BY public.user_tags.id;
CREATE TABLE public.users (
    id bigint NOT NULL,
    email character varying(255),
    email_verified_at timestamp(0) without time zone,
    password character varying(255),
    remember_token character varying(100),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    role character varying(255) DEFAULT 'player'::character varying NOT NULL,
    selected_wallet_id bigint,
    country_id bigint,
    username character varying(64),
    phone character varying(32),
    phone_verified_at timestamp(0) without time zone,
    terms_accepted_at timestamp(0) without time zone
);
CREATE SEQUENCE public.users_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.users_id_seq OWNED BY public.users.id;
CREATE TABLE public.visitors (
    id bigint NOT NULL,
    visitor_id uuid NOT NULL,
    first_seen_at timestamp(0) without time zone NOT NULL,
    last_seen_at timestamp(0) without time zone NOT NULL,
    first_user_agent text,
    first_ip character varying(64),
    first_country character varying(2),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.visitors_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.visitors_id_seq OWNED BY public.visitors.id;
CREATE TABLE public.wallet_addresses (
    id bigint NOT NULL,
    wallet_id bigint NOT NULL,
    provider_id bigint NOT NULL,
    provider_currency_route_id bigint NOT NULL,
    address character varying(255) NOT NULL,
    tag character varying(255),
    memo character varying(255),
    reference character varying(255),
    status character varying(32) DEFAULT 'active'::character varying NOT NULL,
    is_default boolean DEFAULT false NOT NULL,
    expires_at timestamp(0) without time zone,
    last_used_at timestamp(0) without time zone,
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.wallet_addresses_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.wallet_addresses_id_seq OWNED BY public.wallet_addresses.id;
CREATE TABLE public.wallets (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    currency_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    type character varying(16) DEFAULT 'funds'::character varying NOT NULL,
    balance_minor bigint DEFAULT '0'::bigint NOT NULL
);
CREATE SEQUENCE public.wallets_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.wallets_id_seq OWNED BY public.wallets.id;
CREATE TABLE public.webhook_inbox_events (
    id bigint NOT NULL,
    provider character varying(64) NOT NULL,
    deduplication_key character varying(64) NOT NULL,
    external_event_id character varying(191) NOT NULL,
    event_type character varying(64) NOT NULL,
    external_wallet_id character varying(191) NOT NULL,
    provider_transaction_id character varying(191),
    status character varying(32) DEFAULT 'pending'::character varying NOT NULL,
    receipt_count integer DEFAULT 1 NOT NULL,
    processing_attempts integer DEFAULT 0 NOT NULL,
    payload json NOT NULL,
    result json,
    last_error text,
    source_ip inet,
    user_agent text,
    first_received_at timestamp(0) without time zone NOT NULL,
    last_received_at timestamp(0) without time zone NOT NULL,
    processing_started_at timestamp(0) without time zone,
    processed_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.webhook_inbox_events_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.webhook_inbox_events_id_seq OWNED BY public.webhook_inbox_events.id;
CREATE TABLE public.withdrawal_requests (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    wallet_id bigint NOT NULL,
    currency_id bigint NOT NULL,
    provider_id bigint NOT NULL,
    provider_currency_route_id bigint NOT NULL,
    transaction_id bigint NOT NULL,
    payment_id bigint NOT NULL,
    status character varying(32) NOT NULL,
    amount_minor bigint NOT NULL,
    idempotency_key character varying(128) NOT NULL,
    requires_manual_approval boolean DEFAULT false NOT NULL,
    requested_to character varying(255),
    requested_comment character varying(255),
    approved_by bigint,
    approved_at timestamp(0) without time zone,
    rejected_by bigint,
    rejected_at timestamp(0) without time zone,
    rejection_reason text,
    processed_at timestamp(0) without time zone,
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE public.withdrawal_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.withdrawal_requests_id_seq OWNED BY public.withdrawal_requests.id;
ALTER TABLE ONLY public.banner_placement_items ALTER COLUMN id SET DEFAULT nextval('public.banner_placement_items_id_seq'::regclass);
ALTER TABLE ONLY public.banner_placements ALTER COLUMN id SET DEFAULT nextval('public.banner_placements_id_seq'::regclass);
ALTER TABLE ONLY public.banners ALTER COLUMN id SET DEFAULT nextval('public.banners_id_seq'::regclass);
ALTER TABLE ONLY public.bets ALTER COLUMN id SET DEFAULT nextval('public.bets_id_seq'::regclass);
ALTER TABLE ONLY public.bonuses ALTER COLUMN id SET DEFAULT nextval('public.bonuses_id_seq'::regclass);
ALTER TABLE ONLY public.casino_ranks ALTER COLUMN id SET DEFAULT nextval('public.casino_ranks_id_seq'::regclass);
ALTER TABLE ONLY public.catalog_sync_runs ALTER COLUMN id SET DEFAULT nextval('public.catalog_sync_runs_id_seq'::regclass);
ALTER TABLE ONLY public.categories ALTER COLUMN id SET DEFAULT nextval('public.categories_id_seq'::regclass);
ALTER TABLE ONLY public.countries ALTER COLUMN id SET DEFAULT nextval('public.countries_id_seq'::regclass);
ALTER TABLE ONLY public.cpay_currencies ALTER COLUMN id SET DEFAULT nextval('public.cpay_currencies_id_seq'::regclass);
ALTER TABLE ONLY public.currencies ALTER COLUMN id SET DEFAULT nextval('public.currencies_id_seq'::regclass);
ALTER TABLE ONLY public.deposit_requests ALTER COLUMN id SET DEFAULT nextval('public.deposit_requests_id_seq'::regclass);
ALTER TABLE ONLY public.events ALTER COLUMN id SET DEFAULT nextval('public.events_id_seq'::regclass);
ALTER TABLE ONLY public.exchange_rates ALTER COLUMN id SET DEFAULT nextval('public.exchange_rates_id_seq'::regclass);
ALTER TABLE ONLY public.footer_links ALTER COLUMN id SET DEFAULT nextval('public.footer_links_id_seq'::regclass);
ALTER TABLE ONLY public.footer_sections ALTER COLUMN id SET DEFAULT nextval('public.footer_sections_id_seq'::regclass);
ALTER TABLE ONLY public.frontend_sessions ALTER COLUMN id SET DEFAULT nextval('public.frontend_sessions_id_seq'::regclass);
ALTER TABLE ONLY public.game_sessions ALTER COLUMN id SET DEFAULT nextval('public.game_sessions_id_seq'::regclass);
ALTER TABLE ONLY public.games ALTER COLUMN id SET DEFAULT nextval('public.games_id_seq'::regclass);
ALTER TABLE ONLY public.gamingdbx_games ALTER COLUMN id SET DEFAULT nextval('public.gamingdbx_games_id_seq'::regclass);
ALTER TABLE ONLY public.gamingdbx_studios ALTER COLUMN id SET DEFAULT nextval('public.gamingdbx_studios_id_seq'::regclass);
ALTER TABLE ONLY public.image_variants ALTER COLUMN id SET DEFAULT nextval('public.image_variants_id_seq'::regclass);
ALTER TABLE ONLY public.images ALTER COLUMN id SET DEFAULT nextval('public.images_id_seq'::regclass);
ALTER TABLE ONLY public.languages ALTER COLUMN id SET DEFAULT nextval('public.languages_id_seq'::regclass);
ALTER TABLE ONLY public.ledger_entries ALTER COLUMN id SET DEFAULT nextval('public.ledger_entries_id_seq'::regclass);
ALTER TABLE ONLY public.payments ALTER COLUMN id SET DEFAULT nextval('public.payments_id_seq'::regclass);
ALTER TABLE ONLY public.personal_access_tokens ALTER COLUMN id SET DEFAULT nextval('public.personal_access_tokens_id_seq'::regclass);
ALTER TABLE ONLY public.provider_credentials ALTER COLUMN id SET DEFAULT nextval('public.provider_credentials_id_seq'::regclass);
ALTER TABLE ONLY public.provider_currency_routes ALTER COLUMN id SET DEFAULT nextval('public.provider_currency_routes_id_seq'::regclass);
ALTER TABLE ONLY public.providers ALTER COLUMN id SET DEFAULT nextval('public.providers_id_seq'::regclass);
ALTER TABLE ONLY public.publishers ALTER COLUMN id SET DEFAULT nextval('public.publishers_id_seq'::regclass);
ALTER TABLE ONLY public.rank_currency_xp_rates ALTER COLUMN id SET DEFAULT nextval('public.rank_currency_xp_rates_id_seq'::regclass);
ALTER TABLE ONLY public.rank_xp_entries ALTER COLUMN id SET DEFAULT nextval('public.rank_xp_entries_id_seq'::regclass);
ALTER TABLE ONLY public.rule_executions ALTER COLUMN id SET DEFAULT nextval('public.rule_executions_id_seq'::regclass);
ALTER TABLE ONLY public.rule_tag_outcomes ALTER COLUMN id SET DEFAULT nextval('public.rule_tag_outcomes_id_seq'::regclass);
ALTER TABLE ONLY public.rules ALTER COLUMN id SET DEFAULT nextval('public.rules_id_seq'::regclass);
ALTER TABLE ONLY public.settings ALTER COLUMN id SET DEFAULT nextval('public.settings_id_seq'::regclass);
ALTER TABLE ONLY public.social_accounts ALTER COLUMN id SET DEFAULT nextval('public.social_accounts_id_seq'::regclass);
ALTER TABLE ONLY public.tags ALTER COLUMN id SET DEFAULT nextval('public.tags_id_seq'::regclass);
ALTER TABLE ONLY public.transactions ALTER COLUMN id SET DEFAULT nextval('public.transactions_id_seq'::regclass);
ALTER TABLE ONLY public.user_bonuses ALTER COLUMN id SET DEFAULT nextval('public.user_bonuses_id_seq'::regclass);
ALTER TABLE ONLY public.user_rank_progress ALTER COLUMN id SET DEFAULT nextval('public.user_rank_progress_id_seq'::regclass);
ALTER TABLE ONLY public.user_tags ALTER COLUMN id SET DEFAULT nextval('public.user_tags_id_seq'::regclass);
ALTER TABLE ONLY public.users ALTER COLUMN id SET DEFAULT nextval('public.users_id_seq'::regclass);
ALTER TABLE ONLY public.visitors ALTER COLUMN id SET DEFAULT nextval('public.visitors_id_seq'::regclass);
ALTER TABLE ONLY public.wallet_addresses ALTER COLUMN id SET DEFAULT nextval('public.wallet_addresses_id_seq'::regclass);
ALTER TABLE ONLY public.wallets ALTER COLUMN id SET DEFAULT nextval('public.wallets_id_seq'::regclass);
ALTER TABLE ONLY public.webhook_inbox_events ALTER COLUMN id SET DEFAULT nextval('public.webhook_inbox_events_id_seq'::regclass);
ALTER TABLE ONLY public.withdrawal_requests ALTER COLUMN id SET DEFAULT nextval('public.withdrawal_requests_id_seq'::regclass);
ALTER TABLE ONLY public.banner_placement_items
    ADD CONSTRAINT banner_placement_items_banner_id_placement_id_unique UNIQUE (banner_id, placement_id);
ALTER TABLE ONLY public.banner_placement_items
    ADD CONSTRAINT banner_placement_items_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.banner_placements
    ADD CONSTRAINT banner_placements_key_unique UNIQUE (key);
ALTER TABLE ONLY public.banner_placements
    ADD CONSTRAINT banner_placements_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.banners
    ADD CONSTRAINT banners_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.bets
    ADD CONSTRAINT bets_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.bonuses
    ADD CONSTRAINT bonuses_code_unique UNIQUE (code);
ALTER TABLE ONLY public.bonuses
    ADD CONSTRAINT bonuses_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.casino_ranks
    ADD CONSTRAINT casino_ranks_code_unique UNIQUE (code);
ALTER TABLE ONLY public.casino_ranks
    ADD CONSTRAINT casino_ranks_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.catalog_sync_runs
    ADD CONSTRAINT catalog_sync_runs_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.categories
    ADD CONSTRAINT categories_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.categories
    ADD CONSTRAINT categories_slug_unique UNIQUE (slug);
ALTER TABLE ONLY public.category_game
    ADD CONSTRAINT category_game_pkey PRIMARY KEY (category_id, game_id);
ALTER TABLE ONLY public.countries
    ADD CONSTRAINT countries_code_unique UNIQUE (code);
ALTER TABLE ONLY public.countries
    ADD CONSTRAINT countries_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.cpay_currencies
    ADD CONSTRAINT cpay_currencies_cpay_currency_id_unique UNIQUE (cpay_currency_id);
ALTER TABLE ONLY public.cpay_currencies
    ADD CONSTRAINT cpay_currencies_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.currencies
    ADD CONSTRAINT currencies_code_unique UNIQUE (code);
ALTER TABLE ONLY public.currencies
    ADD CONSTRAINT currencies_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.deposit_requests
    ADD CONSTRAINT deposit_requests_payment_id_unique UNIQUE (payment_id);
ALTER TABLE ONLY public.deposit_requests
    ADD CONSTRAINT deposit_requests_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.deposit_requests
    ADD CONSTRAINT deposit_requests_provider_idempotency_unique UNIQUE (provider_id, idempotency_key);
ALTER TABLE ONLY public.deposit_requests
    ADD CONSTRAINT deposit_requests_transaction_id_unique UNIQUE (transaction_id);
ALTER TABLE ONLY public.events
    ADD CONSTRAINT events_event_id_unique UNIQUE (event_id);
ALTER TABLE ONLY public.events
    ADD CONSTRAINT events_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.exchange_rates
    ADD CONSTRAINT exchange_rates_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.footer_links
    ADD CONSTRAINT footer_links_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.footer_sections
    ADD CONSTRAINT footer_sections_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.frontend_sessions
    ADD CONSTRAINT frontend_sessions_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.frontend_sessions
    ADD CONSTRAINT frontend_sessions_session_id_unique UNIQUE (session_id);
ALTER TABLE ONLY public.game_currency
    ADD CONSTRAINT game_currency_pkey PRIMARY KEY (game_id, currency_id);
ALTER TABLE ONLY public.game_sessions
    ADD CONSTRAINT game_sessions_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.games
    ADD CONSTRAINT games_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.games
    ADD CONSTRAINT games_slug_unique UNIQUE (slug);
ALTER TABLE ONLY public.gamingdbx_games
    ADD CONSTRAINT gamingdbx_games_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.gamingdbx_games
    ADD CONSTRAINT gamingdbx_games_public_slug_unique UNIQUE (public_slug);
ALTER TABLE ONLY public.gamingdbx_games
    ADD CONSTRAINT gamingdbx_games_uuid_unique UNIQUE (uuid);
ALTER TABLE ONLY public.gamingdbx_studios
    ADD CONSTRAINT gamingdbx_studios_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.gamingdbx_studios
    ADD CONSTRAINT gamingdbx_studios_uuid_unique UNIQUE (uuid);
ALTER TABLE ONLY public.image_variants
    ADD CONSTRAINT image_variants_image_id_url_unique UNIQUE (image_id, url);
ALTER TABLE ONLY public.image_variants
    ADD CONSTRAINT image_variants_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.images
    ADD CONSTRAINT images_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.languages
    ADD CONSTRAINT languages_code_unique UNIQUE (code);
ALTER TABLE ONLY public.languages
    ADD CONSTRAINT languages_locale_unique UNIQUE (locale);
ALTER TABLE ONLY public.languages
    ADD CONSTRAINT languages_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.ledger_entries
    ADD CONSTRAINT ledger_entries_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_provider_type_idempotency_unique UNIQUE (provider_id, type, idempotency_key);
ALTER TABLE ONLY public.personal_access_tokens
    ADD CONSTRAINT personal_access_tokens_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.personal_access_tokens
    ADD CONSTRAINT personal_access_tokens_token_unique UNIQUE (token);
ALTER TABLE ONLY public.provider_credentials
    ADD CONSTRAINT provider_credentials_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.provider_credentials
    ADD CONSTRAINT provider_credentials_provider_id_name_unique UNIQUE (provider_id, name);
ALTER TABLE ONLY public.provider_currency_routes
    ADD CONSTRAINT provider_currency_routes_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.provider_currency_routes
    ADD CONSTRAINT provider_currency_routes_unique UNIQUE (provider_id, currency_id, provider_currency_code, network_code, direction);
ALTER TABLE ONLY public.providers
    ADD CONSTRAINT providers_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.providers
    ADD CONSTRAINT providers_slug_unique UNIQUE (slug);
ALTER TABLE ONLY public.publishers
    ADD CONSTRAINT publishers_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.publishers
    ADD CONSTRAINT publishers_slug_unique UNIQUE (slug);
ALTER TABLE ONLY public.rank_currency_xp_rates
    ADD CONSTRAINT rank_currency_xp_rates_currency_id_unique UNIQUE (currency_id);
ALTER TABLE ONLY public.rank_currency_xp_rates
    ADD CONSTRAINT rank_currency_xp_rates_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.rank_xp_entries
    ADD CONSTRAINT rank_xp_entries_bet_id_unique UNIQUE (bet_id);
ALTER TABLE ONLY public.rank_xp_entries
    ADD CONSTRAINT rank_xp_entries_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.rank_xp_entries
    ADD CONSTRAINT rank_xp_entries_source_unique UNIQUE (source_type, source_id);
ALTER TABLE ONLY public.rule_executions
    ADD CONSTRAINT rule_executions_dedupe_key_unique UNIQUE (dedupe_key);
ALTER TABLE ONLY public.rule_executions
    ADD CONSTRAINT rule_executions_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.rule_tag_outcomes
    ADD CONSTRAINT rule_tag_outcomes_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.rule_tag_outcomes
    ADD CONSTRAINT rule_tag_outcomes_rule_id_tag_id_operation_unique UNIQUE (rule_id, tag_id, operation);
ALTER TABLE ONLY public.rules
    ADD CONSTRAINT rules_code_unique UNIQUE (code);
ALTER TABLE ONLY public.rules
    ADD CONSTRAINT rules_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.settings
    ADD CONSTRAINT settings_group_name_unique UNIQUE ("group", name);
ALTER TABLE ONLY public.settings
    ADD CONSTRAINT settings_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.social_accounts
    ADD CONSTRAINT social_accounts_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.social_accounts
    ADD CONSTRAINT social_accounts_provider_provider_user_id_unique UNIQUE (provider, provider_user_id);
ALTER TABLE ONLY public.tags
    ADD CONSTRAINT tags_code_unique UNIQUE (code);
ALTER TABLE ONLY public.tags
    ADD CONSTRAINT tags_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.transactions
    ADD CONSTRAINT transactions_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.transactions
    ADD CONSTRAINT transactions_wallet_type_scope_idempotency_unique UNIQUE (wallet_id, type, transaction_scope, idempotency_key);
ALTER TABLE ONLY public.user_bonuses
    ADD CONSTRAINT user_bonuses_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.user_rank_progress
    ADD CONSTRAINT user_rank_progress_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.user_rank_progress
    ADD CONSTRAINT user_rank_progress_user_id_unique UNIQUE (user_id);
ALTER TABLE ONLY public.user_tags
    ADD CONSTRAINT user_tags_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_email_unique UNIQUE (email);
ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_phone_unique UNIQUE (phone);
ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_username_unique UNIQUE (username);
ALTER TABLE ONLY public.visitors
    ADD CONSTRAINT visitors_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.visitors
    ADD CONSTRAINT visitors_visitor_id_unique UNIQUE (visitor_id);
ALTER TABLE ONLY public.wallet_addresses
    ADD CONSTRAINT wallet_addresses_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.wallets
    ADD CONSTRAINT wallets_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.wallets
    ADD CONSTRAINT wallets_user_id_currency_id_type_unique UNIQUE (user_id, currency_id, type);
ALTER TABLE ONLY public.webhook_inbox_events
    ADD CONSTRAINT webhook_inbox_events_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.webhook_inbox_events
    ADD CONSTRAINT webhook_inbox_events_provider_deduplication_key_unique UNIQUE (provider, deduplication_key);
ALTER TABLE ONLY public.withdrawal_requests
    ADD CONSTRAINT withdrawal_requests_payment_id_unique UNIQUE (payment_id);
ALTER TABLE ONLY public.withdrawal_requests
    ADD CONSTRAINT withdrawal_requests_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.withdrawal_requests
    ADD CONSTRAINT withdrawal_requests_provider_idempotency_unique UNIQUE (provider_id, idempotency_key);
ALTER TABLE ONLY public.withdrawal_requests
    ADD CONSTRAINT withdrawal_requests_transaction_id_unique UNIQUE (transaction_id);
CREATE INDEX banner_placement_items_placement_id_is_active_sort_order_index ON public.banner_placement_items USING btree (placement_id, is_active, sort_order);
CREATE INDEX banner_placement_items_starts_at_ends_at_index ON public.banner_placement_items USING btree (starts_at, ends_at);
CREATE INDEX banner_placements_include_in_bootstrap_index ON public.banner_placements USING btree (include_in_bootstrap);
CREATE INDEX banner_placements_is_active_index ON public.banner_placements USING btree (is_active);
CREATE INDEX banners_audience_index ON public.banners USING btree (audience);
CREATE INDEX banners_ends_at_index ON public.banners USING btree (ends_at);
CREATE INDEX banners_link_type_index ON public.banners USING btree (link_type);
CREATE INDEX banners_starts_at_index ON public.banners USING btree (starts_at);
CREATE INDEX banners_status_index ON public.banners USING btree (status);
CREATE INDEX bets_bet_minor_index ON public.bets USING btree (bet_minor);
CREATE INDEX bets_close_reason_index ON public.bets USING btree (close_reason);
CREATE INDEX bets_closed_at_index ON public.bets USING btree (closed_at);
CREATE INDEX bets_currency_id_index ON public.bets USING btree (currency_id);
CREATE INDEX bets_game_id_index ON public.bets USING btree (game_id);
CREATE INDEX bets_is_closed_index ON public.bets USING btree (is_closed);
CREATE INDEX bets_last_transaction_at_index ON public.bets USING btree (last_transaction_at);
CREATE INDEX bets_payout_minor_index ON public.bets USING btree (payout_minor);
CREATE INDEX bets_player_last_tx_idx ON public.bets USING btree (player_id, last_transaction_at, id);
CREATE INDEX bets_provider_id_closed_last_tx_idx ON public.bets USING btree (provider_id, is_closed, last_transaction_at);
CREATE INDEX bets_provider_id_index ON public.bets USING btree (provider_id);
CREATE INDEX bets_provider_id_status_last_tx_idx ON public.bets USING btree (provider_id, status, last_transaction_at);
CREATE INDEX bets_session_id_index ON public.bets USING btree (session_id);
CREATE INDEX bets_started_at_index ON public.bets USING btree (started_at);
CREATE INDEX bets_status_index ON public.bets USING btree (status);
CREATE INDEX bonuses_currency_id_index ON public.bonuses USING btree (currency_id);
CREATE INDEX bonuses_status_type_index ON public.bonuses USING btree (status, type);
CREATE INDEX casino_ranks_active_threshold_idx ON public.casino_ranks USING btree (is_active, threshold_xp, id);
CREATE INDEX casino_ranks_is_active_index ON public.casino_ranks USING btree (is_active);
CREATE INDEX casino_ranks_sort_order_index ON public.casino_ranks USING btree (sort_order);
CREATE INDEX casino_ranks_threshold_xp_index ON public.casino_ranks USING btree (threshold_xp);
CREATE INDEX catalog_sync_runs_provider_id_created_at_index ON public.catalog_sync_runs USING btree (provider_id, created_at);
CREATE INDEX catalog_sync_runs_provider_id_status_index ON public.catalog_sync_runs USING btree (provider_id, status);
CREATE INDEX catalog_sync_runs_status_index ON public.catalog_sync_runs USING btree (status);
CREATE INDEX categories_sort_order_index ON public.categories USING btree (sort_order);
CREATE INDEX countries_is_enabled_sort_order_index ON public.countries USING btree (is_enabled, sort_order);
CREATE INDEX countries_is_restricted_index ON public.countries USING btree (is_restricted);
CREATE INDEX cpay_currencies_name_index ON public.cpay_currencies USING btree (name);
CREATE INDEX cpay_currencies_node_type_index ON public.cpay_currencies USING btree (node_type);
CREATE INDEX currencies_is_default_index ON public.currencies USING btree (is_default);
CREATE INDEX currencies_is_enabled_sort_order_index ON public.currencies USING btree (is_enabled, sort_order);
CREATE INDEX deposit_requests_provider_id_status_index ON public.deposit_requests USING btree (provider_id, status);
CREATE INDEX deposit_requests_status_created_at_index ON public.deposit_requests USING btree (status, created_at);
CREATE INDEX deposit_requests_user_id_status_index ON public.deposit_requests USING btree (user_id, status);
CREATE INDEX events_error_code_index ON public.events USING btree (error_code);
CREATE INDEX events_event_type_index ON public.events USING btree (event_type);
CREATE INDEX events_event_type_timestamp_index ON public.events USING btree (event_type, "timestamp");
CREATE INDEX events_incident_id_index ON public.events USING btree (incident_id);
CREATE INDEX events_incident_id_timestamp_index ON public.events USING btree (incident_id, "timestamp");
CREATE INDEX events_provider_name_index ON public.events USING btree (provider_name);
CREATE INDEX events_source_index ON public.events USING btree (source);
CREATE INDEX events_timestamp_index ON public.events USING btree ("timestamp");
CREATE INDEX exchange_rates_base_currency_id_quote_currency_id_fetched_at_in ON public.exchange_rates USING btree (base_currency_id, quote_currency_id, fetched_at);
CREATE INDEX exchange_rates_fetched_at_index ON public.exchange_rates USING btree (fetched_at);
CREATE INDEX footer_links_footer_section_id_sort_order_index ON public.footer_links USING btree (footer_section_id, sort_order);
CREATE INDEX footer_links_link_type_is_active_index ON public.footer_links USING btree (link_type, is_active);
CREATE INDEX footer_sections_is_active_sort_order_index ON public.footer_sections USING btree (is_active, sort_order);
CREATE INDEX frontend_sessions_last_activity_at_index ON public.frontend_sessions USING btree (last_activity_at);
CREATE INDEX frontend_sessions_started_at_index ON public.frontend_sessions USING btree (started_at);
CREATE INDEX frontend_sessions_user_id_index ON public.frontend_sessions USING btree (user_id);
CREATE INDEX frontend_sessions_visitor_id_index ON public.frontend_sessions USING btree (visitor_id);
CREATE INDEX frontend_sessions_visitor_id_started_at_index ON public.frontend_sessions USING btree (visitor_id, started_at);
CREATE INDEX game_sessions_error_code_index ON public.game_sessions USING btree (error_code);
CREATE INDEX game_sessions_failed_at_index ON public.game_sessions USING btree (failed_at);
CREATE INDEX game_sessions_game_id_currency_id_index ON public.game_sessions USING btree (game_id, currency_id);
CREATE INDEX game_sessions_status_index ON public.game_sessions USING btree (status);
CREATE INDEX game_sessions_user_id_session_type_index ON public.game_sessions USING btree (user_id, session_type);
CREATE INDEX games_game_type_index ON public.games USING btree (game_type);
CREATE INDEX games_is_active_index ON public.games USING btree (is_active);
CREATE INDEX gamingdbx_games_game_type_index ON public.gamingdbx_games USING btree (game_type);
CREATE INDEX gamingdbx_games_is_active_index ON public.gamingdbx_games USING btree (is_active);
CREATE INDEX gamingdbx_games_slug_index ON public.gamingdbx_games USING btree (slug);
CREATE INDEX gamingdbx_games_studio_uuid_index ON public.gamingdbx_games USING btree (studio_uuid);
CREATE INDEX gamingdbx_studios_is_active_index ON public.gamingdbx_studios USING btree (is_active);
CREATE INDEX gamingdbx_studios_slug_index ON public.gamingdbx_studios USING btree (slug);
CREATE INDEX image_variants_image_id_width_height_index ON public.image_variants USING btree (image_id, width, height);
CREATE INDEX images_imageable_type_imageable_id_index ON public.images USING btree (imageable_type, imageable_id);
CREATE UNIQUE INDEX images_one_primary_per_imageable ON public.images USING btree (imageable_type, imageable_id) WHERE (is_primary = true);
CREATE INDEX languages_is_default_index ON public.languages USING btree (is_default);
CREATE INDEX languages_is_enabled_sort_order_index ON public.languages USING btree (is_enabled, sort_order);
CREATE INDEX ledger_entries_entry_type_index ON public.ledger_entries USING btree (entry_type);
CREATE INDEX ledger_entries_reference_type_reference_id_index ON public.ledger_entries USING btree (reference_type, reference_id);
CREATE INDEX ledger_entries_transaction_id_index ON public.ledger_entries USING btree (transaction_id);
CREATE INDEX ledger_entries_user_bonus_id_index ON public.ledger_entries USING btree (user_bonus_id);
CREATE INDEX ledger_entries_wallet_id_created_at_index ON public.ledger_entries USING btree (wallet_id, created_at);
CREATE INDEX ledger_entries_wallet_id_id_index ON public.ledger_entries USING btree (wallet_id, id);
CREATE INDEX payments_provider_id_status_index ON public.payments USING btree (provider_id, status);
CREATE INDEX payments_provider_payment_id_index ON public.payments USING btree (provider_payment_id);
CREATE INDEX payments_provider_transaction_id_index ON public.payments USING btree (provider_transaction_id);
CREATE INDEX payments_tx_hash_index ON public.payments USING btree (tx_hash);
CREATE INDEX payments_user_id_status_index ON public.payments USING btree (user_id, status);
CREATE INDEX payments_wallet_id_status_index ON public.payments USING btree (wallet_id, status);
CREATE INDEX personal_access_tokens_tokenable_type_tokenable_id_index ON public.personal_access_tokens USING btree (tokenable_type, tokenable_id);
CREATE INDEX provider_currency_routes_cpay_currency_id_index ON public.provider_currency_routes USING btree (cpay_currency_id);
CREATE INDEX provider_currency_routes_currency_id_is_active_index ON public.provider_currency_routes USING btree (currency_id, is_active);
CREATE INDEX provider_currency_routes_provider_id_is_active_index ON public.provider_currency_routes USING btree (provider_id, is_active);
CREATE INDEX providers_is_active_index ON public.providers USING btree (is_active);
CREATE INDEX providers_sort_order_index ON public.providers USING btree (sort_order);
CREATE INDEX providers_type_index ON public.providers USING btree (type);
CREATE INDEX rank_xp_entries_source_type_index ON public.rank_xp_entries USING btree (source_type);
CREATE INDEX rank_xp_entries_user_id_idx ON public.rank_xp_entries USING btree (user_id, id);
CREATE INDEX rule_executions_matched_at_index ON public.rule_executions USING btree (matched_at);
CREATE INDEX rule_executions_rule_id_user_id_event_id_status_index ON public.rule_executions USING btree (rule_id, user_id, event_id, status);
CREATE INDEX rule_executions_status_index ON public.rule_executions USING btree (status);
CREATE INDEX rule_tag_outcomes_is_active_index ON public.rule_tag_outcomes USING btree (is_active);
CREATE INDEX rule_tag_outcomes_operation_index ON public.rule_tag_outcomes USING btree (operation);
CREATE INDEX rule_tag_outcomes_rule_id_is_active_index ON public.rule_tag_outcomes USING btree (rule_id, is_active);
CREATE INDEX rule_tag_outcomes_tag_id_is_active_index ON public.rule_tag_outcomes USING btree (tag_id, is_active);
CREATE INDEX rules_entity_type_index ON public.rules USING btree (entity_type);
CREATE INDEX rules_event_type_index ON public.rules USING btree (event_type);
CREATE INDEX rules_is_active_index ON public.rules USING btree (is_active);
CREATE INDEX rules_priority_index ON public.rules USING btree (priority);
CREATE INDEX rules_trigger_type_event_type_is_active_priority_index ON public.rules USING btree (trigger_type, event_type, is_active, priority);
CREATE INDEX rules_trigger_type_index ON public.rules USING btree (trigger_type);
CREATE INDEX social_accounts_user_id_provider_index ON public.social_accounts USING btree (user_id, provider);
CREATE INDEX tags_is_active_index ON public.tags USING btree (is_active);
CREATE INDEX transactions_currency_id_index ON public.transactions USING btree (currency_id);
CREATE INDEX transactions_transaction_scope_index ON public.transactions USING btree (transaction_scope);
CREATE INDEX transactions_type_index ON public.transactions USING btree (type);
CREATE INDEX transactions_user_id_index ON public.transactions USING btree (user_id);
CREATE INDEX transactions_wallet_id_created_at_index ON public.transactions USING btree (wallet_id, created_at);
CREATE UNIQUE INDEX user_bonuses_active_user_currency_unique ON public.user_bonuses USING btree (user_id, currency_id) WHERE ((status)::text = 'active'::text);
CREATE INDEX user_bonuses_bonus_id_index ON public.user_bonuses USING btree (bonus_id);
CREATE INDEX user_bonuses_expires_at_index ON public.user_bonuses USING btree (expires_at);
CREATE INDEX user_bonuses_source_type_source_id_index ON public.user_bonuses USING btree (source_type, source_id);
CREATE INDEX user_bonuses_user_id_currency_id_status_index ON public.user_bonuses USING btree (user_id, currency_id, status);
CREATE INDEX user_rank_progress_lifetime_xp_index ON public.user_rank_progress USING btree (lifetime_xp);
CREATE INDEX user_rank_progress_rank_xp_idx ON public.user_rank_progress USING btree (rank_id, lifetime_xp);
CREATE UNIQUE INDEX user_tags_active_unique ON public.user_tags USING btree (user_id, tag_id) WHERE (removed_at IS NULL);
CREATE INDEX user_tags_assigned_at_index ON public.user_tags USING btree (assigned_at);
CREATE INDEX user_tags_removed_at_index ON public.user_tags USING btree (removed_at);
CREATE INDEX user_tags_removed_rule_execution_id_index ON public.user_tags USING btree (removed_rule_execution_id);
CREATE INDEX user_tags_rule_execution_id_index ON public.user_tags USING btree (rule_execution_id);
CREATE INDEX user_tags_tag_id_removed_at_index ON public.user_tags USING btree (tag_id, removed_at);
CREATE INDEX user_tags_user_id_removed_at_index ON public.user_tags USING btree (user_id, removed_at);
CREATE INDEX wallet_addresses_provider_currency_route_id_status_index ON public.wallet_addresses USING btree (provider_currency_route_id, status);
CREATE INDEX wallet_addresses_provider_id_status_index ON public.wallet_addresses USING btree (provider_id, status);
CREATE INDEX wallet_addresses_wallet_id_status_index ON public.wallet_addresses USING btree (wallet_id, status);
CREATE INDEX wallets_currency_id_index ON public.wallets USING btree (currency_id);
CREATE INDEX webhook_inbox_events_provider_external_event_id_index ON public.webhook_inbox_events USING btree (provider, external_event_id);
CREATE INDEX webhook_inbox_events_provider_external_wallet_id_index ON public.webhook_inbox_events USING btree (provider, external_wallet_id);
CREATE INDEX webhook_inbox_events_provider_status_index ON public.webhook_inbox_events USING btree (provider, status);
CREATE INDEX webhook_inbox_events_provider_transaction_id_index ON public.webhook_inbox_events USING btree (provider_transaction_id);
CREATE INDEX withdrawal_requests_provider_id_status_index ON public.withdrawal_requests USING btree (provider_id, status);
CREATE INDEX withdrawal_requests_status_created_at_index ON public.withdrawal_requests USING btree (status, created_at);
CREATE INDEX withdrawal_requests_user_id_status_index ON public.withdrawal_requests USING btree (user_id, status);
ALTER TABLE ONLY public.banner_placement_items
    ADD CONSTRAINT banner_placement_items_banner_id_foreign FOREIGN KEY (banner_id) REFERENCES public.banners(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.banner_placement_items
    ADD CONSTRAINT banner_placement_items_placement_id_foreign FOREIGN KEY (placement_id) REFERENCES public.banner_placements(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.banners
    ADD CONSTRAINT banners_bonus_id_foreign FOREIGN KEY (bonus_id) REFERENCES public.bonuses(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.bets
    ADD CONSTRAINT bets_currency_id_foreign FOREIGN KEY (currency_id) REFERENCES public.currencies(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.bets
    ADD CONSTRAINT bets_game_id_foreign FOREIGN KEY (game_id) REFERENCES public.games(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.bets
    ADD CONSTRAINT bets_player_id_foreign FOREIGN KEY (player_id) REFERENCES public.users(id);
ALTER TABLE ONLY public.bets
    ADD CONSTRAINT bets_provider_id_foreign FOREIGN KEY (provider_id) REFERENCES public.providers(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.bets
    ADD CONSTRAINT bets_session_id_foreign FOREIGN KEY (session_id) REFERENCES public.game_sessions(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.bonuses
    ADD CONSTRAINT bonuses_currency_id_foreign FOREIGN KEY (currency_id) REFERENCES public.currencies(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.catalog_sync_runs
    ADD CONSTRAINT catalog_sync_runs_provider_id_foreign FOREIGN KEY (provider_id) REFERENCES public.providers(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.category_game
    ADD CONSTRAINT category_game_category_id_foreign FOREIGN KEY (category_id) REFERENCES public.categories(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.category_game
    ADD CONSTRAINT category_game_game_id_foreign FOREIGN KEY (game_id) REFERENCES public.games(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.deposit_requests
    ADD CONSTRAINT deposit_requests_currency_id_foreign FOREIGN KEY (currency_id) REFERENCES public.currencies(id) ON DELETE RESTRICT;
ALTER TABLE ONLY public.deposit_requests
    ADD CONSTRAINT deposit_requests_payment_id_foreign FOREIGN KEY (payment_id) REFERENCES public.payments(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.deposit_requests
    ADD CONSTRAINT deposit_requests_provider_currency_route_id_foreign FOREIGN KEY (provider_currency_route_id) REFERENCES public.provider_currency_routes(id) ON DELETE RESTRICT;
ALTER TABLE ONLY public.deposit_requests
    ADD CONSTRAINT deposit_requests_provider_id_foreign FOREIGN KEY (provider_id) REFERENCES public.providers(id) ON DELETE RESTRICT;
ALTER TABLE ONLY public.deposit_requests
    ADD CONSTRAINT deposit_requests_transaction_id_foreign FOREIGN KEY (transaction_id) REFERENCES public.transactions(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.deposit_requests
    ADD CONSTRAINT deposit_requests_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.deposit_requests
    ADD CONSTRAINT deposit_requests_wallet_id_foreign FOREIGN KEY (wallet_id) REFERENCES public.wallets(id) ON DELETE RESTRICT;
ALTER TABLE ONLY public.events
    ADD CONSTRAINT events_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.exchange_rates
    ADD CONSTRAINT exchange_rates_base_currency_id_foreign FOREIGN KEY (base_currency_id) REFERENCES public.currencies(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.exchange_rates
    ADD CONSTRAINT exchange_rates_quote_currency_id_foreign FOREIGN KEY (quote_currency_id) REFERENCES public.currencies(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.footer_links
    ADD CONSTRAINT footer_links_footer_section_id_foreign FOREIGN KEY (footer_section_id) REFERENCES public.footer_sections(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.frontend_sessions
    ADD CONSTRAINT frontend_sessions_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.frontend_sessions
    ADD CONSTRAINT frontend_sessions_visitor_id_foreign FOREIGN KEY (visitor_id) REFERENCES public.visitors(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.game_currency
    ADD CONSTRAINT game_currency_currency_id_foreign FOREIGN KEY (currency_id) REFERENCES public.currencies(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.game_currency
    ADD CONSTRAINT game_currency_game_id_foreign FOREIGN KEY (game_id) REFERENCES public.games(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.game_sessions
    ADD CONSTRAINT game_sessions_currency_id_foreign FOREIGN KEY (currency_id) REFERENCES public.currencies(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.game_sessions
    ADD CONSTRAINT game_sessions_game_id_foreign FOREIGN KEY (game_id) REFERENCES public.games(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.game_sessions
    ADD CONSTRAINT game_sessions_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.games
    ADD CONSTRAINT games_provider_id_foreign FOREIGN KEY (provider_id) REFERENCES public.providers(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.games
    ADD CONSTRAINT games_publisher_id_foreign FOREIGN KEY (publisher_id) REFERENCES public.publishers(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.gamingdbx_games
    ADD CONSTRAINT gamingdbx_games_game_id_foreign FOREIGN KEY (game_id) REFERENCES public.games(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.gamingdbx_games
    ADD CONSTRAINT gamingdbx_games_last_seen_run_id_foreign FOREIGN KEY (last_seen_run_id) REFERENCES public.catalog_sync_runs(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.gamingdbx_studios
    ADD CONSTRAINT gamingdbx_studios_last_seen_run_id_foreign FOREIGN KEY (last_seen_run_id) REFERENCES public.catalog_sync_runs(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.gamingdbx_studios
    ADD CONSTRAINT gamingdbx_studios_publisher_id_foreign FOREIGN KEY (publisher_id) REFERENCES public.publishers(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.image_variants
    ADD CONSTRAINT image_variants_image_id_foreign FOREIGN KEY (image_id) REFERENCES public.images(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.ledger_entries
    ADD CONSTRAINT ledger_entries_currency_id_foreign FOREIGN KEY (currency_id) REFERENCES public.currencies(id) ON DELETE RESTRICT;
ALTER TABLE ONLY public.ledger_entries
    ADD CONSTRAINT ledger_entries_transaction_id_foreign FOREIGN KEY (transaction_id) REFERENCES public.transactions(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.ledger_entries
    ADD CONSTRAINT ledger_entries_user_bonus_id_foreign FOREIGN KEY (user_bonus_id) REFERENCES public.user_bonuses(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.ledger_entries
    ADD CONSTRAINT ledger_entries_wallet_id_foreign FOREIGN KEY (wallet_id) REFERENCES public.wallets(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_currency_id_foreign FOREIGN KEY (currency_id) REFERENCES public.currencies(id) ON DELETE RESTRICT;
ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_provider_currency_route_id_foreign FOREIGN KEY (provider_currency_route_id) REFERENCES public.provider_currency_routes(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_provider_id_foreign FOREIGN KEY (provider_id) REFERENCES public.providers(id) ON DELETE RESTRICT;
ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_wallet_address_id_foreign FOREIGN KEY (wallet_address_id) REFERENCES public.wallet_addresses(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_wallet_id_foreign FOREIGN KEY (wallet_id) REFERENCES public.wallets(id) ON DELETE RESTRICT;
ALTER TABLE ONLY public.provider_credentials
    ADD CONSTRAINT provider_credentials_provider_id_foreign FOREIGN KEY (provider_id) REFERENCES public.providers(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.provider_currency_routes
    ADD CONSTRAINT provider_currency_routes_currency_id_foreign FOREIGN KEY (currency_id) REFERENCES public.currencies(id) ON DELETE RESTRICT;
ALTER TABLE ONLY public.provider_currency_routes
    ADD CONSTRAINT provider_currency_routes_provider_id_foreign FOREIGN KEY (provider_id) REFERENCES public.providers(id) ON DELETE RESTRICT;
ALTER TABLE ONLY public.rank_currency_xp_rates
    ADD CONSTRAINT rank_currency_xp_rates_currency_id_foreign FOREIGN KEY (currency_id) REFERENCES public.currencies(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.rank_xp_entries
    ADD CONSTRAINT rank_xp_entries_bet_id_foreign FOREIGN KEY (bet_id) REFERENCES public.bets(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.rank_xp_entries
    ADD CONSTRAINT rank_xp_entries_currency_id_foreign FOREIGN KEY (currency_id) REFERENCES public.currencies(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.rank_xp_entries
    ADD CONSTRAINT rank_xp_entries_rank_id_foreign FOREIGN KEY (rank_id) REFERENCES public.casino_ranks(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.rank_xp_entries
    ADD CONSTRAINT rank_xp_entries_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.rule_executions
    ADD CONSTRAINT rule_executions_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.rule_executions
    ADD CONSTRAINT rule_executions_rule_id_foreign FOREIGN KEY (rule_id) REFERENCES public.rules(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.rule_executions
    ADD CONSTRAINT rule_executions_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.rule_tag_outcomes
    ADD CONSTRAINT rule_tag_outcomes_rule_id_foreign FOREIGN KEY (rule_id) REFERENCES public.rules(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.rule_tag_outcomes
    ADD CONSTRAINT rule_tag_outcomes_tag_id_foreign FOREIGN KEY (tag_id) REFERENCES public.tags(id) ON DELETE RESTRICT;
ALTER TABLE ONLY public.social_accounts
    ADD CONSTRAINT social_accounts_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.transactions
    ADD CONSTRAINT transactions_currency_id_foreign FOREIGN KEY (currency_id) REFERENCES public.currencies(id) ON DELETE RESTRICT;
ALTER TABLE ONLY public.transactions
    ADD CONSTRAINT transactions_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.transactions
    ADD CONSTRAINT transactions_wallet_id_foreign FOREIGN KEY (wallet_id) REFERENCES public.wallets(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.user_bonuses
    ADD CONSTRAINT user_bonuses_bonus_id_foreign FOREIGN KEY (bonus_id) REFERENCES public.bonuses(id) ON DELETE RESTRICT;
ALTER TABLE ONLY public.user_bonuses
    ADD CONSTRAINT user_bonuses_currency_id_foreign FOREIGN KEY (currency_id) REFERENCES public.currencies(id) ON DELETE RESTRICT;
ALTER TABLE ONLY public.user_bonuses
    ADD CONSTRAINT user_bonuses_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.user_rank_progress
    ADD CONSTRAINT user_rank_progress_rank_id_foreign FOREIGN KEY (rank_id) REFERENCES public.casino_ranks(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.user_rank_progress
    ADD CONSTRAINT user_rank_progress_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.user_tags
    ADD CONSTRAINT user_tags_removed_rule_execution_id_foreign FOREIGN KEY (removed_rule_execution_id) REFERENCES public.rule_executions(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.user_tags
    ADD CONSTRAINT user_tags_rule_execution_id_foreign FOREIGN KEY (rule_execution_id) REFERENCES public.rule_executions(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.user_tags
    ADD CONSTRAINT user_tags_tag_id_foreign FOREIGN KEY (tag_id) REFERENCES public.tags(id) ON DELETE RESTRICT;
ALTER TABLE ONLY public.user_tags
    ADD CONSTRAINT user_tags_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_country_id_foreign FOREIGN KEY (country_id) REFERENCES public.countries(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_selected_wallet_id_foreign FOREIGN KEY (selected_wallet_id) REFERENCES public.wallets(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.wallet_addresses
    ADD CONSTRAINT wallet_addresses_provider_currency_route_id_foreign FOREIGN KEY (provider_currency_route_id) REFERENCES public.provider_currency_routes(id) ON DELETE RESTRICT;
ALTER TABLE ONLY public.wallet_addresses
    ADD CONSTRAINT wallet_addresses_provider_id_foreign FOREIGN KEY (provider_id) REFERENCES public.providers(id) ON DELETE RESTRICT;
ALTER TABLE ONLY public.wallet_addresses
    ADD CONSTRAINT wallet_addresses_wallet_id_foreign FOREIGN KEY (wallet_id) REFERENCES public.wallets(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.wallets
    ADD CONSTRAINT wallets_currency_id_foreign FOREIGN KEY (currency_id) REFERENCES public.currencies(id) ON DELETE RESTRICT;
ALTER TABLE ONLY public.wallets
    ADD CONSTRAINT wallets_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.withdrawal_requests
    ADD CONSTRAINT withdrawal_requests_approved_by_foreign FOREIGN KEY (approved_by) REFERENCES public.users(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.withdrawal_requests
    ADD CONSTRAINT withdrawal_requests_currency_id_foreign FOREIGN KEY (currency_id) REFERENCES public.currencies(id) ON DELETE RESTRICT;
ALTER TABLE ONLY public.withdrawal_requests
    ADD CONSTRAINT withdrawal_requests_payment_id_foreign FOREIGN KEY (payment_id) REFERENCES public.payments(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.withdrawal_requests
    ADD CONSTRAINT withdrawal_requests_provider_currency_route_id_foreign FOREIGN KEY (provider_currency_route_id) REFERENCES public.provider_currency_routes(id) ON DELETE RESTRICT;
ALTER TABLE ONLY public.withdrawal_requests
    ADD CONSTRAINT withdrawal_requests_provider_id_foreign FOREIGN KEY (provider_id) REFERENCES public.providers(id) ON DELETE RESTRICT;
ALTER TABLE ONLY public.withdrawal_requests
    ADD CONSTRAINT withdrawal_requests_rejected_by_foreign FOREIGN KEY (rejected_by) REFERENCES public.users(id) ON DELETE SET NULL;
ALTER TABLE ONLY public.withdrawal_requests
    ADD CONSTRAINT withdrawal_requests_transaction_id_foreign FOREIGN KEY (transaction_id) REFERENCES public.transactions(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.withdrawal_requests
    ADD CONSTRAINT withdrawal_requests_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;
ALTER TABLE ONLY public.withdrawal_requests
    ADD CONSTRAINT withdrawal_requests_wallet_id_foreign FOREIGN KEY (wallet_id) REFERENCES public.wallets(id) ON DELETE RESTRICT;
