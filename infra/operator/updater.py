"""Local-only release monitor and update supervisor."""
import fcntl
import json
import os
from pathlib import Path
import secrets
import socketserver
import sys
import threading
import time

from deployment import Blocked, Deployment, Recovery, write
from releases import latest, version

ROOT = Path("/srv/tsada")
PHASES = {
    "downloading": "Checking release images",
    "draining": "Waiting for active operations to finish",
    "backup": "Backing up both databases",
    "backed_up": "Checking the migration plan",
    "migrating": "Applying migrations",
    "starting": "Starting the new version",
    "health": "Checking services",
    "rollback": "Restoring the previous application",
    "completed": "Update complete",
    "failed": "Update stopped",
    "recovery": "Maintenance in progress. Operator intervention required",
}
ACTIVE = set(PHASES) - {"completed", "failed", "recovery"}


def now():
    return int(time.time())


class Updater:
    def __init__(self, root):
        self.root = root
        self.setup = root / "setup"
        self.path = root / "updates.json"
        self.lock = threading.RLock()
        self.state = json.loads(self.path.read_text()) if self.path.is_file() else {"phase": "idle", "history": []}
        if self.state["phase"] in ACTIVE or (self.closed() and self.state["phase"] != "recovery"):
            self.finish("recovery", "Interrupted deployment. Inspect both databases and services before reopening.")
        elif self.state["phase"] in ("checking", "preparing", "ready"):
            self.change("idle", checked_at=0, plan=None)

    def closed(self):
        return any((self.root / name).exists() for name in ("progress/closed", "control/closed", "control/draining"))

    def change(self, phase, **fields):
        with self.lock:
            self.state.update(phase=phase, **fields)
            write(self.path, json.dumps(self.state))
            if phase in PHASES:
                refresh = '<meta http-equiv="refresh" content="4">' if phase in ACTIVE else ""
                page = ('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width">'
                        + refresh + '<title>Tsada maintenance</title><style>body{font:16px system-ui;'
                        'max-width:36rem;margin:14vh auto;padding:1rem;color-scheme:light dark}'
                        'h1{font-size:1.6rem}</style><strong>TSADA</strong><h1>' + PHASES[phase] + '</h1>'
                        + ('<p>Updates automatically</p>' if refresh else '<a href="/settings/updates">Return to dashboard</a>'))
                write(self.root / "progress/status.html", page)

    def finish(self, phase, message=""):
        with self.lock:
            entry = {key: self.state.get(key) for key in ("actor", "current", "target", "started_at", "backup")}
            entry.update(result=phase, finished_at=now(), stage=self.state["phase"], message=message)
            self.change(phase, error=message, plan=None, scheduled_at=None, history=[entry, *self.state["history"]][:30])

    def owner(self):
        path = self.root / "control/owner"
        return int(path.read_text()) if path.exists() else None

    def request(self, data):
        with self.lock:
            action = data["action"]
            state = self.state
            if action == "status":
                return dict(state)
            if state["phase"] in ACTIVE | {"checking", "preparing", "recovery"}:
                raise Blocked("Updater is busy or requires manual recovery.")
            if action != "check" and (not self.owner() or data.get("actor") != self.owner()):
                raise Blocked("Only the configured owner may manage updates.")
            if state["phase"] == "scheduled":
                if action != "cancel":
                    raise Blocked("Cancel the scheduled update before changing it.")
                self.finish("cancelled")
            elif action == "check":
                if state["phase"] == "ready" and data.get("actor") != self.owner():
                    raise Blocked("The owner is confirming an installation.")
                self.launch("checking", "check", checked_at=now(), plan=None)
            elif action == "prepare":
                release = state.get("release")
                current = data["current"]
                if not release or not release["verified"] or release["id"] != data.get("id"):
                    raise Blocked("Check for a signed release first.")
                if version(current) >= version(release["version"]):
                    raise Blocked("This release is not newer.")
                self.launch("preparing", "prepare", plan=None, backup=None, current=current, target=release["version"],
                            actor=data["actor"])
            elif action == "install":
                if (state["phase"] != "ready" or not state.get("plan") or state["plan"] != data.get("plan")
                        or data.get("current") != state["current"] or state["expires_at"] <= now()):
                    raise Blocked("Repeat preflight before confirming this release.")
                at = data.get("at")
                if at is not None:
                    if type(at) is not int or not now() < at <= now() + 7 * 86400:
                        raise Blocked("Choose a time within the next seven days.")
                    self.change("scheduled", scheduled_at=at, plan=None, started_at=now())
                else:
                    self.launch("downloading", "install", plan=None, started_at=now())
            else:
                raise Blocked("Invalid updater action.")
            return dict(state)

    def tick(self):
        with self.lock:
            state = self.state
            if state["phase"] == "scheduled" and state["scheduled_at"] <= now():
                if now() - state["scheduled_at"] > 300 or self.owner() != state["actor"]:
                    self.finish("cancelled", "Maintenance window missed or owner changed.")
                else:
                    self.launch("downloading", "install", started_at=now())
            elif state["phase"] not in ACTIVE | {"checking", "preparing", "scheduled", "recovery"}:
                if state["phase"] == "ready" and state["expires_at"] <= now():
                    self.change("idle", plan=None)
                if state["phase"] != "ready" and now() - state.get("checked_at", 0) >= 21600:
                    self.request({"action": "check"})

    def launch(self, phase, action, **fields):
        self.change(phase, error="", **fields)
        self.worker = threading.Thread(target=self.execute, args=(action,), daemon=True)
        self.worker.start()

    def execute(self, action):
        try:
            with (self.setup / ".lock").open("a") as lock:
                if action != "check":
                    fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
                release = latest(self.setup)
                if action == "check":
                    self.change("idle", release=release, checked_at=now())
                    return
                if not release["verified"] or release["id"] != self.state["release"]["id"]:
                    raise Blocked("Release changed. Check for updates again.")
                deployment = Deployment(self.root, self.state["current"], release, self.change, self.state["actor"])
                if action == "prepare":
                    count = deployment.prepare()
                    self.change("ready", migrations=count, plan=secrets.token_hex(24), expires_at=now() + 900)
                    return
                deployment.install(self.state["migrations"])
                self.finish("completed")
        except Exception as exc:
            phase = self.state["phase"]
            print(f"Updater {phase}: {type(exc).__name__}", flush=True)
            message = str(exc) if isinstance(exc, Blocked) else f"Operation failed during {phase}. Check the host."
            if action == "install":
                self.finish("recovery" if isinstance(exc, Recovery) or self.closed() else "failed", message)
            else:
                self.change("failed", error=message, plan=None, release=None if action == "check" else self.state["release"])


class Handler(socketserver.StreamRequestHandler):
    def handle(self):
        self.connection.settimeout(3)
        try:
            data = json.loads(self.rfile.readline(2048))
            result = {"data": self.server.updater.request(data)}
        except Blocked as exc:
            result = {"error": str(exc)}
        except (ValueError, KeyError, TypeError, OSError):
            result = {"error": "Invalid or unavailable updater request."}
        self.wfile.write(json.dumps(result, ensure_ascii=False).encode() + b"\n")


def acknowledge_recovery(updater, tag):
    # Root-only, invoked after an engineer has repaired and verified the installation.
    if updater.state["phase"] != "recovery":
        raise SystemExit("No interrupted update to recover.")
    deployment = Deployment(updater.root, tag, {"version": tag}, updater.change)
    deployment.capture()
    deployment.health(False)
    deployment.reopen()
    updater.finish("recovered", "Operator verified " + tag)
    write(updater.root / "progress/status.html", '<a href="/settings/updates">Maintenance complete</a>')


if __name__ == "__main__":
    os.umask(0o077)
    process_lock = (ROOT / ".updater.lock").open("a")
    fcntl.flock(process_lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
    updater = Updater(ROOT)
    if len(sys.argv) == 3 and sys.argv[1] == "acknowledge-recovery":
        acknowledge_recovery(updater, sys.argv[2])
        sys.exit(0)
    if len(sys.argv) != 1:
        raise SystemExit("Unknown updater command.")
    sock = ROOT / "control/updater.sock"
    sock.unlink(missing_ok=True)
    with socketserver.UnixStreamServer(str(sock), Handler) as server:
        server.updater = updater
        server.timeout = 2
        while True:
            updater.tick()
            server.handle_request()
