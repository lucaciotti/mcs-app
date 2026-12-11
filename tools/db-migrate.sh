#!/usr/bin/env bash
# MCSlide WMS — dump del MySQL NON containerizzato + ripristino su MySQL di
# Docker. Serve per la fase di passaggio (Oggi: apache+mysql fisici; dopo: solo
# Docker).
#
# ESECUZIONE: lanciare questo script SUL SERVER attuale, PRIMA di spegnere
# Apache/MySQL di sistema.
#
# Uso:
#   ./tools/db-migrate.sh dump            crea database/dumps/mcslide-<ts>.sql
#   ./tools/db-migrate.sh restore         importa l'ultimo dump nel MySQL Docker
#   ./tools/db-migrate.sh restore <file>  importa un dump specifico
#
# Il dump viene compresso (gzip) e scritto in database/dumps/.
set -euo pipefail

cd "$(dirname "$0")/.."
DUMPS_DIR="database/dumps"
# Sovrascrivibile da env: utile per provare lo script con un altro file.
ENV_FILE="${ENV_FILE:-.env.production}"

c_ok() { printf '\033[32m✔\033[0m %s\n' "$*"; }
c_info() { printf '\033[36mℹ\033[0m %s\n' "$*"; }
c_err() { printf '\033[31m✘\033[0m %s\n' "$*" >&2; }
die() {
    c_err "$*"; exit 1
}

# Credenziali del DB SORGENTE (installazione fisica). Sovrascrivibili da env.
SRC_DB_HOST="${SRC_DB_HOST:-127.0.0.1}"
SRC_DB_PORT="${SRC_DB_PORT:-3306}"
SRC_DB_NAME="${SRC_DB_NAME:-ibp_oms}"
SRC_DB_USER="${SRC_DB_USER:-root}"
SRC_DB_PASS="${SRC_DB_PASS:-}"

COMPOSE=(docker compose --env-file "$ENV_FILE" -f compose.prod.yml)

# MySQL 8 ha RIMOSSO alcune variabili sql_mode del 5.7: importando un dump
# 5.7 "cosi' com'e'" l'import si blocca subito con
#   ERROR 1231 (42000): Variable 'sql_mode' can't be set to the value of
#   'NO_AUTO_CREATE_USER'
# Qui le togliamo al volo. Togliamo anche le clausole DEFINER=... cosi'
# viste/trigger/procedure appartengono all'utente che importa (root): senza
# questo, un DEFINER che punta a un utente inesistente sulla destinazione fa
# fallire la creazione dell'oggetto.
sanitize_dump() {
    sed -E \
        -e '/sql_mode/ s/,?NO_AUTO_CREATE_USER//gI' \
        -e '/sql_mode/ s/,?(DB2|MAXDB|MSSQL|MYSQL323|MYSQL40|ORACLE|POSTGRESQL|NO_FIELD_OPTIONS|NO_KEY_OPTIONS|NO_TABLE_OPTIONS)//gI' \
        -e 's/DEFINER=`[^`]*`@`[^`]*` ?//g'
}

usage() {
    sed -n '2,20p' "$0" | sed 's/^# \{0,1\}//'
    exit 1
}

# --- dump opzionale: parametri DB presi da .env.production se presente -------
load_target_env() {
    [ -f "$ENV_FILE" ] || die "manca $ENV_FILE (esegui prima ./build.sh)"
    # Il percorso e' variabile: shellcheck non puo' seguirlo.
    # shellcheck disable=SC1090,SC1091
    set -a && . "$ENV_FILE" && set +a
}

do_dump() {
    command -v mysqldump >/dev/null 2>&1 || die "mysqldump non trovato (apt install mysql-client)"

    mkdir -p "$DUMPS_DIR"
    local ts file
    ts="$(date +%Y%m%d-%H%M)"
    file="$DUMPS_DIR/${SRC_DB_NAME}-${ts}.sql.gz"

    c_info "mysqldump di ${SRC_DB_NAME}@${SRC_DB_HOST}:${SRC_DB_PORT} → $(basename "$file")"
    # NIENTE `--databases`: cosi' il dump non contiene CREATE DATABASE / USE e
    # puo' essere importato in un database con nome diverso (il nome vecchio
    # ibp_oms e quello nuovo m cslide non devono coincidere).
    # MYSQL_PWD evita la password sulla riga di comando (visibile in `ps`).
    MYSQL_PWD="$SRC_DB_PASS" mysqldump \
        -h "$SRC_DB_HOST" -P "$SRC_DB_PORT" -u "$SRC_DB_USER" \
        --single-transaction --quick --routines --triggers \
        --default-character-set=utf8mb4 \
        "$SRC_DB_NAME" | gzip >"$file"

    c_ok "Dump creato: $file ($(du -h "$file" | cut -f1))"
    c_info "Copia anche fuori dalla macchina prima di procedere:"
    echo "      scp '$file' utente@server-docker:/percorso/mcslide/database/dumps/"
}

do_restore() {
    load_target_env
    local latest
    latest="${1:-}"
    if [ -z "$latest" ]; then
        latest="$(find "$DUMPS_DIR" -maxdepth 1 -name '*.sql.gz' -printf '%T@ %p\n' 2>/dev/null |
            sort -rn | head -1 | cut -d' ' -f2-)" || true
    fi
    [ -n "$latest" ] && [ -f "$latest" ] || die "nessun dump trovato in $DUMPS_DIR"

    c_info "Ripristino di $(basename "$latest") nel MySQL Docker"
    c_info "Attendo che il container db sia healthy..."
    local id st i
    for ((i = 1; i <= 40; i++)); do
        id="$("${COMPOSE[@]}" ps -q db 2>/dev/null || true)"
        [ -n "$id" ] && st="$(docker inspect -f '{{.State.Health.Status}}' "$id" 2>/dev/null || echo starting)"
        [ "${st:-starting}" = "healthy" ] && break
        sleep 3
    done
    [ "${st:-}" = "healthy" ] || die "il container db non e' healthy"

    # Nome del database di DESTINAZIONE. Nel .env dell'app si chiama
    # DB_DATABASE, ma dentro il container mysql la variabile e' MYSQL_DATABASE:
    # qui le unifichiamo in TARGET_DB e la usiamo ovunque (import + verifica).
    local TARGET_DB
    TARGET_DB="${DB_DATABASE:-}"
    [ -n "$TARGET_DB" ] || TARGET_DB="$("${COMPOSE[@]}" exec -T db printenv MYSQL_DATABASE 2>/dev/null | tr -d '\r')"
    [ -n "$TARGET_DB" ] || die "DB_DATABASE assente in $ENV_FILE e MYSQL_DATABASE assente nel container db"

    # Rileva dump "vecchi" con CREATE DATABASE/USE: finirebbero in un database
    # col nome sbagliato. Il dump del nuovo script non li contiene.
    # (estrazione in una variabile: con `set -o pipefail` un `grep -q` in pipe
    # con `head` e' soggetto a race su SIGPIPE, vedi shellcheck SC2337)
    local hdr
    hdr="$(gunzip -c "$latest" 2>/dev/null | head -80 || true)"
    if grep -qE '^(USE |CREATE DATABASE)' <<<"$hdr"; then
        c_err "ATTENZIONE: il dump contiene 'USE'/'CREATE DATABASE'."
        c_err "Se il vecchio nome e' quello dell'app, va rinominato in '${TARGET_DB}'."
        c_err "Se il dump usa un nome diverso, il DB di destinazione restera' vuoto."
    fi

    # Import via stream nel client MYSQL 8 dell'immagine, nel database
    # dell'applicazione. Il dump puo' arrivare da MySQL 5.7: `sanitize_dump`
    # lo ripulisce dai costrutti che MySQL 8 rifiuta.
    # TARGET_DB entra nel container via `-e`: si evita il quoting annidato.
    gunzip -c "$latest" | sanitize_dump | "${COMPOSE[@]}" exec -T -e TARGET_DB="$TARGET_DB" db sh -c \
        'exec mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$TARGET_DB"'

    c_ok "Ripristino completato"

    # I dump con --databases possono aver creato/riempito un altro schema:
    # verifica che il DB di destinazione contenga davvero delle tabelle.
    local tables
    tables="$("${COMPOSE[@]}" exec -T -e TARGET_DB="$TARGET_DB" db sh -c \
        'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -N -B -e \
        "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = \"$TARGET_DB\""' \
        2>/dev/null | tr -d '\r')" || tables=""
    if [ "${tables:-0}" = "0" ]; then
        c_err "Il database '${TARGET_DB}' risulta vuoto: il dump usava un altro nome."
        c_err "Rilancia ./tools/db-migrate.sh dump con questa versione dello script."
        exit 1
    fi
    c_info "Tabelle importate in '${TARGET_DB}': ${tables}"

    # Allinea lo schema: il dump puo' essere antecedente alle migration nuove
    # (enabled prodotti/magazzini, tabella jobs). L'entrypoint le applica al
    # prossimo riavvio; qui le forziamo subito.
    c_info "Applico le migrazioni mancanti"
    if ! "${COMPOSE[@]}" exec -T php-fpm php artisan migrate --force; then
        c_err "Le migrazioni sono FALLITE. Il dump e' stato importato lo stesso:"
        c_err "i dati NON sono persi, e' lo schema ad essere disallineato."
        c_err 'Causa tipica: la tabella "migrations" del dump non corrisponde ai'
        c_err 'file in database/migrations/ (nomi diversi, o tabelle create fuori'
        c_err 'migrazione). Verifica con:'
        echo '      ./build.sh migrate'
        echo '      docker compose --env-file .env.production -f compose.prod.yml exec php-fpm \'
        echo '          php artisan migrate:status'
        exit 1
    fi
    "${COMPOSE[@]}" exec -T php-fpm php artisan optimize:clear
    c_ok "Schema allineato"
}

case "${1:-}" in
dump) do_dump ;;
restore)
    shift
    do_restore "${1:-}"
    ;;
*) usage ;;
esac
