#!/usr/bin/env sh
# MCSlide WMS — entrypoint di produzione (php-fpm).
# Inizializza i volumi, aspetta il DB, applica migrazioni e cache.
set -e

cd /var/www

log() { echo "[entrypoint] $*"; }

# --- storage: il named volume viene popolato da Docker alla prima creazione
#     con l'albero dell'immagine (gia' www-data). Qui si ricreano solo le
#     cartelle runtime, nel caso il volume sia rimasto vuoto. ---
mkdir -p /var/www/storage/framework/cache/data \
    /var/www/storage/framework/sessions \
    /var/www/storage/framework/views \
    /var/www/storage/logs \
    /var/www/storage/app/public \
    /var/www/storage/app/livewire-tmp \
    /var/www/storage/app/warehouse_import_file
chown -R www-data:www-data /var/www/storage 2>/dev/null || true

# --- public: gli asset Vite hanno un hash nel nome, quindi un volume vecchio
#     servirebbe CSS/JS di un build precedente. Si riallinea a ogni avvio.
if [ -d /var/www/public-init ]; then
    log "sync public"
    rm -rf /var/www/public/build
    cp -R /var/www/public-init/. /var/www/public/
fi
# Il link simbolico public/storage -> storage/app/public serve a servire i PDF
# temporanei (storage/app/public/tmp_pdf) e gli allegati pubblici.
php artisan storage:link >/dev/null 2>&1 || true

# --- attesa del database (il primo avvio puo' trovare mysql non ancora pronto) ---
if [ "${WAIT_FOR_DB:-1}" = "1" ]; then
    log "attendo il database ${DB_HOST:-db}:${DB_PORT:-3306} ..."
    i=0
    until php -r 'exit(@fsockopen(getenv("DB_HOST") ?: "db", (int) (getenv("DB_PORT") ?: 3306)) ? 0 : 1);'; do
        i=$((i + 1))
        if [ "$i" -gt 60 ]; then
            log "database non raggiungibile dopo 120s"
            exit 1
        fi
        sleep 2
    done
fi

# --- migrazioni: le applica UN solo container (worker usa RUN_MIGRATIONS=0).
#     Nota: se il DB viene ripristinato da un dump, rilanciare
#     `docker compose exec php-fpm php artisan migrate --force` a valle. ---
if [ "${RUN_MIGRATIONS:-1}" = "1" ]; then
    log "migrate --force"
    php artisan migrate --force
fi

log "cache config/route/view"
php artisan config:cache
php artisan route:cache
php artisan view:cache

log "avvio: $*"
exec "$@"
