INSERT INTO settings ("group",name,payload,created_at,updated_at) VALUES
('lobby','favorites_enabled','true',now(),now()),
('lobby','favorites_order','2',now(),now()),
('lobby','favorites_games_limit','10',now(),now())
ON CONFLICT ("group",name) DO NOTHING;
