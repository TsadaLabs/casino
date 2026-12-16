"""Create and verify the separate, clean-install Go candidate release format."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parent
REGISTRY = "ghcr.io/tsadalabs/tsada-go-"
IMAGES = {"api": "CASINO_IMAGE", "frontend": "CASINO_FRONTEND_IMAGE", "admin": "CASINO_ADMIN_IMAGE"}
COMPOSE = "go-candidate.yaml"
MANIFEST = "go-release.json"


def check_version(tag):
    if not re.fullmatch(r"v0\.3\.0-rc\.[1-9][0-9]{0,5}", tag):
        raise ValueError("Invalid Go candidate version")


def manifest(tag, revision, digests, compose):
    check_version(tag)
    if not re.fullmatch(r"[a-f0-9]{40}", revision):
        raise ValueError("Invalid revision")
    if set(digests) != set(IMAGES) or not all(
        re.fullmatch(r"sha256:[a-f0-9]{64}", digest) for digest in digests.values()
    ):
        raise ValueError("Expected three immutable image digests")
    return {
        "format": "casino-go-rc-1",
        "version": tag,
        "revision": revision,
        "installation": "fresh-only",
        "images": {name: REGISTRY + name + "@" + digest for name, digest in digests.items()},
        "compose": {COMPOSE: hashlib.sha256(compose).hexdigest()},
    }


def create(tag, revision, source, out):
    check_version(tag)
    digests = {name: (source / name).read_text().strip() for name in IMAGES}
    compose = (ROOT / COMPOSE).read_bytes()
    data = manifest(tag, revision, digests, compose)
    changes = (ROOT.parents[1] / "CHANGELOG.md").read_text()
    _, found, tail = changes.partition(f"\n## {tag[1:]} - ")
    notes = tail.partition("\n")[2].split("\n## ", 1)[0].strip()
    if not found or not notes:
        raise ValueError("Missing candidate release notes")
    out.mkdir(exist_ok=True)
    (out / COMPOSE).write_bytes(compose)
    (out / MANIFEST).write_text(json.dumps(data, sort_keys=True, indent=2) + "\n")
    (out / "release-notes.md").write_text(notes + "\n")


def verify(tag, bundle, key):
    check_version(tag)
    raw = (bundle / MANIFEST).read_bytes()
    signature = (bundle / (MANIFEST + ".sig")).read_bytes()
    if not 0 < len(raw) <= 65536 or not 0 < len(signature) <= 8192:
        raise ValueError("Invalid release file size")
    with tempfile.TemporaryDirectory() as work:
        sig = Path(work) / "signature"
        sig.write_bytes(signature)
        subprocess.run(["openssl", "dgst", "-sha256", "-verify", str(key),
                        "-signature", str(sig)], input=raw, capture_output=True,
                       check=True, timeout=10)
    data = json.loads(raw)
    digests = {name: ref.partition("@")[2] for name, ref in data["images"].items()}
    expected = manifest(tag, data["revision"], digests, (bundle / COMPOSE).read_bytes())
    if data != expected:
        raise ValueError("Candidate manifest or Compose mismatch")
    return {**{env: data["images"][name] for name, env in IMAGES.items()}, "CASINO_VERSION": tag}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    commands = parser.add_subparsers(dest="action", required=True)
    build = commands.add_parser("create")
    build.add_argument("version")
    build.add_argument("revision")
    build.add_argument("digests", type=Path)
    build.add_argument("output", type=Path)
    check = commands.add_parser("verify")
    check.add_argument("version")
    check.add_argument("bundle", type=Path)
    args = parser.parse_args()
    if args.action == "create":
        create(args.version, args.revision, args.digests, args.output)
    else:
        env = verify(args.version, args.bundle, ROOT / "release-public.pem")
        for name, value in env.items():
            print(f"{name}={value}")


if __name__ == "__main__":
    try:
        main()
    except (OSError, ValueError, KeyError, TypeError, AttributeError, subprocess.SubprocessError):
        raise SystemExit("Go candidate creation or verification failed") from None
