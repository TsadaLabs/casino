package main

import (
	"crypto/rand"
	"encoding/json"
	"errors"
	"fmt"
	"net"
	"net/http"
	"open-casino/api-go/internal/version"
	"os"
	"strconv"
	"sync"
	"time"
)

type intent struct {
	Action, Current, ID, Plan, Channel string
	Actor, At                          int64
}
type agent struct {
	mu                            sync.Mutex
	op                            *operator
	owner                         int64
	target                        bundle
	phase, plan, message, channel string
	checked, scheduled            int64
}

func (a *agent) report() map[string]any {
	state := map[string]any{"channel": a.channel, "phase": a.phase, "current": a.op.current.Version, "checked_at": a.checked, "error": a.message}
	if a.target.Version != "" {
		state["release"] = map[string]any{"version": a.target.Version, "id": hash(a.target.Raw), "verified": true, "compatible": a.target.upgrade(a.op.current.Version), "minimum": a.target.Minimum}
	}
	if a.phase == "ready" {
		state["plan"] = a.plan
	}
	if a.scheduled != 0 {
		state["scheduled_at"] = a.scheduled
	}
	return state
}
func (a *agent) check(channel, current string) {
	tag, err := channelLatest(channel)
	var b bundle
	if err == nil && newer(tag, current) {
		b, err = fetch(tag, "")
	}
	a.mu.Lock()
	defer a.mu.Unlock()
	a.checked = time.Now().Unix()
	a.phase = "checked"
	a.target = bundle{}
	if err != nil {
		a.message = "Release verification failed."
		return
	}
	a.target = b
	if tag == "" || b.Version == "" {
		a.phase = "current"
	}
}
func (a *agent) prepare() {
	err := a.op.run(a.target.manifest, "config", "--quiet")
	if err == nil {
		err = a.op.run(a.target.manifest, "pull")
		if err == nil {
			err = a.op.preflight(a.op.current.manifest, false)
		}
	}
	a.mu.Lock()
	defer a.mu.Unlock()
	if err != nil {
		a.phase = "checked"
		a.message = "Unable to prepare images."
		return
	}
	var buf [24]byte
	rand.Read(buf[:])
	a.plan = fmt.Sprintf("%x", buf)
	a.phase = "ready"
}

type schedule struct {
	Target    bundle
	Current   string
	At, Owner int64
}

func (a *agent) submit(i intent) bool {
	if i.Current != a.op.current.Version || i.Actor <= 0 {
		return false
	}
	if i.Action == "status" {
		return true
	}
	if i.Actor != a.owner {
		return false
	}
	switch i.Action {
	case "check", "set_channel":
		if a.phase != "idle" && a.phase != "checked" && a.phase != "current" && a.phase != "ready" && a.phase != "completed" {
			return false
		}
		if i.Action == "set_channel" {
			if !version.ValidChannel(i.Channel) || atomic(a.op.path("update-channel"), []byte(i.Channel)) != nil {
				return false
			}
			a.channel = i.Channel
		}
		a.target = bundle{}
		a.checked = 0
		a.phase = "checking"
		a.plan = ""
		a.message = ""
		go a.check(a.channel, i.Current)
	case "prepare":
		if a.phase != "checked" || !version.Allowed(a.channel, a.target.Version) || i.ID != hash(a.target.Raw) || !a.target.upgrade(i.Current) {
			return false
		}
		a.phase = "preparing"
		a.message = ""
		go a.prepare()
	case "install":
		now := time.Now().Unix()
		if a.phase != "ready" || a.plan == "" || i.Plan != a.plan || i.At != 0 && (i.At <= now || i.At > now+604800) {
			return false
		}
		if i.At == 0 {
			i.At = now + 2
		}
		raw, err := json.Marshal(schedule{a.target, i.Current, i.At, a.owner})
		if err != nil || atomic(a.op.path("schedule.json"), raw) != nil {
			return false
		}
		a.scheduled = i.At
		a.plan = ""
		a.phase = "scheduled"
	case "cancel":
		if a.phase != "scheduled" || os.Remove(a.op.path("schedule.json")) != nil {
			return false
		}
		a.phase = "checked"
		a.scheduled = 0
	default:
		return false
	}
	return true
}
func (a *agent) ServeHTTP(w http.ResponseWriter, r *http.Request) {
	var i intent
	d := json.NewDecoder(http.MaxBytesReader(w, r.Body, 2048))
	d.DisallowUnknownFields()
	if r.Method != "POST" || r.URL.Path != "/" || d.Decode(&i) != nil {
		w.WriteHeader(400)
		return
	}
	a.mu.Lock()
	defer a.mu.Unlock()
	if !a.submit(i) {
		w.WriteHeader(409)
		return
	}
	state := a.report()
	if i.Actor != a.owner {
		delete(state, "plan")
	}
	json.NewEncoder(w).Encode(state)
}
func (a *agent) tick() {
	a.mu.Lock()
	if a.phase != "scheduled" || a.scheduled > time.Now().Unix() {
		a.mu.Unlock()
		return
	}
	if os.Remove(a.op.path("schedule.json")) != nil {
		a.phase = "recovery"
		a.mu.Unlock()
		return
	}
	a.phase = "draining"
	a.scheduled = 0
	a.mu.Unlock()
	err := a.op.apply(a.target, false, false)
	a.mu.Lock()
	defer a.mu.Unlock()
	if err != nil {
		a.phase = "recovery"
		a.message = "Check the host before resuming."
		return
	}
	a.op.current = a.target
	a.target = bundle{}
	a.phase = "completed"
}
func (o *operator) updateChannel() (string, error) {
	raw, err := os.ReadFile(o.path("update-channel"))
	if os.IsNotExist(err) {
		return version.Stable, nil
	}
	if err != nil {
		return "", err
	}
	if !version.ValidChannel(string(raw)) {
		return "", errors.New("invalid update channel")
	}
	return string(raw), nil
}

func (o *operator) serve() error {
	owner, err := strconv.ParseInt(o.config["CASINO_UPDATE_OWNER"], 10, 64)
	if err != nil || owner <= 0 {
		return errors.New("set CASINO_UPDATE_OWNER first")
	}
	channel, err := o.updateChannel()
	if err != nil {
		return err
	}
	a := agent{owner: owner, op: o, phase: "idle", channel: channel}
	if raw, err := os.ReadFile(o.path("schedule.json")); err == nil {
		var s schedule
		if json.Unmarshal(raw, &s) != nil || s.Target.verify("") != nil || !version.Allowed(channel, s.Target.Version) || s.Owner != owner || s.Current != o.current.Version || !s.Target.upgrade(s.Current) || s.At <= 0 {
			return rejected
		}
		a.target = s.Target
		a.scheduled = s.At
		a.phase = "scheduled"
	} else if !os.IsNotExist(err) {
		return err
	}
	if _, err = os.Stat(o.path("pending.json")); !os.IsNotExist(err) {
		a.phase = "recovery"
	}
	path := o.path("bridge/update.sock")
	if err = os.Remove(path); err != nil && !os.IsNotExist(err) {
		return err
	}
	l, err := net.Listen("unix", path)
	if err != nil {
		return err
	}
	defer l.Close()
	if err = os.Chown(path, 65534, -1); err != nil {
		return err
	}
	if err = os.Chmod(path, 0600); err != nil {
		return err
	}
	go func() {
		for {
			time.Sleep(time.Second)
			a.tick()
		}
	}()
	return (&http.Server{Handler: &a, ReadTimeout: 4 * time.Second, WriteTimeout: 4 * time.Second, MaxHeaderBytes: 4096}).Serve(l)
}
