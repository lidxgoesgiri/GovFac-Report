#!/bin/sh
# Staging untuk UAT, di VM yang sama dengan produksi tetapi terpisah: kode, basis data, foto, dan
# akunnya sendiri. Dijalankan sebagai root lewat `az vm run-command`; panduannya di backend/docs/DEPLOY.md.
#
#   staging.sh up [branch|commit]   pasang versi itu lalu nyalakan (bawaan: main)
#   staging.sh test                 uji alur lintas peran memakai akun uji
#   staging.sh down                 matikan; datanya tetap ada
#
# Baris terakhir "STAGING_OK" hanya muncul bila perintahnya benar-benar berhasil.
set -eu

ACTION="${1:-}"
REF="${2:-main}"
PROD_DIR="${PROD_DIR:-/home/azureuser/GovFac-Report}"
DIR="${STAGING_DIR:-/home/azureuser/GovFac-Staging}"
REPO_USER="${REPO_USER:-azureuser}"
ENV_FILE="$DIR/backend/.env"
IMAGE=govfac-report:staging
DOMAIN=$(sed -n 's/^API_DOMAIN=//p' "$PROD_DIR/backend/.env")

compose() {
    docker compose -p govfac-report-staging --project-directory "$DIR/backend" \
        -f "$DIR/backend/compose.prod.yaml" -f "$DIR/backend/compose.staging.yaml" "$@"
}

as_user() {
    sudo -u "$REPO_USER" "$@"
}

random() {
    openssl rand -hex "$1"
}

# Dibuat sekali. Tidak ada rahasia produksi di sini, dan isinya tidak pernah ditampilkan.
create_env() {
    umask 077
    cat > "$ENV_FILE" <<ENV
APP_NAME="Benahi Staging"
APP_ENV=staging
APP_DEBUG=false
APP_KEY=base64:$(openssl rand -base64 32)
JWT_SECRET=$(random 32)
API_DOMAIN=$DOMAIN
APP_URL=https://$DOMAIN:8443
FRONTEND_URL=https://$DOMAIN:8443
DB_DATABASE=govfac
DB_USERNAME=govfac
DB_PASSWORD=$(random 16)
REVERB_APP_ID=staging
REVERB_APP_KEY=$(random 10)
REVERB_APP_SECRET=$(random 16)
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
MAIL_MAILER=log
AI_VALIDATION_DRIVER=rule_based
FILESYSTEM_DISK=azure
AZURE_STORAGE_ACCOUNT=$(sed -n 's/^AZURE_STORAGE_ACCOUNT=//p' "$PROD_DIR/backend/.env" | grep . || echo stgovfacreport)
AZURE_STORAGE_CONTAINER=laporan-staging
SEED_DEFAULT_PASSWORD=$(random 6)
ENV
    umask 022
}

reachable() {
    for _ in $(seq 1 30); do
        if curl -fsS -m 5 -o /dev/null --resolve "$DOMAIN:8443:127.0.0.1" "https://$DOMAIN:8443/up" 2>/dev/null; then
            return 0
        fi
        sleep 2
    done
    return 1
}

up() {
    # Pemasangan produksi didahulukan. Berkas yang sama juga menahan idle-sleep.sh dan auto-deploy.sh.
    if [ -n "$(find /run/govfac-deploy.lock -mmin -30 2>/dev/null)" ]; then
        echo "Produksi sedang dipasang, coba lagi beberapa menit lagi." >&2
        exit 1
    fi
    touch /run/govfac-deploy.lock
    trap 'rm -f /run/govfac-deploy.lock' EXIT

    [ -d "$DIR/.git" ] || as_user git clone -q "$(as_user git -C "$PROD_DIR" remote get-url origin)" "$DIR"
    as_user git -C "$DIR" fetch -q --prune origin
    commit=$(as_user git -C "$DIR" rev-parse --verify -q "origin/$REF^{commit}" || as_user git -C "$DIR" rev-parse --verify "$REF^{commit}")
    as_user git -C "$DIR" checkout -q --detach "$commit"
    [ -f "$ENV_FILE" ] || create_env

    docker build -q --target production -t "$IMAGE" "$DIR/backend" >/dev/null
    docker run --rm -v "$DIR/frontend:/app" -v govfac-staging-npm:/root/.npm -w /app \
        -e VITE_USE_MOCK=false \
        -e VITE_API_BASE_URL="https://$DOMAIN:8443/api/v1" \
        -e VITE_REVERB_APP_KEY="$(sed -n 's/^REVERB_APP_KEY=//p' "$ENV_FILE")" \
        -e VITE_REVERB_HOST="$DOMAIN" -e VITE_REVERB_PORT=8443 -e VITE_REVERB_SCHEME=https \
        node:22-alpine sh -c 'npm ci --no-audit --no-fund --silent && npm run build --silent' >/dev/null

    compose up -d --wait postgres redis
    compose run --rm -T app php artisan migrate --force
    compose run --rm -T app php artisan db:seed --force
    compose up -d --no-build --force-recreate app queue reverb nginx caddy

    if ! reachable; then
        compose ps
        echo "Staging tidak menjawab." >&2
        exit 1
    fi
    docker image prune -f >/dev/null
    echo "Staging: https://$DOMAIN:8443 (versi $commit)"
}

run_test() {
    UAT_URL="https://$DOMAIN:8443" UAT_CONNECT=127.0.0.1 \
        UAT_PASSWORD="$(sed -n 's/^SEED_DEFAULT_PASSWORD=//p' "$ENV_FILE")" \
        python3 "$DIR/backend/docker/azure/uat.py"
}

case "$ACTION" in
    up) up ;;
    test) run_test ;;
    down) compose down ;;
    *)
        echo "Pakai: staging.sh up [branch|commit] | test | down" >&2
        exit 1
        ;;
esac

echo "STAGING_OK $ACTION"
