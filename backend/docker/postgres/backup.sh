#!/bin/sh
# Cadangan harian basis data produksi (pg_dump format custom) ke backend/backups di VM.
# Salin berkasnya ke luar VM secara berkala; cadangan di disk yang sama tidak melindungi
# dari VM yang hilang.
#
# Pulihkan (dari folder backend/):
#   docker compose -f compose.prod.yaml exec -T postgres \
#     pg_restore -U "$DB_USERNAME" -d "$DB_DATABASE" --clean --if-exists < backups/<berkas>.dump
set -u

KEEP_DAYS="${BACKUP_KEEP_DAYS:-7}"

while true; do
    file="/backups/govfac-$(date -u +%Y%m%d-%H%M%S).dump"

    if pg_dump --format=custom --file="$file.tmp"; then
        mv "$file.tmp" "$file"
        echo "Cadangan tersimpan: $file"
    else
        rm -f "$file.tmp"
        echo "Cadangan gagal dibuat." >&2
    fi

    find /backups -name 'govfac-*.dump' -mtime +"$KEEP_DAYS" -delete
    sleep 86400
done
