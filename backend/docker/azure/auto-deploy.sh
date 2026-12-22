#!/bin/sh
# Memasang commit terbaru di main secara otomatis. Dijalankan di VM oleh govfac-auto-deploy.timer.
#
# Server yang bertanya ke GitHub, bukan GitHub yang masuk ke server. Jadi tidak ada kunci atau
# izin Azure yang disimpan di GitHub. Yang dipasang hanya commit di main yang semua CI-nya lolos.
#
# Matikan sementara: sudo systemctl disable --now govfac-auto-deploy.timer
set -eu

REPO="${REPO:-lidxgoesgiri/GovFac-Report}"
IMAGE="${IMAGE:-lidxgoesgiri/govfac-report}"
REGISTRY="${REGISTRY:-https://ghcr.io}"
REPO_DIR="${REPO_DIR:-/home/azureuser/GovFac-Report}"
REPO_USER="${REPO_USER:-azureuser}"
STATE_DIR="${STATE_DIR:-/var/lib/govfac-deploy}"
API="https://api.github.com/repos/$REPO"

log() {
    echo "auto-deploy: $*"
}

mkdir -p "$STATE_DIR"

# Ada pemasangan manual yang sedang berjalan.
if [ -n "$(find /run/govfac-deploy.lock -mmin -30 2>/dev/null)" ]; then
    exit 0
fi

latest=$(curl -fsS -m 20 "$API/commits/main" | python3 -c 'import json, sys; print(json.load(sys.stdin)["sha"])')
current=$(sudo -u "$REPO_USER" git -C "$REPO_DIR" rev-parse HEAD)

if [ "$latest" = "$current" ]; then
    exit 0
fi

# Commit yang gagal dipasang tidak dicoba terus-menerus; tunggu commit berikutnya.
if [ "$(cat "$STATE_DIR/failed" 2>/dev/null || true)" = "$latest" ]; then
    exit 0
fi

# Versi yang sengaja dikembalikan (rollback) tidak langsung ditimpa lagi.
if [ "$(cat "$STATE_DIR/hold" 2>/dev/null || true)" = "$latest" ]; then
    exit 0
fi

checks=$(curl -fsS -m 20 "$API/actions/runs?head_sha=$latest&event=push" | python3 -c '
import json, sys

runs = [run for run in json.load(sys.stdin)["workflow_runs"] if run["name"] == "CI"]
if not runs or any(run["status"] != "completed" for run in runs):
    print("menunggu")
elif runs[0]["conclusion"] == "success":
    print("lolos")
else:
    print("gagal")
')
if [ "$checks" != lolos ]; then
    log "CI untuk $latest: $checks, belum dipasang."
    exit 0
fi

# Yang dipasang persis image yang dibangun workflow Image Backend, sekitar 1 menit setelah CI lolos.
token=$(curl -fsS -m 20 "$REGISTRY/token?scope=repository:$IMAGE:pull" | python3 -c 'import json, sys; print(json.load(sys.stdin)["token"])')
if ! curl -fsS -m 20 -o /dev/null -H "Authorization: Bearer $token" \
    -H 'Accept: application/vnd.oci.image.index.v1+json, application/vnd.docker.distribution.manifest.v2+json' \
    "$REGISTRY/v2/$IMAGE/manifests/$latest" 2>/dev/null; then
    log "image untuk $latest belum ada, belum dipasang."
    exit 0
fi

# Disalin dulu karena deploy.sh mengganti isi repo, termasuk berkasnya sendiri.
script=$(mktemp)
trap 'rm -f "$script"' EXIT
cp "$REPO_DIR/backend/docker/azure/deploy.sh" "$script"

log "memasang $latest (sebelumnya $current)."
if REPO_DIR="$REPO_DIR" sh "$script" "$latest" "${REGISTRY#https://}/$IMAGE:$latest"; then
    rm -f "$STATE_DIR/failed" "$STATE_DIR/hold"
else
    echo "$latest" > "$STATE_DIR/failed"
    log "$latest gagal dipasang dan tidak dicoba lagi."
    exit 1
fi
