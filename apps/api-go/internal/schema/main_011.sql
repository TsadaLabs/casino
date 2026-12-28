CREATE TABLE player_game_favorites (
    user_id bigint NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    game_id bigint NOT NULL REFERENCES games(id) ON DELETE CASCADE,
    created_at timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (user_id, game_id)
);
CREATE INDEX player_game_favorites_recent ON player_game_favorites (user_id, created_at DESC, game_id DESC);
CREATE INDEX player_game_favorites_game ON player_game_favorites (game_id);

-- A retried UI signal is unique only within its authenticated account.
CREATE UNIQUE INDEX favorites_ui_request ON events (user_id, (event_details->>'request_id'))
    WHERE source='favorites_ui';
