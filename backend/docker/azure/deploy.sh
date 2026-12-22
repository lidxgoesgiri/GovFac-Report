#!/bin/sh
# Memasang satu versi backend di VM produksi. Dijalankan sebagai root lewat `az vm run-command`;
# panduannya di backend/docs/DEPLOY.md.
#
#   deploy.sh <commit> build                                   image dibangun di VM
#   deploy.sh <commit> <image> [user registry] [token registry]  image diambil dari registry
#
# Baris terakhir "DEPLOY_OK <commit>" hanya muncul bila versi baru benar-benar melayani
# permintaan. Bila tidak, versi sebelumnya dipasang lagi.
set -eu

COMMIT="$1"
IMAGE="$2"
REGISTRY_USER="${3:-}"
REGISTRY_TOKEN="${4:-}"
REPO_DIR="${REPO_DIR:-/home/azureuser/GovFac-Report}"
REPO_USER="${REPO_USER:-azureuser}"
STATE_DIR="${STATE_DIR:-/var/lib/govfac-deploy}"
LIVE=govfac-report:prod
PREVIOUS=govfac-report:previous

compose() {
    docker compose --project-directory "$REPO_DIR/backend" -f "$REPO_DIR/backend/compose.prod.yaml" "$@"
}

repo_git() {
    sudo -u "$REPO_USER" git -C "$REPO_DIR" "$@"
}

healthy() {
    for _ in $(seq 1 30); do
        if compose exec -T nginx wget -q -O /dev/null http://127.0.0.1/up 2>/dev/null; then
            return 0
        fi
        sleep 2
    done
    return 1
}

install_version() {
    compose run --rm -T app php artisan migrate --force \
        && compose up -d --no-build --remove-orphans \
        && healthy
}

# Dibaca idle-sleep.sh supaya VM tidak tidur di tengah pemasangan.
touch /run/govfac-deploy.lock
trap 'rm -f /run/govfac-deploy.lock' EXIT

previous_commit=$(repo_git rev-parse HEAD)
echo "Versi sekarang: $previous_commit"

# Saat VM baru menyala, PostgreSQL butuh beberapa detik.
for _ in $(seq 1 60); do
    compose exec -T postgres pg_isready -q && break
    sleep 2
done

backup="$REPO_DIR/backend/backups/pre-deploy-$(date -u +%Y%m%d-%H%M%S).dump"
compose exec -T postgres sh -c 'pg_dump -Fc -U "$POSTGRES_USER" "$POSTGRES_DB"' > "$backup"
echo "Cadangan basis data: $(basename "$backup")"

# Berkas compose, nginx, dan skrip di VM harus sama versinya dengan image.
repo_git fetch -q origin
repo_git checkout -q --detach "$COMMIT"

# Bila Key Vault tidak bisa dibaca, .env yang ada tetap dipakai.
ENV_FILE="$REPO_DIR/backend/.env" python3 "$REPO_DIR/backend/docker/azure/secrets.py" pull \
    || echo "PERINGATAN: rahasia dari Key Vault tidak diperbarui." >&2

if [ -n "$REGISTRY_TOKEN" ]; then
    # Kredensial ditaruh di folder sementara, bukan di ~/.docker milik root.
    DOCKER_CONFIG=$(mktemp -d)
    export DOCKER_CONFIG
    trap 'rm -rf "$DOCKER_CONFIG"; rm -f /run/govfac-deploy.lock' EXIT
    echo "$REGISTRY_TOKEN" | docker login "${IMAGE%%/*}" -u "$REGISTRY_USER" --password-stdin >/dev/null
fi
if docker image inspect "$LIVE" >/dev/null 2>&1; then
    docker tag "$LIVE" "$PREVIOUS"
fi
if [ "$IMAGE" = build ]; then
    docker build -q --target production -t "$LIVE" "$REPO_DIR/backend"
else
    docker pull -q "$IMAGE"
    docker tag "$IMAGE" "$LIVE"
    # Tag registry dilepas; image-nya tetap ada lewat tag di atas.
    docker image rm "$IMAGE" >/dev/null
fi

if ! install_version; then
    echo "Versi $COMMIT gagal dipasang, kembali ke $previous_commit." >&2
    docker tag "$PREVIOUS" "$LIVE"
    repo_git checkout -q --detach "$previous_commit"
    compose up -d --no-build --remove-orphans
    exit 1
fi

# Yang disimpan hanya versi sekarang dan satu versi sebelumnya.
docker image prune -f >/dev/null
find "$REPO_DIR/backend/backups" -name 'pre-deploy-*.dump' -mtime +30 -delete

# Setelah rollback, auto-deploy.sh menunggu commit main berikutnya, tidak memasang lagi yang ini.
mkdir -p "$STATE_DIR"
newest=$(repo_git rev-parse origin/main)
if [ "$newest" = "$COMMIT" ]; then
    rm -f "$STATE_DIR/hold"
else
    echo "$newest" > "$STATE_DIR/hold"
fi

echo "DEPLOY_OK $COMMIT"
