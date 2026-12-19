#!/bin/sh
set -e

# Konfigurasi, route, event, dan view di-cache saat container start, bukan saat
# build, karena isi .env baru tersedia saat runtime (env_file di compose.prod.yaml).
php artisan optimize --no-interaction --quiet

exec docker-php-entrypoint "$@"
