package main

import (
	"bytes"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net/netip"
	"net/url"
	"os"
	"os/exec"
	"path/filepath"
	"regexp"
	"strings"
	"syscall"
	"time"
)

// Ingress is a host concern. These bindings stay on loopback.
const overlay = `services:
  casino-api:
    ports: ["127.0.0.1:18080:8080"]
    volumes: ["./bridge:/run/casino:ro"]
    environment:
      CASINO_UPDATE_OWNER:
      CASINO_IGSP_FILE:
      CASINO_PROVIDER_MASTER_KEY:
  casino-worker:
    environment:
      CASINO_PROVIDER_MASTER_KEY:
  casino-websocket:
    ports: ["127.0.0.1:18081:8080"]
  casino-player:
    ports: ["127.0.0.1:13000:3000"]
  casino-admin:
    ports: ["127.0.0.1:13001:3001"]
  database-client:
    profiles: [backup]
    image: postgres:17-alpine
    networks: [candidate]
    environment:
      PGDATABASE:
      PGHOST:
      PGPORT:
      PGUSER:
      PGPASSWORD:
      PGSSLMODE:
`

// Hosts with a separately managed database network can retain their
// existing Compose project, ingress ports and player service address.
var projectName = regexp.MustCompile(`^[a-z0-9][a-z0-9_-]{0,62}$`)

func (o *operator) hostConfig() (string, string, error) {
	project := o.config["CASINO_COMPOSE_PROJECT"]
	if project == "" {
		project = "casino-go"
	}
	if !projectName.MatchString(project) {
		return "", "", errors.New("invalid Compose project")
	}
	network, player := o.config["CASINO_EXTERNAL_NETWORK"], o.config["CASINO_PLAYER_IPV4"]
	if network == "" && player == "" {
		return project, overlay, nil
	}
	ip, err := netip.ParseAddr(player)
	if !projectName.MatchString(network) || err != nil || !ip.Is4() || !ip.IsPrivate() {
		return "", "", errors.New("external network and private player IPv4 address required together")
	}
	custom := strings.Replace(overlay, "  casino-player:\n", "  casino-player:\n    networks:\n      candidate:\n        ipv4_address: "+ip.String()+"\n", 1)
	return project, custom + "networks:\n  candidate:\n    external: true\n    name: \"" + network + "\"\n", nil
}

var envName = regexp.MustCompile(`^(CASINO_[A-Z0-9_]+|TERMII_[A-Z0-9_]+|RULES_ENGINE_ENABLED|MAIL_FROM_ADDRESS|MAIL_FROM_NAME)$`)
var dbName = regexp.MustCompile(`^[a-zA-Z_][a-zA-Z0-9_]{0,62}$`)

type operator struct {
	project string
	root    string
	config  map[string]string
	current bundle
	invoke  func(manifest, io.Reader, io.Writer, string, ...string) error
}

func atomic(path string, b []byte) error {
	f, err := os.CreateTemp(filepath.Dir(path), ".new-")
	if err != nil {
		return err
	}
	defer os.Remove(f.Name())
	if _, err = f.Write(b); err == nil {
		err = f.Sync()
	}
	closeErr := f.Close()
	if err != nil {
		return err
	}
	if closeErr != nil {
		return closeErr
	}
	return os.Rename(f.Name(), path)
}
func (o *operator) path(name string) string { return filepath.Join(o.root, name) }
func (o *operator) lock() (*os.File, error) {
	fi, err := os.Stat(o.root)
	if err != nil || !fi.IsDir() || fi.Mode().Perm()&0077 != 0 {
		return nil, errors.New("use a private operator directory (0700)")
	}
	f, err := os.OpenFile(o.path(".lock"), os.O_CREATE|os.O_RDWR, 0600)
	if err != nil {
		return nil, err
	}
	if syscall.Flock(int(f.Fd()), syscall.LOCK_EX|syscall.LOCK_NB) != nil {
		f.Close()
		return nil, errors.New("operator busy")
	}
	return f, nil
}
func (o *operator) readBundle(name string) (b bundle, err error) {
	raw, err := os.ReadFile(o.path(name))
	if err != nil {
		return b, err
	}
	if json.Unmarshal(raw, &b) != nil {
		return b, rejected
	}
	err = b.verify("")
	return b, err
}
func (o *operator) load() error {
	b, err := o.readBundle("installed.json")
	if err != nil && !os.IsNotExist(err) {
		return err
	}
	o.current = b
	p := o.path("operator.env")
	fi, err := os.Stat(p)
	if err != nil || !fi.Mode().IsRegular() || fi.Mode().Perm()&0077 != 0 {
		return errors.New("private operator.env required (0600)")
	}
	data, err := os.ReadFile(p)
	if err != nil {
		return err
	}
	o.config = map[string]string{}
	for _, line := range strings.Split(string(data), "\n") {
		if strings.HasPrefix(line, "#") || line == "" {
			continue
		}
		k, v, ok := strings.Cut(line, "=")
		_, dup := o.config[k]
		if !ok || dup || !envName.MatchString(k) || strings.ContainsAny(v, "\r\x00") {
			return errors.New("invalid or duplicate operator setting")
		}
		o.config[k] = v
	}
	if _, err = o.databases(); err != nil {
		return err
	}
	if err = os.MkdirAll(o.path("bridge"), 0755); err != nil {
		return err
	}
	if err = os.Chmod(o.path("bridge"), 0755); err != nil {
		return err
	}
	if err = atomic(o.path(composeFile), template); err != nil {
		return err
	}
	project, host, err := o.hostConfig()
	if err != nil {
		return err
	}
	o.project = project
	if err = atomic(o.path("host.yaml"), []byte(host)); err != nil {
		return err
	}
	o.invoke = o.compose
	return nil
}
func (o *operator) databases() ([]string, error) {
	main, slots := o.config["CASINO_MIGRATE_DSN"], o.config["CASINO_SLOTS_DATABASE"]
	u, err := url.Parse(main)
	if err != nil || (u.Scheme != "postgres" && u.Scheme != "postgresql") || u.Hostname() == "" || u.User.Username() == "" || !dbName.MatchString(slots) || !dbName.MatchString(strings.TrimPrefix(u.Path, "/")) || u.Path == "/"+slots || u.Query().Has("dbname") {
		return nil, errors.New("expected a PostgreSQL URL and a separate slots database")
	}
	for k := range u.Query() {
		if k != "sslmode" {
			return nil, errors.New("only sslmode is supported in migration URL query")
		}
	}
	u.Path = "/" + slots
	return []string{main, u.String()}, nil
}
func (o *operator) compose(m manifest, in io.Reader, out io.Writer, db string, args ...string) error {
	cmd := exec.Command("docker", append([]string{"compose", "-p", o.project, "--env-file", "/dev/null", "-f", composeFile, "-f", "host.yaml", "--profile", "backup"}, args...)...)
	cmd.Dir = o.root
	cmd.Stdin = in
	cmd.Stdout = out
	env := map[string]string{"PATH": os.Getenv("PATH"), "HOME": os.Getenv("HOME"), "PGDATABASE": db}
	if db != "" {
		u, err := url.Parse(db)
		if err != nil {
			return errors.New("invalid database URL")
		}
		env["PGDATABASE"] = strings.TrimPrefix(u.Path, "/")
		env["PGHOST"], env["PGPORT"] = u.Hostname(), u.Port()
		env["PGUSER"] = u.User.Username()
		env["PGPASSWORD"], _ = u.User.Password()
		env["PGSSLMODE"] = u.Query().Get("sslmode")
	}
	for k, v := range o.config {
		env[k] = v
	}
	env["CASINO_IMAGE"], env["CASINO_ADMIN_IMAGE"], env["CASINO_FRONTEND_IMAGE"], env["CASINO_VERSION"] = m.Images["api"], m.Images["admin"], m.Images["frontend"], m.Version
	for k, v := range env {
		cmd.Env = append(cmd.Env, k+"="+v)
	}
	if cmd.Run() != nil {
		return fmt.Errorf("compose %s failed", args[0])
	}
	return nil
}
func (o *operator) run(m manifest, args ...string) error { return o.invoke(m, nil, nil, "", args...) }

// Use the migration connection only for the short-lived database client.
func (o *operator) preflight(m manifest, fresh bool) error {
	dbs, err := o.databases()
	if err != nil {
		return err
	}
	for i, db := range dbs {
		query := "SELECT 1 / (NOT EXISTS (SELECT FROM pg_tables WHERE schemaname='public'))::int"
		if !fresh {
			kind := []string{"main", "slots"}[i]
			query = "SELECT 1 / (EXISTS(SELECT FROM public.casino_migrations WHERE component='" + kind + "'))::int"
			if i == 0 {
				query += "; SELECT 1 / (NOT EXISTS(SELECT FROM withdrawal_requests WHERE status='processing'))::int"
			}
		}
		if err = o.invoke(m, nil, nil, db, "run", "--rm", "-T", "--no-deps", "database-client", "psql", "-X", "-v", "ON_ERROR_STOP=1", "-c", query); err != nil {
			return errors.New("check both database targets, schema ownership and unsettled withdrawals")
		}
	}
	return nil
}
func (o *operator) backup(m manifest) error {
	dbs, err := o.databases()
	if err != nil {
		return err
	}
	if err = os.MkdirAll(o.path("backups"), 0700); err != nil {
		return err
	}
	dir, err := os.MkdirTemp(o.path("backups"), ".partial-")
	if err != nil {
		return err
	}
	for i, db := range dbs {
		f, err := os.OpenFile(filepath.Join(dir, []string{"main.dump", "slots.dump"}[i]), os.O_CREATE|os.O_EXCL|os.O_RDWR, 0600)
		if err != nil {
			return err
		}
		defer f.Close()
		if err = o.invoke(m, nil, f, db, "run", "--rm", "-T", "--no-deps", "database-client", "pg_dump", "-Fc"); err != nil {
			return err
		}
		if err = f.Sync(); err != nil {
			return err
		}
		if _, err = f.Seek(0, 0); err != nil {
			return err
		}
		if err = o.invoke(m, f, nil, "", "run", "--rm", "-T", "--no-deps", "database-client", "pg_restore", "--list"); err != nil {
			return err
		}
	}
	return os.Rename(dir, o.path("backups/"+time.Now().UTC().Format("20060102T150405.000000000Z")))
}

var services = []string{"casino-api", "casino-websocket", "casino-worker", "casino-scheduler", "casino-player", "casino-admin"}

func (o *operator) stop(m manifest) error {
	return o.run(m, append([]string{"stop", "-t", "60"}, services...)...)
}
func (o *operator) start(m manifest) error {
	if err := o.run(m, append([]string{"up", "-d", "--no-deps", "--wait", "--wait-timeout", "120", "--no-build", "--pull", "never"}, services...)...); err != nil {
		return err
	}
	for _, name := range services[4:] {
		port := "3000"
		if name == "casino-admin" {
			port = "3001"
		}
		for i := 0; ; i++ {
			if err := o.run(m, "exec", "-T", name, "wget", "-q", "-T", "5", "-O", "/dev/null", "http://127.0.0.1:"+port+"/"); err == nil {
				break
			} else if i == 19 {
				return err
			}
			time.Sleep(time.Second)
		}
	}
	return nil
}
func (o *operator) apply(b bundle, setup, resume bool) error {
	m, prev := b.manifest, o.current.manifest
	if (prev.Version == "") != setup || !setup && !m.upgrade(prev.Version) {
		return errors.New("incompatible installation or downgrade")
	}
	pending := o.path("pending.json")
	if p, err := o.readBundle("pending.json"); err == nil {
		if !resume || !bytes.Equal(p.Raw, b.Raw) {
			return errors.New("unfinished migration, use resume")
		}
	} else if !os.IsNotExist(err) || resume {
		return errors.New("missing or invalid pending release")
	}
	if err := o.run(m, "config", "--quiet"); err != nil {
		return err
	}
	if setup && !resume {
		var existing bytes.Buffer
		if err := o.invoke(m, nil, &existing, "", "ps", "-aq"); err != nil || existing.Len() != 0 {
			return errors.New("compose project already exists")
		}
	}
	if err := o.run(m, "pull"); err != nil {
		return err
	}
	if setup && !resume {
		if err := o.preflight(m, true); err != nil {
			return err
		}
	}
	raw, err := json.Marshal(b)
	if err != nil {
		return err
	}
	if !setup {
		if err = o.stop(prev); err != nil {
			return err
		}
		if !resume {
			if err = o.preflight(prev, false); err != nil {
				return errors.Join(err, o.start(prev))
			}
			if err = o.backup(prev); err != nil {
				return errors.Join(err, o.start(prev))
			}
		}
	}
	if !resume {
		if err = atomic(pending, raw); err != nil {
			if !setup {
				return errors.Join(err, o.start(prev))
			}
			return err
		}
	}
	if err = o.run(m, "run", "--rm", "-T", "--no-deps", "casino-migrate"); err != nil {
		return fmt.Errorf("%w, inspect databases and resume", err)
	}
	if err = o.start(m); err != nil {
		return errors.Join(err, o.stop(m))
	}
	return os.Rename(pending, o.path("installed.json"))
}
