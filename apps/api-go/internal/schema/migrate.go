// Package schema installs versioned PostgreSQL schemas on dedicated, empty databases.
package schema

import (
	"context"
	"crypto/sha256"
	"embed"
	"errors"
	"fmt"
	"net/mail"
	"strings"

	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"
	"golang.org/x/crypto/bcrypt"
)

//go:embed *.sql
var migrations embed.FS

var files = map[string][]string{
	"main":  {"main_001.sql", "main_002.sql", "shared_001.sql", "main_003.sql", "main_004.sql", "main_005.sql", "main_006.sql", "main_007.sql", "main_008.sql", "main_009.sql", "main_010.sql", "main_011.sql", "main_012.sql", "main_013.sql", "main_014.sql"},
	"slots": {"slots_001.sql", "shared_001.sql", "slots_002.sql", "slots_003.sql"},
}

type Bootstrap struct {
	Email          string
	Password       []byte
	Reader, Writer string
}

func checksum(name string) (string, string, error) {
	data, err := migrations.ReadFile(name)
	return string(data), fmt.Sprintf("%x", sha256.Sum256(data)), err
}

func Ready(ctx context.Context, p *pgxpool.Pool, kind string) error {
	rows, err := p.Query(ctx, "SELECT version,component,filename,sha256 FROM public.casino_migrations ORDER BY version")
	if err != nil {
		return err
	}
	defer rows.Close()
	seen := 0
	for rows.Next() {
		var version int
		var owner, name, digest string
		if err = rows.Scan(&version, &owner, &name, &digest); err != nil {
			return err
		}
		if seen >= len(files[kind]) || version != seen+1 || owner != kind || files[kind][seen] != name {
			return errors.New("schema version mismatch")
		}
		_, sum, err := checksum(name)
		if err != nil || digest != sum {
			return errors.New("schema checksum mismatch")
		}
		seen++
	}
	if err = rows.Err(); err != nil {
		return err
	}
	if seen == 0 || seen != len(files[kind]) {
		return errors.New("incomplete schema")
	}
	return nil
}

// Lock and preflight both schemas before creating either. Each database
// commits independently. A retry verifies checksums and finishes a partial install.
func Install(ctx context.Context, main, slots *pgxpool.Pool, b Bootstrap) error {
	if b.Reader == "" || b.Writer == "" || b.Reader == b.Writer {
		return errors.New("distinct database roles required")
	}
	a, err := main.Begin(ctx)
	if err != nil {
		return err
	}
	defer a.Rollback(context.Background())
	z, err := slots.Begin(ctx)
	if err != nil {
		return err
	}
	defer z.Rollback(context.Background())
	for _, db := range []pgx.Tx{a, z} {
		var locked bool
		if err = db.QueryRow(ctx, "SELECT pg_try_advisory_xact_lock(869471030)").Scan(&locked); err != nil {
			return err
		}
		if !locked {
			return errors.New("migration already running")
		}
		var roles int
		if err = db.QueryRow(ctx, `SELECT count(*) FROM pg_roles WHERE rolname IN ($1,$2) AND rolcanlogin AND NOT rolsuper AND NOT rolcreatedb AND NOT rolcreaterole AND rolname<>current_user`, b.Reader, b.Writer).Scan(&roles); err != nil {
			return err
		}
		if roles != 2 {
			return errors.New("provision separate non-privileged read and write users first")
		}
	}
	if err = installOne(ctx, a, "main", b); err != nil {
		return fmt.Errorf("main: %w", err)
	}
	if err = installOne(ctx, z, "slots", b); err != nil {
		return fmt.Errorf("slots: %w", err)
	}
	if err = z.Commit(ctx); err != nil {
		return err
	}
	return a.Commit(ctx)
}

func installOne(ctx context.Context, tx pgx.Tx, kind string, b Bootstrap) error {
	var marker, occupied bool
	if err := tx.QueryRow(ctx, `SELECT to_regclass('public.casino_migrations') IS NOT NULL,
 EXISTS(SELECT 1 FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname='public')
 OR EXISTS(SELECT 1 FROM pg_proc WHERE pronamespace='public'::regnamespace)
 OR EXISTS(SELECT 1 FROM pg_namespace WHERE nspname NOT IN ('information_schema','public') AND nspname !~ '^pg_')
 OR EXISTS(SELECT 1 FROM pg_type WHERE typnamespace='public'::regnamespace)`).Scan(&marker, &occupied); err != nil {
		return err
	}
	if !marker && occupied {
		return errors.New("refusing nonempty database")
	}
	if !marker {
		if _, err := tx.Exec(ctx, `CREATE TABLE public.casino_migrations(version int PRIMARY KEY,component text NOT NULL,filename text UNIQUE NOT NULL,sha256 text NOT NULL,applied_at timestamptz NOT NULL DEFAULT now())`); err != nil {
			return err
		}
	}
	var count int
	if err := tx.QueryRow(ctx, "SELECT count(*) FROM public.casino_migrations").Scan(&count); err != nil {
		return err
	}
	if count > len(files[kind]) || marker && count == 0 {
		return errors.New("unrecognized migration history")
	}
	for i, name := range files[kind] {
		sql, sum, err := checksum(name)
		if err != nil {
			return err
		}
		if i < count {
			var matches bool
			if err := tx.QueryRow(ctx, "SELECT component=$2 AND filename=$3 AND sha256=$4 FROM public.casino_migrations WHERE version=$1", i+1, kind, name, sum).Scan(&matches); err != nil {
				return err
			}
			if !matches {
				return fmt.Errorf("schema mismatch at %s", name)
			}
			continue
		}
		if _, err = tx.Exec(ctx, sql, pgx.QueryExecModeSimpleProtocol); err != nil {
			return fmt.Errorf("%s: %w", name, err)
		}
		if _, err = tx.Exec(ctx, "INSERT INTO public.casino_migrations(version,component,filename,sha256) VALUES ($1,$2,$3,$4)", i+1, kind, name, sum); err != nil {
			return err
		}
	}
	if !marker && kind == "main" {
		email := strings.ToLower(strings.TrimSpace(b.Email))
		addr, err := mail.ParseAddress(email)
		if err != nil || addr.Address != email || len(b.Password) < 12 || len(b.Password) > 72 {
			return errors.New("bootstrap requires a valid admin email and a 12 to 72 byte password")
		}
		hash, err := bcrypt.GenerateFromPassword(b.Password, bcrypt.DefaultCost)
		if err != nil {
			return err
		}
		if _, err = tx.Exec(ctx, `INSERT INTO users(email,email_verified_at,password,role,created_at,updated_at) VALUES($1,now(),$2,'admin',now(),now())`, email, string(hash)); err != nil {
			return err
		}
	}
	r, w := pgx.Identifier{b.Reader}.Sanitize(), pgx.Identifier{b.Writer}.Sanitize()
	for _, q := range []string{"REVOKE CREATE ON SCHEMA public FROM PUBLIC", "GRANT USAGE ON SCHEMA public TO " + r + "," + w, "GRANT SELECT ON ALL TABLES IN SCHEMA public TO " + r + "," + w, "GRANT INSERT,UPDATE,DELETE ON ALL TABLES IN SCHEMA public TO " + w, "REVOKE INSERT,UPDATE,DELETE ON public.casino_migrations FROM " + w, "GRANT USAGE,SELECT ON ALL SEQUENCES IN SCHEMA public TO " + w} {
		if _, err := tx.Exec(ctx, q); err != nil {
			return err
		}
	}
	if kind == "main" {
		_, err := tx.Exec(ctx, "REVOKE INSERT,UPDATE,DELETE ON public.casino_availability FROM "+w)
		return err
	}
	return nil
}
