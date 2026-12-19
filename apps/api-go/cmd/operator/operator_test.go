package main

import (
	"encoding/json"
	"errors"
	"io"
	"os"
	"path/filepath"
	"strings"
	"testing"
	"time"
)

func candidate(t *testing.T) bundle {
	t.Helper()
	b, err := fetch(first, "testdata")
	if err != nil {
		t.Fatal(err)
	}
	return b
}
func TestPublishedSignature(t *testing.T) {
	b := candidate(t)
	if b.Version != first || b.upgrade("v0.2.2") {
		t.Fatal("wrong installation policy")
	}
	if b.verify("v0.3.0") == nil {
		t.Fatal("tag substitution")
	}
	b.Raw[0] ^= 1
	if b.verify(first) == nil {
		t.Fatal("changed manifest")
	}
	b = candidate(t)
	b.Signature[0] ^= 1
	if b.verify(first) == nil {
		t.Fatal("changed signature")
	}
}
func TestCreate(t *testing.T) {
	b := candidate(t)
	source, out := t.TempDir(), t.TempDir()
	for _, n := range names {
		if err := os.WriteFile(filepath.Join(source, n), []byte(strings.Split(b.Images[n], "@")[1]), 0600); err != nil {
			t.Fatal(err)
		}
	}
	if err := create("v0.3.0", b.Revision, source, out); err != nil {
		t.Fatal(err)
	}
	var m manifest
	raw, err := os.ReadFile(filepath.Join(out, manifestFile))
	if err != nil || json.Unmarshal(raw, &m) != nil || m.validate("v0.3.0") != nil || !m.upgrade(first) || m.upgrade("v0.2.2") || m.upgrade(m.Version) {
		t.Fatal("upgrade policy")
	}
	m.Images["api"] = m.Images["frontend"]
	if m.validate(m.Version) == nil {
		t.Fatal("image substitution")
	}
	if create(first, b.Revision, source, out) == nil {
		t.Fatal("invalid minimum")
	}
}
func TestVersions(t *testing.T) {
	ordered := []string{"v0.2.2", first, "v0.3.0-rc.12", "v0.3.0", "v0.10.0", "v1.0.0"}
	for i, a := range ordered {
		for j, b := range ordered {
			if newer(a, b) != (i > j) {
				t.Errorf("%s vs %s", a, b)
			}
		}
	}
	for _, bad := range []string{"v0.3.0-rc.0", "v01.0.0", "v1.2.3/..", "stable", ""} {
		if semver.MatchString(bad) {
			t.Error(bad)
		}
	}
}
func testOperator(t *testing.T) (*operator, *[]string) {
	t.Helper()
	o := &operator{root: t.TempDir()}
	if err := os.Chmod(o.root, 0700); err != nil {
		t.Fatal(err)
	}
	if err := os.WriteFile(o.path("operator.env"), []byte("CASINO_MIGRATE_DSN=postgres://owner@db/main\nCASINO_SLOTS_DATABASE=slots\n"), 0600); err != nil {
		t.Fatal(err)
	}
	if err := o.load(); err != nil {
		t.Fatal(err)
	}
	var commands []string
	o.invoke = func(m manifest, in io.Reader, out io.Writer, db string, args ...string) error {
		commands = append(commands, strings.Join(args, " "))
		return nil
	}
	return o, &commands
}
func TestSetupInterrupted(t *testing.T) {
	o, _ := testOperator(t)
	lock, err := o.lock()
	if err != nil {
		t.Fatal(err)
	}
	defer lock.Close()
	if _, err = o.lock(); err == nil {
		t.Fatal("parallel install")
	}
	b := candidate(t)
	run := o.invoke
	o.invoke = func(m manifest, in io.Reader, out io.Writer, db string, args ...string) error {
		if args[len(args)-1] == "casino-migrate" {
			return errors.New("stop")
		}
		return nil
	}
	if o.apply(b, true, false) == nil {
		t.Fatal("migrate failure ignored")
	}
	if _, err = os.Stat(o.path("installed.json")); !os.IsNotExist(err) {
		t.Fatal("premature activation")
	}
	o.invoke = run
	p, err := o.readBundle("pending.json")
	if err != nil || p.Version != first {
		t.Fatal("missing recovery metadata")
	}
	if o.apply(b, true, false) == nil {
		t.Fatal("ignored pending migration")
	}
	if err = o.apply(p, true, true); err != nil {
		t.Fatal(err)
	}
	if err = o.load(); err != nil || o.current.Version != first {
		t.Fatal("state not committed")
	}
	if o.apply(b, true, false) == nil || o.apply(b, false, false) == nil {
		t.Fatal("reinstallation")
	}
}
func TestBackupBeforeMigration(t *testing.T) {
	o, calls := testOperator(t)
	o.current = candidate(t)
	next := candidate(t)
	next.Version = "v0.3.0"
	next.Installation = "go-only"
	next.Minimum = first
	if err := o.apply(next, false, false); err != nil {
		t.Fatal(err)
	}
	log := strings.Join(*calls, "\n")
	if strings.Count(log, "pg_dump") != 2 || strings.Count(log, "pg_restore") != 2 || strings.Index(log, "stop") > strings.Index(log, "pg_dump") || strings.LastIndex(log, "pg_restore") > strings.Index(log, "casino-migrate") {
		t.Fatal(log)
	}
}
func TestBackupFailure(t *testing.T) {
	o, calls := testOperator(t)
	o.current = candidate(t)
	next := candidate(t)
	next.Version = "v0.3.0"
	next.Installation = "go-only"
	next.Minimum = first
	invoke := o.invoke
	o.invoke = func(m manifest, in io.Reader, out io.Writer, db string, args ...string) error {
		if strings.Contains(strings.Join(args, " "), "pg_dump") {
			return errors.New("backup failed")
		}
		return invoke(m, in, out, db, args...)
	}
	if o.apply(next, false, false) == nil {
		t.Fatal("backup error ignored")
	}
	log := strings.Join(*calls, "\n")
	if strings.Contains(log, "casino-migrate") || !strings.Contains(log, "up -d") {
		t.Fatal(log)
	}
}
func TestAgentScope(t *testing.T) {
	o, _ := testOperator(t)
	o.current = candidate(t)
	a := agent{owner: 1, op: o, phase: "ready", plan: "nonce"}
	i := intent{Actor: 2, Action: "install", Current: first, Plan: "nonce"}
	if a.submit(i) {
		t.Fatal("wrong owner")
	}
	i.Actor = 1
	i.At = time.Now().Unix() - 10
	if a.submit(i) {
		t.Fatal("past schedule")
	}
	i.At = 0
	i.Plan = "invalid"
	if a.submit(i) {
		t.Fatal("wrong plan")
	}
	i.Plan = "nonce"
	if !a.submit(i) || a.submit(i) {
		t.Fatal("replayed plan")
	}
	i.Action = "cancel"
	if !a.submit(i) || a.submit(i) {
		t.Fatal("cancel")
	}
}

func TestExistingNetwork(t *testing.T) {
	o, _ := testOperator(t)
	p, y, err := o.hostConfig()
	if err != nil || p != "casino-go" || y != overlay {
		t.Fatal("default changed")
	}
	o.config["CASINO_COMPOSE_PROJECT"] = "existing-go"
	o.config["CASINO_EXTERNAL_NETWORK"] = "existing-go_candidate"
	if _, _, err = o.hostConfig(); err == nil {
		t.Fatal("missing IP")
	}
	o.config["CASINO_PLAYER_IPV4"] = "172.20.30.10"
	p, y, err = o.hostConfig()
	if err != nil || p != "existing-go" || !strings.Contains(y, "external: true") || !strings.Contains(y, "ipv4_address: 172.20.30.10") {
		t.Fatal("existing deployment")
	}
	for _, k := range []string{"CASINO_COMPOSE_PROJECT", "CASINO_EXTERNAL_NETWORK", "CASINO_PLAYER_IPV4"} {
		old := o.config[k]
		o.config[k] = "bad\nname"
		if _, _, err = o.hostConfig(); err == nil {
			t.Error(k)
		}
		o.config[k] = old
	}
}
