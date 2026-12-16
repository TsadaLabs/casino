"""Offline release rehearsal. All signing keys are generated in memory."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "infra/operator"))
import go_release as release


class GoReleaseTest(unittest.TestCase):
    tag = "v0.3.0-rc.1"

    @classmethod
    def setUpClass(cls):
        cls.key = subprocess.run(["openssl", "genpkey", "-algorithm", "RSA", "-pkeyopt",
                                  "rsa_keygen_bits:2048"], check=True, capture_output=True).stdout

    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = Path(tmp.name)
        self.public = self.root / "public.pem"
        subprocess.run(["openssl", "pkey", "-pubout", "-out", str(self.public)],
                       input=self.key, check=True, capture_output=True)
        for i, image in enumerate(release.IMAGES):
            (self.root / image).write_text("sha256:" + str(i) * 64)
        self.bundle = self.root / "bundle"
        release.create(self.tag, "a" * 40, self.root, self.bundle)
        self.path = self.bundle / release.MANIFEST
        self.sign()

    def sign(self):
        subprocess.run(["openssl", "dgst", "-sha256", "-sign", "/dev/stdin",
                        "-out", str(self.path) + ".sig", str(self.path)],
                       input=self.key, check=True, capture_output=True)

    def verify(self):
        return release.verify(self.tag, self.bundle, self.public)

    def test_round_trip(self):
        result = self.verify()
        self.assertEqual(set(result), {*release.IMAGES.values(), "CASINO_VERSION"})
        for name, env in release.IMAGES.items():
            self.assertTrue(result[env].startswith(release.REGISTRY + name + "@sha256:"))
        self.assertNotIn("## 0.2.2", (self.bundle / "release-notes.md").read_text())

    def test_unsigned_change(self):
        self.path.write_bytes(self.path.read_bytes() + b"\n")
        with self.assertRaises(subprocess.CalledProcessError):
            self.verify()

    def test_template_change(self):
        (self.bundle / release.COMPOSE).write_text("services: {}")
        with self.assertRaises(ValueError):
            self.verify()

    def test_wrong_version_and_key(self):
        with self.assertRaises(ValueError):
            release.verify("v0.3.0-rc.2", self.bundle, self.public)
        with self.assertRaises(subprocess.CalledProcessError):
            release.verify(self.tag, self.bundle, release.ROOT / "release-public.pem")

    def test_signed_foreign_repository(self):
        data = json.loads(self.path.read_text())
        data["images"]["api"] = "example.invalid/api@sha256:" + "a" * 64
        self.path.write_text(json.dumps(data))
        self.sign()
        with self.assertRaises(ValueError):
            self.verify()

    def test_stable_and_mutable_references_refused(self):
        for tag in ("v0.2.2", "v0.3.0", "v0.3.0-rc.0", "v0.3.0-rc.1/retry"):
            with self.assertRaises(ValueError):
                release.check_version(tag)
        (self.root / "api").write_text("latest")
        with self.assertRaises(ValueError):
            release.create(self.tag, "a" * 40, self.root, self.bundle)
