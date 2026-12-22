#!/bin/sh
# Mematikan (deallocate) VM Azure ini bila API tidak menerima trafik selama IDLE_MINUTES
# menit, supaya kredit Azure tidak terpakai saat aplikasi tidak dibuka. Pengunjung
# berikutnya membangunkan VM lewat fungsi Vercel frontend/api/wake.js.
#
# Dijalankan govfac-idle-sleep.timer tiap 5 menit. Pasang sekali di VM (dari folder backend/):
#   sudo cp docker/azure/govfac-idle-sleep.service docker/azure/govfac-idle-sleep.timer /etc/systemd/system/
#   sudo systemctl daemon-reload && sudo systemctl enable --now govfac-idle-sleep.timer
# VM butuh managed identity (system-assigned) yang boleh men-deallocate VM ini.
#
# Lihat keputusannya tanpa benar-benar tidur: DRY_RUN=1 sh docker/azure/idle-sleep.sh
set -eu

IDLE_MINUTES="${IDLE_MINUTES:-30}"
DRY_RUN="${DRY_RUN:-0}"
BACKEND_DIR="${BACKEND_DIR:-$(cd "$(dirname "$0")/../.." && pwd)}"
IMDS="http://169.254.169.254/metadata"
ARM_API_VERSION="2024-07-01"

log() {
    echo "govfac-idle-sleep: $*"
}

compose() {
    docker compose --project-directory "$BACKEND_DIR" -f "$BACKEND_DIR/compose.prod.yaml" "$@"
}

minutes_since() {
    echo $(( ($(date +%s) - $(date -d "$1" +%s)) / 60 ))
}

# Pemasangan versi baru (deploy.sh) sedang berjalan; berkas yang tertinggal diabaikan setelah 30 menit.
if [ -n "$(find /run/govfac-deploy.lock -mmin -30 2>/dev/null)" ]; then
    log "deploy sedang berjalan, lewati."
    exit 0
fi

# Masa tenggang setelah VM atau nginx baru menyala: log nginx belum mencakup jendela penuh.
uptime_minutes=$(( $(cut -d. -f1 /proc/uptime) / 60 ))
nginx_id=$(compose ps -q nginx)
if [ -z "$nginx_id" ]; then
    log "nginx tidak berjalan, lewati."
    exit 0
fi
nginx_minutes=$(minutes_since "$(docker inspect -f '{{.State.StartedAt}}' "$nginx_id")")
if [ "$uptime_minutes" -lt "$IDLE_MINUTES" ] || [ "$nginx_minutes" -lt "$IDLE_MINUTES" ]; then
    log "baru menyala (VM ${uptime_minutes} menit, nginx ${nginx_minutes} menit), lewati."
    exit 0
fi

# Staging (staging.sh) yang baru dinyalakan atau sedang dipakai UAT juga menahan VM tetap menyala.
staging=govfac-report-staging-nginx-1
staging_started=$(docker inspect -f '{{if .State.Running}}{{.State.StartedAt}}{{end}}' "$staging" 2>/dev/null || true)
if [ -n "$staging_started" ] && [ "$(minutes_since "$staging_started")" -lt "$IDLE_MINUTES" ]; then
    log "staging baru menyala, lewati."
    exit 0
fi

# Trafik nyata: permintaan ke /api/v1/ selain 403/404/405, yang umumnya berasal dari pemindai otomatis.
requests=$({ compose logs --since "${IDLE_MINUTES}m" --no-log-prefix nginx; docker logs --since "${IDLE_MINUTES}m" "$staging"; } 2>/dev/null \
    | grep -E '"[A-Z]+ /api/v1/[^"]*" [0-9]{3} ' \
    | grep -cvE '"[A-Z]+ /api/v1/[^"]*" 40[345] ' || true)
if [ "$requests" -gt 0 ]; then
    log "${requests} permintaan API dalam ${IDLE_MINUTES} menit terakhir, tetap menyala."
    exit 0
fi

# Pekerjaan antrean yang menunggu atau sedang berjalan (validasi AI, transkripsi hotline)
# jangan diputus. Job tertunda (delayed) dibiarkan: dijalankan saat VM menyala lagi.
jobs=$(compose exec -T redis redis-cli --raw EVAL "
    local total = 0
    for _, key in ipairs(redis.call('KEYS', '*queues:*')) do
        local kind = redis.call('TYPE', key).ok
        if kind == 'list' and not string.find(key, ':notify$') then
            total = total + redis.call('LLEN', key)
        elseif kind == 'zset' and string.find(key, ':reserved$') then
            total = total + redis.call('ZCARD', key)
        end
    end
    return total" 0)
if [ "$jobs" -gt 0 ]; then
    log "${jobs} job antrean belum selesai, tetap menyala."
    exit 0
fi

if [ "$DRY_RUN" = "1" ]; then
    log "idle ${IDLE_MINUTES} menit; DRY_RUN=1, tidak jadi deallocate."
    exit 0
fi

token=$(curl -fsS -H "Metadata: true" \
    "$IMDS/identity/oauth2/token?api-version=2018-02-01&resource=https://management.azure.com/" \
    | python3 -c 'import json, sys; print(json.load(sys.stdin)["access_token"])')
vm_id=$(curl -fsS -H "Metadata: true" "$IMDS/instance/compute/resourceId?api-version=2021-02-01&format=text")

# Deallocate mematikan OS dengan rapi: Docker menghentikan container (Postgres, Redis)
# dan menyalakannya lagi saat VM boot karena restart: unless-stopped.
log "idle ${IDLE_MINUTES} menit, deallocate ${vm_id}."
curl -fsS -X POST -d '' -H "Authorization: Bearer ${token}" \
    "https://management.azure.com${vm_id}/deallocate?api-version=${ARM_API_VERSION}"
