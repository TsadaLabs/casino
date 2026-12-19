"""Shared release format for the publisher and the single-host updater."""
import hashlib
import json
from pathlib import Path
import re
import subprocess
import sys
import tempfile
import urllib.request

REPO = "TsadaLabs/casino"
REGISTRY = "ghcr.io/tsadalabs"
IMAGES = ("api", "frontend", "admin", "nginx")
# Installed names are part of the stable Laravel manifest format.
SOURCES = {
    "docker-compose.yml": "docker-compose.laravel.yml",
    "docker-compose.prod.yml": "docker-compose.prod.yml",
    "app.yaml": "infra/operator/app.yaml",
}
FILES = tuple(SOURCES)
TAG = r"v(0|[1-9]\d{0,7})\.(0|[1-9]\d{0,7})\.(0|[1-9]\d{0,7})"
DIGEST = r"sha256:[0-9a-f]{64}"


def version(tag):
    match = re.fullmatch(TAG, tag, re.ASCII)
    if not match:
        raise ValueError("Invalid stable version")
    return tuple(map(int, match.groups()))


def fingerprint(directory):
    return {name: hashlib.sha256((directory / name).read_bytes()).hexdigest() for name in FILES}


def validate(manifest, tag):
    if (manifest["format"] != 1 or manifest["version"] != tag
            or version(manifest["minimum"]) > version(tag)
            or set(manifest["images"]) != set(IMAGES)
            or not all(re.fullmatch(DIGEST, d) for d in manifest["images"].values())
            or not isinstance(manifest["notes"], str) or len(manifest["notes"]) > 12000):
        raise ValueError("Invalid release manifest")


def download(url, limit=65536):
    request = urllib.request.Request(url, headers={"User-Agent": "Tsada-Updater/1"})
    with urllib.request.urlopen(request, timeout=15) as result:
        data = result.read(limit + 1)
        if len(data) > limit or not result.geturl().startswith("https://"):
            raise ValueError("Invalid release response")
        return data


def verify(data, signature, key):
    with tempfile.TemporaryDirectory() as work:
        path = Path(work) / "signature"
        path.write_bytes(signature)
        subprocess.run(["openssl", "dgst", "-sha256", "-verify", str(key), "-signature", str(path)],
                       input=data, capture_output=True, check=True, timeout=10)


def latest(directory):
    release = json.loads(download(f"https://api.github.com/repos/{REPO}/releases/latest", 512000))
    tag = release["tag_name"]
    version(tag)
    if release["draft"] or release["prerelease"]:
        raise ValueError("Expected a published stable release")
    key = directory / "release.pem"
    if not key.exists() or "release.json" not in [asset["name"] for asset in release["assets"]]:
        return {"version": tag, "verified": False}
    url = f"https://github.com/{REPO}/releases/download/{tag}/release.json"
    data = download(url)
    verify(data, download(url + ".sig", 8192), key)
    manifest = json.loads(data)
    validate(manifest, tag)
    return {**manifest, "verified": True, "id": hashlib.sha256(data).hexdigest(),
            "compatible": manifest["compose"] == fingerprint(directory)}


def publish(tag, minimum, digests):
    notes = Path("CHANGELOG.md").read_text().split(f"\n## {tag[1:]} - ", 1)
    if len(notes) != 2:
        raise ValueError("Add a dated changelog section for this release")
    section = notes[1].split("\n", 1)[1].split("\n## ", 1)[0].strip()
    if not section:
        raise ValueError("Missing release notes")
    files = {name: hashlib.sha256(Path(path).read_bytes()).hexdigest() for name, path in SOURCES.items()}
    manifest = {"format": 1, "version": tag, "minimum": minimum, "notes": section, "compose": files,
                "images": {name: (digests / name).read_text().strip() for name in IMAGES}}
    validate(manifest, tag)
    Path("release.json").write_text(json.dumps(manifest, sort_keys=True, ensure_ascii=False))
    Path("release-notes.md").write_text(section)


if __name__ == "__main__":
    publish(sys.argv[1], sys.argv[2], Path(sys.argv[3]))
