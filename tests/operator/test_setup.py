"""Regression tests for secret persistence and operator configuration."""
import argparse
import importlib.machinery
import importlib.util
import json
from pathlib import Path
import subprocess
import tempfile
import unittest
from unittest.mock import patch

REPO = Path(__file__).resolve().parents[2]
loader = importlib.machinery.SourceFileLoader("casino_setup", str(REPO / "casino"))
spec = importlib.util.spec_from_loader(loader.name, loader)
setup = importlib.util.module_from_spec(spec)
loader.exec_module(setup)


def options():
    return argparse.Namespace(domain="play.example.org", admin_domain=None, api_domain=None,
                              ws_domain=None, database=None, proxy=None, backup_mount=None)


class SetupTest(unittest.TestCase):
    def test_default_compose_uses_go_and_keeps_php_in_test_profile(self):
        args = ["docker", "compose", "--env-file", "/dev/null", "-p", "local-check",
                "-f", REPO / "docker-compose.yml", "-f", REPO / "docker-compose.override.yml"]
        services = json.loads(subprocess.check_output(args + ["config", "--format", "json"]))["services"]
        self.assertEqual(set(services), {"nginx", "frontend", "admin", "postgres", "redis",
                                         "api", "worker", "scheduler", "websocket", "migrate"})
        for name in ("api", "worker", "scheduler", "websocket", "migrate"):
            service = services[name]
            self.assertEqual(Path(service["build"]["context"]).name, "api-go")
            self.assertEqual(service["build"]["target"], "runtime")
            self.assertEqual(service["command"], [name])
            if name != "migrate":
                self.assertEqual(service["depends_on"]["migrate"]["condition"], "service_completed_successfully")
        self.assertNotIn("ports", services["postgres"])
        self.assertNotIn("ports", services["redis"])
        self.assertEqual(services["nginx"]["ports"][0]["host_ip"], "127.0.0.1")
        profile = subprocess.check_output(args + ["--profile", "test", "config", "--services"], text=True)
        self.assertIn("api-test", profile.splitlines())
        self.assertIn("postgres-test", profile.splitlines())

    def test_lost_environment_never_replaces_database_password(self):
        with tempfile.TemporaryDirectory() as dirname:
            root = Path(dirname)
            with patch.object(setup, "ROOT", root), patch.object(setup, "docker_setup"), \
                 patch.object(setup, "output", return_value="tsada-host_pgdata"):
                with self.assertRaisesRegex(SystemExit, "Restore"):
                    setup.prepare_host(options(), root)
            self.assertFalse((root / "operator.env").exists())

    def test_dns_failure_saves_private_credentials_before_retry(self):
        with tempfile.TemporaryDirectory() as dirname:
            root = Path(dirname)
            with patch.object(setup, "ROOT", root), patch.object(setup, "docker_setup"), \
                 patch.object(setup, "output", return_value=""), \
                 patch.object(setup.socket, "getaddrinfo", side_effect=setup.socket.gaierror):
                with self.assertRaisesRegex(SystemExit, "DNS record"):
                    setup.prepare_host(options(), root)
            env = root / "operator.env"
            self.assertEqual(env.stat().st_mode & 0o777, 0o600)
            self.assertIn("APP_KEY=base64:", env.read_text())
            self.assertIn("API_DOMAIN=api.play.example.org", env.read_text())

    def test_compose_preserves_external_password_and_overlay(self):
        password = """with $dollar "quotes" 'apostrophe' and a \\ backslash #"""
        config = setup.configure(options())
        config.update(IMAGE_TAG="v0.1.0", POSTGRES_PASSWORD=password)
        with tempfile.TemporaryDirectory() as dirname:
            env = Path(dirname) / "operator.env"
            env.write_text("".join(f"{k}={setup.dotenv_value(v)}\n" for k, v in config.items()))
            args = ["docker", "compose", "--env-file", str(env), "-f", str(REPO / "docker-compose.laravel.yml"),
                    "-f", str(REPO / "docker-compose.prod.yml"), "-f", str(REPO / "infra/operator/app.yaml")]
            services = json.loads(subprocess.check_output(args + ["config", "--format", "json"]))["services"]
            environment = subprocess.check_output(args + ["config", "--environment"], text=True)
            self.assertIn("POSTGRES_PASSWORD=" + password, environment.splitlines())
        self.assertEqual(services["nginx"]["ports"][0]["host_ip"], "127.0.0.1")
        for service in ("api", "reverb", "api-worker", "api-worker-images"):
            self.assertIn("operator", services[service]["networks"])


if __name__ == "__main__":
    unittest.main()
