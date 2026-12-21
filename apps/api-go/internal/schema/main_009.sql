-- Keep ownership on individual imported relations and artwork. Existing rows are local.
ALTER TABLE publishers ALTER COLUMN image_url TYPE varchar(2048);
ALTER TABLE games ALTER COLUMN game_type TYPE varchar(100);
ALTER TABLE gamingdbx_games ALTER COLUMN game_type TYPE varchar(100),
    ADD COLUMN category_codes text[] NOT NULL DEFAULT '{}';
ALTER TABLE gamingdbx_studios ADD COLUMN is_publisher_managed boolean NOT NULL DEFAULT false;
ALTER TABLE categories ADD COLUMN gamingdbx_code varchar(100) UNIQUE;
ALTER TABLE category_game ADD COLUMN from_gamingdbx boolean NOT NULL DEFAULT false;
CREATE INDEX category_game_game_index ON category_game(game_id);
ALTER TABLE images ADD COLUMN gamingdbx_format text;
CREATE UNIQUE INDEX gamingdbx_image_format ON images(imageable_type,imageable_id,gamingdbx_format)
    WHERE gamingdbx_format IS NOT NULL;
CREATE INDEX gamingdbx_game_link ON gamingdbx_games(game_id);
CREATE INDEX gamingdbx_publisher_link ON gamingdbx_studios(publisher_id);
