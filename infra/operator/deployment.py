"""Fixed Compose operations for the setup-managed, single-server installation."""
import base64
import fcntl
import http.client
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile
import time

from releases import DIGEST, FILES, IMAGES, REGISTRY, version

WORKERS = ("api-worker", "api-worker-images")
WEB = ("api", "frontend", "admin", "reverb", "nginx")
SERVICES = (*WEB, *WORKERS)


class Blocked(Exception):
    """Only fixed, non-sensitive messages may be returned to the dashboard."""


def write(path, data):
    fd, filename = tempfile.mkstemp(dir=path.parent)
    try:
        with os.fdopen(fd, "w") as stream:
            stream.write(data)
            stream.flush()
            os.fsync(stream.fileno())
        os.replace(filename, path)
        directory = os.open(path.parent, os.O_RDONLY)
        try:
            os.fsync(directory)
        finally:
            os.close(directory)
    finally:
        Path(filename).unlink(missing_ok=True)


def run(*args, tag=None, timeout=300):
    env = os.environ.copy()
    if tag:
        env["IMAGE_TAG"] = tag
    return subprocess.run(args, check=True, env=env, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL,
                          text=True, timeout=timeout, stdin=subprocess.DEVNULL).stdout.strip()


def image_for(service):
    return service if service in IMAGES else "api"


def overlay(images):
    return json.dumps({"services": {
        name: {"image": f"{REGISTRY}/tsada-{image_for(name)}@{images[image_for(name)]}"}
        for name in SERVICES
    }})


class Deployment:
    def __init__(self, root, current, release, progress, owner=None):
        version(current)
        self.root = root
        self.setup = root / "setup"
        self.control = root / "control"
        self.progress = progress
        self.owner = owner
        self.current = current
        self.release = release
        self.target = release["version"]
        self.settings = dict(line.split("=", 1) for line in (root / "operator.env").read_text().splitlines()
                             if "=" in line)
        self.old = root / "previous.json"
        self.new = root / "candidate.json"
        self.scale = 1

    def dc(self, *args, new=False, pinned=True, timeout=300):
        files = [str(self.setup / name) for name in FILES]
        if pinned:
            files.append(str(self.new if new else self.old))
        flags = [part for path in files for part in ("-f", path)]
        return run("docker", "compose", "-p", "tsada", "--env-file", str(self.root / "operator.env"),
                   *flags, *args, tag=self.target if new else self.current, timeout=timeout)

    def capture(self):
        # Resolve the actual running image IDs, including the workers, before any pull.
        ids = self.dc("ps", "--status", "running", "-q", *SERVICES, pinned=False).splitlines()
        if not ids:
            raise Blocked("The managed application is not running.")
        template = '{{ index .Config.Labels "com.docker.compose.service" }} {{.Image}}'
        rows = [line.split() for line in run("docker", "inspect", "-f", template, *ids).splitlines()]
        names = [name for name, _ in rows]
        if set(names) != set(SERVICES) or any(names.count(n) != 1 for n in SERVICES if n != "api-worker"):
            raise Blocked("Unexpected service topology. Check the installation.")
        self.scale = names.count("api-worker")
        images = {}
        for service, image_id in rows:
            name = image_for(service)
            prefix = f"{REGISTRY}/tsada-{name}@"
            details = json.loads(run("docker", "image", "inspect", image_id))[0]
            if (details["Config"]["Labels"] or {}).get("org.opencontainers.image.version") != self.current:
                raise Blocked("Running services must have matching release version labels.")
            refs = details["RepoDigests"]
            digest = next((ref[len(prefix):] for ref in refs if ref.startswith(prefix)), "")
            if not re.fullmatch(DIGEST, digest) or images.setdefault(name, digest) != digest:
                raise Blocked("The running images do not match one official release.")
        write(self.old, overlay(images))

    def probe(self, new=False):
        result = self.dc("exec", "-T", "api", "php", "artisan", "updates:probe", new=new, timeout=25)
        report = json.loads(result)
        if report["demo"] or report["pending"] or report["version"] != (self.target if new else self.current):
            raise Blocked("Check the installed version, migrations and demo mode.")
        if self.owner is not None and report["owner"] != self.owner:
            raise Blocked("The configured owner is no longer a verified administrator.")
        if report["providers"] and not (self.setup / "provider-retries").is_file():
            raise Blocked("Confirm provider maintenance and retry support on the host first.")
        if not (self.control / "closed").exists() and shutil.disk_usage(self.root).free < report["bytes"] + 1024**3:
            raise Blocked("Insufficient disk space for both database backups.")
        return report["busy"]

    def prepare(self):
        if self.settings["SETUP_PROXY_MODE"] != "caddy":
            raise Blocked("Dashboard installation requires the managed Caddy proxy.")
        if not self.release["compatible"] or not version(self.release["minimum"]) <= version(self.current) < version(self.target):
            raise Blocked("Manual upgrade required. Check the minimum version and Compose configuration.")
        self.capture()
        self.probe()
        write(self.new, overlay(self.release["images"]))
        self.dc("config", "--quiet", new=True)
        self.dc("pull", *IMAGES, new=True, timeout=1800)
        self.probe()
        self.health(False)
        return self.pending()

    def pending(self):
        result = self.dc("run", "--rm", "-T", "--no-deps", "--pull", "never",
                         "-e", "PGOPTIONS=-c default_transaction_read_only=on", "api", "php",
                         "artisan", "updates:probe", "--schema", new=True)
        report = json.loads(result)
        if report["version"] != self.target or report["demo"]:
            raise Blocked("Candidate configuration mismatch.")
        return report["pending"]

    def request(self, domain, path, websocket=False):
        connection = http.client.HTTPConnection("127.0.0.1", 8080, timeout=5)
        headers = {"Host": self.settings[domain]}
        if websocket:
            headers.update({"Connection": "Upgrade", "Upgrade": "websocket", "Sec-WebSocket-Version": "13",
                            "Sec-WebSocket-Key": base64.b64encode(os.urandom(16)).decode()})
        try:
            connection.request("GET", path, headers=headers)
            response = connection.getresponse()
            if response.status != (101 if websocket else 200):
                raise OSError("Unhealthy service")
        finally:
            connection.close()

    def health(self, new):
        deadline = time.monotonic() + 90
        while True:
            try:
                self.request("API_DOMAIN", "/up")
                self.request("ADMIN_DOMAIN", "/login")
                self.request("APP_DOMAIN", "/")
                self.request("REVERB_DOMAIN", "/app/" + self.settings["REVERB_APP_KEY"] + "?protocol=7", True)
                if self.dc("exec", "-T", "redis", "redis-cli", "ping", new=new, timeout=10) != "PONG":
                    raise OSError("Redis unavailable")
                self.probe(new)
                return
            except (OSError, http.client.HTTPException, subprocess.CalledProcessError):
                if time.monotonic() >= deadline:
                    raise Blocked("Service checks failed.") from None
                time.sleep(3)

    def start(self, new):
        self.dc("up", "-d", "--no-build", "--pull", "never", "--no-deps", *WEB, new=new)
        self.progress("health")
        self.health(new)
        self.dc("up", "-d", "--no-build", "--pull", "never", "--no-deps",
                "--scale", f"api-worker={self.scale}", *WORKERS, new=new)
        time.sleep(3)
        workers = self.dc("ps", "--status", "running", "-q", *WORKERS, new=new).splitlines()
        if len(workers) != self.scale + 1 or any(line != "0" for line in
                run("docker", "inspect", "-f", "{{.RestartCount}}", *workers).splitlines()):
            raise Blocked("Queue workers are not healthy.")

    def drain(self):
        deadline = time.monotonic() + 150
        while self.probe():
            if time.monotonic() > deadline:
                raise Blocked("Active payments, bets or queued jobs remain. Try another maintenance window.")
            time.sleep(4)

    def install(self, expected):
        self.progress("downloading")
        if self.prepare() != expected:
            raise Blocked("Migration plan changed. Repeat preflight.")
        gate = self.control / "closed"
        proxy = self.root / "progress" / "closed"
        drain = self.control / "draining"
        self.progress("draining")
        write(drain, "1")
        stopped = irreversible = False
        failure = None
        try:
            self.drain()
            write(proxy, "1")
            write(gate, "1")
            with (self.control / "requests.lock").open("r") as lock:
                deadline = time.monotonic() + 150
                while True:
                    try:
                        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
                        break
                    except BlockingIOError:
                        if time.monotonic() >= deadline:
                            raise Blocked("Requests have not finished. Try another maintenance window.") from None
                        time.sleep(1)
                self.drain()
                stopped = True
                self.dc("stop", "-t", "150", *WORKERS)
                if self.probe():
                    raise Blocked("Financial operations have not settled.")
                self.dc("stop", "-t", "60", *WEB)
                self.progress("backup")
                try:
                    stamp = run(str(self.setup / "backup.sh"), "--upgrade", timeout=3600)
                    if not re.fullmatch(r"[0-9]{8}T[0-9]{6}Z", stamp):
                        raise ValueError("Missing backup identifier")
                except (OSError, ValueError, subprocess.SubprocessError) as backup_error:
                    raise Blocked("Database backup failed. No migrations were started.") from backup_error
                self.progress("backed_up", backup=stamp)
                if self.pending() != expected:
                    raise Blocked("Migration plan changed. Repeat preflight.")
                if expected:
                    self.progress("migrating")
                    irreversible = True
                    self.dc("run", "--rm", "-T", "--no-deps", "--pull", "never", "api",
                            "php", "artisan", "migrate", "--force", new=True, timeout=3600)
                self.progress("starting")
                self.start(True)
                write(self.root / "active.json", self.new.read_text())
        except Exception as exc:
            if irreversible:
                raise Recovery("Migration started. Keep maintenance enabled and inspect both databases.") from exc
            failure = exc
            if stopped:
                self.progress("rollback")
                try:
                    self.start(False)
                    write(self.root / "active.json", self.old.read_text())
                except Exception as rollback_error:
                    raise Recovery("Previous release could not be verified. Manual recovery required.") from rollback_error
        self.reopen()
        if failure:
            raise failure

    def reopen(self):
        (self.control / "draining").unlink(missing_ok=True)
        (self.control / "closed").unlink(missing_ok=True)
        (self.root / "progress/closed").unlink(missing_ok=True)


class Recovery(Blocked):
    pass
