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
#   ./build.sh license      gestisce la licenza delle esportazioni (esercizio)
#   ./build.sh license on [anno] | off | status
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
# 1b. licenza esportazioni (EXPORT_LICENSE_ENABLED / EXPORT_LICENSE_YEAR)
# --------------------------------------------------------------------------
# Scrive o aggiorna una chiave dentro $ENV_FILE senza duplicarla.
set_env_var() {
    local key="$1" value="$2"
    if grep -q "^${key}=" "$ENV_FILE"; then
        sed -i "s|^${key}=.*|${key}=${value}|" "$ENV_FILE"
    else
        printf '%s=%s\n' "$key" "$value" >>"$ENV_FILE"
    fi
}

read_env_var() {
    local key="$1"
    grep "^${key}=" "$ENV_FILE" 2>/dev/null | tail -1 | cut -d= -f2- || true
}

# Le variabili arrivano ai container via env_file: serve ricrearli.
reload_app_config() {
    if "${COMPOSE[@]}" ps -q php-fpm >/dev/null 2>&1 && [ -n "$("${COMPOSE[@]}" ps -q php-fpm)" ]; then
        c_info "Riavvio dei container per applicare la licenza..."
        "${COMPOSE[@]}" up -d --force-recreate --no-deps php-fpm worker scheduler >/dev/null
        c_ok "Container aggiornati"
    else
        c_info "Stack non avviato: la licenza sara' applicata al prossimo ./build.sh"
    fi
}

license_status() {
    local enabled year current
    enabled="$(read_env_var EXPORT_LICENSE_ENABLED)"
    year="$(read_env_var EXPORT_LICENSE_YEAR)"
    current="$(date +%Y)"
    enabled="${enabled:-false}"
    year="${year:-$current}"

    echo "  Licenza esportazioni : ${enabled}"
    echo "  Esercizio licenziato : ${year}   (anno corrente: ${current})"
    if [ "${enabled,,}" = "true" ]; then
        c_ok "Esportazioni ABILITATE per l'esercizio ${year}"
        if [ "$year" != "$current" ]; then
            c_info "L'anno corrente e' ${current}: gli export dell'esercizio ${year} funzionano,"
            c_info "quelli degli altri esercizi mostrano il messaggio di licenza mancante."
        fi
    else
        c_err "Esportazioni DISABILITATE (nessun esercizio abilitato)"
        if [ "$year" != "$current" ]; then
            c_info "Licenza configurata per l'esercizio ${year}: riattivala con './build.sh license on ${current}'"
        fi
    fi

    return 0
}

license_command() {
    local sub="${1:-}" year
    year="$(date +%Y)"

    case "$sub" in
    status)
        license_status
        ;;
    on)
        year="${2:-$year}"
        set_env_var EXPORT_LICENSE_ENABLED true
        set_env_var EXPORT_LICENSE_YEAR "$year"
        c_ok "Licenza esportazioni attivata per l'esercizio ${year}"
        license_status
        reload_app_config
        ;;
    off)
        set_env_var EXPORT_LICENSE_ENABLED false
        c_ok "Licenza esportazioni disattivata"
        license_status
        reload_app_config
        ;;
    "")
        echo "Stato attuale:"
        license_status
        echo
        read -rp "  Abilitare le esportazioni per l'esercizio ${year}? [s/N]: " ans
        if [[ "${ans,,}" =~ ^(s|si|y|yes)$ ]]; then
            set_env_var EXPORT_LICENSE_ENABLED true
            set_env_var EXPORT_LICENSE_YEAR "$year"
            c_ok "Licenza esportazioni attivata per l'esercizio ${year}"
        else
            set_env_var EXPORT_LICENSE_ENABLED false
            c_ok "Licenza esportazioni disattivata"
        fi
        license_status
        reload_app_config
        ;;
    *)
        die "Uso: ./build.sh license [on [anno] | off | status]"
        ;;
    esac
}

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
license)
    shift
    license_command "$@"
    exit 0
    ;;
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
