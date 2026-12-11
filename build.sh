#!/usr/bin/env bash
# MCSlide WMS — build + avvio dello stack di PRODUZIONE.
#
# Primo giro: crea `.env.production` (APP_KEY, DB_PASSWORD e DB_ROOT_PASSWORD
# generati qui), costruisce le immagini, avvia i container, applica le
# migrazioni e verifica che l'app risponda.
# Giri successivi: ricostruisce e riavvia. Le migrazioni le applica l'entrypoint
# di php-fpm ad ogni avvio (lo stack non ha un container "migrate" separato).
#
# Uso:
#   ./build.sh              build + up + verifica
#   ./build.sh up           solo up (senza rebuild)
#   ./build.sh down         ferma lo stack (i dati restano nei volumi)
#   ./build.sh logs [svc]   segue i log
#   ./build.sh ps           stato dei container
#   ./build.sh migrate      riesegue le migrazioni a mano
set -euo pipefail

cd "$(dirname "$0")"

ENV_FILE=".env.production"
EXAMPLE="env.production.example"
COMPOSE=(docker compose --env-file "$ENV_FILE" -f compose.prod.yml)

c_ok() { printf '\033[32m✔\033[0m %s\n' "$*"; }
c_info() { printf '\033[36mℹ\033[0m %s\n' "$*"; }
c_err() { printf '\033[31m✘\033[0m %s\n' "$*" >&2; }
die() {
    c_err "$*"; exit 1
}

command -v docker >/dev/null 2>&1 || die "docker non trovato nel PATH"
docker compose version >/dev/null 2>&1 || die "'docker compose' (v2) non disponibile"
command -v openssl >/dev/null 2>&1 || die "openssl non trovato (serve per generare i segreti)"

# --------------------------------------------------------------------------
# 1. .env.production (solo la prima volta)
# --------------------------------------------------------------------------
if [ ! -f "$ENV_FILE" ]; then
    [ -f "$EXAMPLE" ] || die "manca $EXAMPLE"

    c_info "Primo avvio: creo $ENV_FILE"
    read -rp "  Dominio pubblico (es. wms.example.com): " APP_DOMAIN
    [ -n "$APP_DOMAIN" ] || die "il dominio e' obbligatorio"

    read -rp "  Porta HTTP locale su cui esporre l'app [8090]: " WEB_PORT
    WEB_PORT="${WEB_PORT:-8090}"

    read -rp "  Porta MySQL su host, solo 127.0.0.1 [3307]: " DB_HOST_PORT
    DB_HOST_PORT="${DB_HOST_PORT:-3307}"

    APP_KEY="base64:$(openssl rand -base64 32)"
    DB_PASSWORD="$(openssl rand -hex 16)"
    DB_ROOT_PASSWORD="$(openssl rand -hex 16)"

    sed \
        -e "s|^APP_KEY=.*|APP_KEY=${APP_KEY}|" \
        -e "s|^APP_URL=.*|APP_URL=https://${APP_DOMAIN}|" \
        -e "s|^APP_DOMAIN=.*|APP_DOMAIN=${APP_DOMAIN}|" \
        -e "s|^WEB_PORT=.*|WEB_PORT=${WEB_PORT}|" \
        -e "s|^DB_HOST_PORT=.*|DB_HOST_PORT=${DB_HOST_PORT}|" \
        -e "s|^DB_PASSWORD=.*|DB_PASSWORD=${DB_PASSWORD}|" \
        -e "s|^DB_ROOT_PASSWORD=.*|DB_ROOT_PASSWORD=${DB_ROOT_PASSWORD}|" \
        "$EXAMPLE" >"$ENV_FILE"
    chmod 600 "$ENV_FILE"
    c_ok "Creato $ENV_FILE (permessi 600)"
    c_info "Restano da compilare a mano le voci SMTP (MAIL_*) dentro $ENV_FILE."
else
    c_ok "Uso $ENV_FILE esistente"
fi

# --------------------------------------------------------------------------
# 2. comandi rapidi
# --------------------------------------------------------------------------
ACTION="${1:-build}"
case "$ACTION" in
down) exec "${COMPOSE[@]}" down ;;
ps) exec "${COMPOSE[@]}" ps ;;
logs)
    shift
    exec "${COMPOSE[@]}" logs -f "${@:-}"
    ;;
migrate) exec "${COMPOSE[@]}" exec php-fpm php artisan migrate --force ;;
esac

# --------------------------------------------------------------------------
# 3. validazione
# --------------------------------------------------------------------------
c_info "Validazione della configurazione compose"
"${COMPOSE[@]}" config >/dev/null || die "compose.prod.yml non valido"
c_ok "Configurazione valida"

# --------------------------------------------------------------------------
# 4. build + up
# --------------------------------------------------------------------------
if [ "$ACTION" = "build" ]; then
    c_info "Build dell'immagine (la prima volta puo' durare qualche minuto)"
    "${COMPOSE[@]}" build
    c_ok "Immagine costruita"
fi

c_info "Avvio dei container"
"${COMPOSE[@]}" up -d
c_ok "Container avviati"

# --------------------------------------------------------------------------
# 5. attesa health di php-fpm
# --------------------------------------------------------------------------
wait_healthy() {
    local svc="$1" max="${2:-40}" id st i
    for ((i = 1; i <= max; i++)); do
        id="$("${COMPOSE[@]}" ps -q "$svc" 2>/dev/null || true)"
        if [ -n "$id" ]; then
            st="$(docker inspect -f \
                '{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' \
                "$id" 2>/dev/null || echo starting)"
            case "$st" in
            healthy | running)
                c_ok "$svc: $st"; return 0
                ;;
            unhealthy)
                c_err "$svc: unhealthy"; return 1
                ;;
            esac
        fi
        sleep 3
    done
    c_err "$svc non e' diventato healthy"
    return 1
}

c_info "Attendo che lo stack sia pronto (migrazioni + cache)..."
wait_healthy php-fpm 40 || {
    c_err "Guardando i log di php-fpm:"
    "${COMPOSE[@]}" logs --tail=60 php-fpm || true
    exit 1
}

# --------------------------------------------------------------------------
# 6. verifica HTTP
# --------------------------------------------------------------------------
WEB_PORT="$("${COMPOSE[@]}" port web 80 2>/dev/null | awk -F: '{print $NF}')"
WEB_PORT="${WEB_PORT:-8090}"
if command -v curl >/dev/null 2>&1; then
    c_info "Verifica http://127.0.0.1:${WEB_PORT}/healthz"
    for ((i = 1; i <= 20; i++)); do
        if curl -fsS "http://127.0.0.1:${WEB_PORT}/healthz" >/dev/null 2>&1; then
            c_ok "L'app risponde su http://127.0.0.1:${WEB_PORT}"
            break
        fi
        [ "$i" = "20" ] && c_err "Nessuna risposta su :${WEB_PORT} (vedi ./build.sh logs web)"
        sleep 2
    done
fi

echo
c_ok "Stack pronto."
echo
echo "  Password di root MySQL : docker compose --env-file $ENV_FILE -f compose.prod.yml exec db sh -c 'echo \$MYSQL_ROOT_PASSWORD'"
echo "  Log completi           : ./build.sh logs"
echo "  Nginx proxy manager    : Proxy Host → ${APP_DOMAIN:-<dominio>} → http://<IP-DEL-SERVER>:${WEB_PORT}"
echo
echo "  Ora puoi importare il dump MySQL del server attuale (vedi DEPLOY.md, sezione 4)."
