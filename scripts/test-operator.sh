#!/usr/bin/env bash
# Validate the published Go signature, host overlay and digest interpolation.
set +x
set -euo pipefail
cd "$(dirname "$0")/.."
umask 077
root="$(mktemp -d)"
trap 'rm -f "$root"/{.lock,operator.env,go-candidate.yaml,host.yaml}; rmdir "$root/bridge" "$root"' EXIT
sed 's/^CASINO_WS_SECRET=$/CASINO_WS_SECRET=synthetic-test-only-synthetic-test-only/' infra/operator/operator.env.example > "$root/operator.env"
./casino plan --root "$root" --version v0.3.0-rc.1 --bundle apps/api-go/cmd/operator/testdata
