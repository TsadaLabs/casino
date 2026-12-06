\getenv app_password APP_PASSWORD
SELECT format('CREATE ROLE casino_app LOGIN PASSWORD %L', :'app_password')
WHERE NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'casino_app') \gexec
SELECT format('CREATE DATABASE %I OWNER casino_app', name)
FROM (VALUES ('casino'), ('casino_slotegrator')) AS databases(name)
WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = name) \gexec
