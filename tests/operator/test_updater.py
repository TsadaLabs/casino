"""Local release and failure-path tests. No host deployments or network requests."""
import json
import os
from pathlib import Path
import shutil
import socket
import socketserver
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import Mock, patch

REPO = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(REPO / "infra/operator"))
import deployment
import releases
import updater


class UpdateTest(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.root = Path(temp.name)
        for folder in ("setup", "control", "progress"):
            (self.root / folder).mkdir()
        self.setup = self.root / "setup"
        (self.root / "control/requests.lock").touch()
        (self.root / "control/owner").write_text("7")
        (self.root / "operator.env").write_text("SETUP_PROXY_MODE=caddy\n")
        self.release = {"version": "v0.10.0", "id": "a" * 64, "verified": True, "minimum": "v0.2.0",
                        "compatible": True, "images": dict.fromkeys(releases.IMAGES, "sha256:" + "1" * 64)}
        self.steps = []
        self.deploy = deployment.Deployment(self.root, "v0.2.0", self.release,
                                            lambda phase, **fields: self.steps.append(phase))

    def test_signed_manifest_roundtrip_and_tampering(self):
        for name in releases.FILES:
            shutil.copy(REPO / ("infra/operator/app.yaml" if name == "app.yaml" else name), self.setup / name)
        (self.root / "infra/operator").mkdir(parents=True)
        for name in releases.FILES:
            shutil.copy(self.setup / name, self.root / ("infra/operator/app.yaml" if name == "app.yaml" else name))
        (self.root / "CHANGELOG.md").write_text("# Log\n## v0\n## 0.10.0 - 2026-01-01\n\nNew release\n## Previous\n")
        for name, digest in self.release["images"].items():
            (self.root / name).write_text(digest)
        previous = Path.cwd()
        try:
            os.chdir(self.root)
            releases.publish("v0.10.0", "v0.2.0", self.root)
        finally:
            os.chdir(previous)
        key = self.root / "private.pem"
        subprocess.run(["openssl", "genrsa", "-out", key, "2048"], check=True, capture_output=True)
        subprocess.run(["openssl", "rsa", "-in", key, "-pubout", "-out", self.setup / "release.pem"],
                       check=True, capture_output=True)
        data = (self.root / "release.json").read_bytes()
        signature = subprocess.check_output(["openssl", "dgst", "-sha256", "-sign", key], input=data)
        meta = json.dumps({"tag_name": "v0.10.0", "draft": False, "prerelease": False,
                           "assets": [{"name": "release.json"}]})
        with patch.object(releases, "download", side_effect=[meta, data, signature]):
            verified = releases.latest(self.setup)
        self.assertTrue(verified["verified"] and verified["compatible"])
        self.assertEqual(verified["notes"], "New release")
        with self.assertRaises(subprocess.CalledProcessError):
            releases.verify(data + b" ", signature, self.setup / "release.pem")
        (self.setup / "app.yaml").write_text("changed")
        with patch.object(releases, "download", side_effect=[meta, data, signature]):
            self.assertFalse(releases.latest(self.setup)["compatible"])

    def test_invalid_tags_and_digests_are_rejected(self):
        for tag in ("latest", "v0.01.0", "v0.10.0-rc", "v1.0.0/../../other", "v1.0.0\n"):
            with self.assertRaises(ValueError):
                releases.version(tag)
        self.release["images"]["nginx"] = "latest"
        with self.assertRaises(ValueError):
            releases.validate({**self.release, "format": 1, "notes": ""}, self.release["version"])

    def test_prod_overlay_pins_every_application_service(self):
        env = dict(os.environ, IMAGE_REGISTRY=releases.REGISTRY, IMAGE_TAG="v0.10.0", APP_KEY="test",
                   REVERB_APP_SECRET="test", POSTGRES_PASSWORD="sample", POSTGRES_USER="user",
                   POSTGRES_DB="platform", SLOTEGRATOR_DB_DATABASE="provider", DB_HOST="postgres")
        overlay = self.root / "overlay.json"
        overlay.write_text(deployment.overlay(self.release["images"]))
        args = ["docker", "compose", "-p", "tsada", "-f", REPO / "docker-compose.yml",
                "-f", REPO / "docker-compose.prod.yml", "-f", REPO / "infra/operator/app.yaml",
                "-f", overlay, "config", "--format", "json"]
        config = json.loads(subprocess.run(args, check=True, capture_output=True, env=env).stdout)["services"]
        for name in deployment.SERVICES:
            self.assertIn("@sha256:", config[name]["image"])
        self.assertEqual(config["api"]["environment"]["CASINO_VERSION"], "v0.10.0")
        self.assertTrue(config["api"]["volumes"][0]["read_only"])
        self.assertFalse(config["api-worker"].get("volumes"))

    def ready(self):
        agent = updater.Updater(self.root)
        agent.change("ready", release=self.release, current="v0.2.0", target="v0.10.0", actor=7,
                     plan="plan", expires_at=updater.now() + 120, migrations=1)
        return agent

    def test_owner_plan_and_concurrent_execution(self):
        agent = self.ready()
        command = {"action": "install", "actor": 7, "current": "v0.2.0", "plan": "plan"}
        for change in ({"actor": 9}, {"plan": "invalid"}, {"current": "v0.1.0"}, {"at": 1}):
            with self.assertRaises(deployment.Blocked):
                agent.request({**command, **change})
        with patch.object(updater.threading, "Thread") as thread:
            agent.request(command)
            with self.assertRaises(deployment.Blocked):
                agent.request(command)
            thread.return_value.start.assert_called_once()
        restarted = updater.Updater(self.root)
        self.assertEqual(restarted.state["phase"], "recovery")
        with self.assertRaises(deployment.Blocked):
            restarted.request({"action": "check"})

    def test_schedule_persists_but_missed_window_is_cancelled(self):
        agent = self.ready()
        timestamp = updater.now() + 90
        agent.request({"action": "install", "actor": 7, "current": "v0.2.0", "plan": "plan", "at": timestamp})
        restarted = updater.Updater(self.root)
        self.assertEqual(restarted.state["phase"], "scheduled")
        with patch.object(updater, "now", return_value=timestamp + 301):
            restarted.tick()
        self.assertEqual(restarted.state["phase"], "cancelled")

    def test_local_socket_checks_and_prepares_only_confirmed_release(self):
        agent = updater.Updater(self.root)
        path = str(self.root / "agent.sock")
        with socketserver.UnixStreamServer(path, updater.Handler) as server:
            server.updater = agent

            def send(command):
                with socket.socket(socket.AF_UNIX) as client:
                    client.settimeout(3)
                    client.connect(path)
                    client.sendall(json.dumps(command).encode() + b"\n")
                    server.handle_request()
                    return json.loads(client.recv(65536))

            self.assertIn("error", send({"action": "deploy-shell"}))
            with patch.object(updater, "latest", return_value=self.release), \
                    patch.object(deployment.Deployment, "prepare", return_value=2):
                self.assertEqual(send({"action": "check"})["data"]["phase"], "checking")
                agent.worker.join(3)
                self.assertEqual(send({"action": "status"})["data"]["release"]["id"], self.release["id"])
                request = {"action": "prepare", "current": "v0.2.0", "id": self.release["id"], "actor": 7}
                self.assertEqual(send(request)["data"]["phase"], "preparing")
                agent.worker.join(3)
                status = send({"action": "status"})["data"]
                self.assertEqual(status["phase"], "ready")
                self.assertEqual(status["migrations"], 2)
                self.assertEqual(len(status["plan"]), 48)

    def test_gate_times_out_before_any_backup_or_migration(self):
        self.deploy.prepare = Mock(return_value=1)
        self.deploy.probe = Mock(return_value=True)
        with patch.object(deployment.time, "monotonic", side_effect=[1, 200]), \
                patch.object(deployment, "run") as run:
            with self.assertRaisesRegex(deployment.Blocked, "Active payments"):
                self.deploy.install(1)
            run.assert_not_called()
        self.assertFalse((self.root / "control/draining").exists())

    def test_proxy_and_source_version_require_compatible_setup(self):
        self.deploy.settings["SETUP_PROXY_MODE"] = "external"
        with self.assertRaisesRegex(deployment.Blocked, "Caddy"):
            self.deploy.prepare()
        self.deploy.settings["SETUP_PROXY_MODE"] = "caddy"
        self.deploy.release["minimum"] = "v0.3.0"
        with self.assertRaisesRegex(deployment.Blocked, "Manual upgrade"):
            self.deploy.prepare()

    def test_changed_release_never_reaches_docker(self):
        agent = self.ready()
        agent.change("downloading")
        with patch.object(updater, "latest", return_value={**self.release, "id": "changed"}), \
                patch.object(updater, "Deployment") as deploy:
            agent.execute("install")
            deploy.assert_not_called()
        self.assertEqual(agent.state["phase"], "failed")

    def simulate(self, pending=1, backup_error=None, migration_error=None, start_error=None):
        d = self.deploy
        d.prepare = Mock(return_value=pending)
        d.pending = Mock(return_value=pending)
        d.probe = Mock(return_value=False)
        d.old.write_text("previous")
        d.new.write_text("candidate")
        d.start = Mock(side_effect=start_error)
        d.dc = Mock(side_effect=[None, None, migration_error])
        with patch.object(deployment, "run", side_effect=backup_error, return_value="20261210T135902Z"):
            d.install(pending)

    def test_successful_migration_and_reopen(self):
        self.simulate()
        self.assertEqual(self.steps, ["downloading", "draining", "backup", "backed_up", "migrating", "starting"])
        self.assertFalse((self.root / "progress/closed").exists())
        self.assertEqual((self.root / "active.json").read_text(), "candidate")
        self.deploy.start.assert_called_once_with(True)

    def test_backup_failure_reopens_previous_release_without_migrations(self):
        with self.assertRaisesRegex(deployment.Blocked, "backup failed"):
            self.simulate(backup_error=OSError())
        self.deploy.start.assert_called_once_with(False)
        self.assertNotIn("migrating", self.steps)
        self.assertFalse((self.root / "control/closed").exists())

    def test_migration_failure_leaves_both_gates_closed(self):
        with self.assertRaises(deployment.Recovery):
            self.simulate(migration_error=OSError())
        self.deploy.start.assert_not_called()
        self.assertTrue((self.root / "control/closed").exists())
        self.assertTrue((self.root / "progress/closed").exists())

    def test_automatic_rollback_only_before_schema_change(self):
        with self.assertRaises(OSError):
            self.simulate(pending=0, start_error=[OSError(), None])
        self.assertEqual(self.steps[-1], "rollback")
        self.assertEqual((self.root / "active.json").read_text(), "previous")
        with self.assertRaises(deployment.Recovery):
            self.simulate(pending=1, start_error=OSError())
        self.deploy.start.assert_called_once_with(True)


if __name__ == "__main__":
    unittest.main()
