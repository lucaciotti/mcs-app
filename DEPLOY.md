# Deploy in Docker — MCSlide WMS

Passaggio dal server attuale (Apache + MySQL + installazione fisica) a un server
dove gira **solo Docker**, dietro a **Nginx Proxy Manager** (NPM) che fa da
reverse proxy e termina il TLS.

Leggi tutto **prima** di iniziare. I punti critici sono segnalati con ⚠️.

---

## 0. Cosa contiene lo stack

| Servizio   | Immagine / build              | Ruolo                                             | Porta host        |
|------------|-------------------------------|---------------------------------------------------|-------------------|
| `web`      | `docker/prod/nginx.Dockerfile`| nginx che serve `public/`                         | `WEB_PORT` (8090) |
| `php-fpm`  | `docker/prod/Dockerfile`      | Laravel; **unico** servizio che applica le migrationi | —              |
| `worker`   | stessa immagine php-fpm       | coda `importFiles` (import Excel) + `default`     | —                 |
| `scheduler`| stessa immagine php-fpm       | `php artisan schedule:work`                       | —                 |
| `db`       | `mysql:8.0`                   | database                                          | `DB_HOST_PORT` (3307) solo 127.0.0.1 |
| `redis`    | `redis:7-alpine`              | cache + sessioni                                  | —                 |
| `backup`   | `mysql:8.0`                   | dump giornaliero in volume `mcs-backups` (14 gg)  | —                 |

Volumi: `mcs-public` (asset), `mcs-storage` (upload/log/cache), `mcs-mysql`,
`mcs-redis`, `mcs-backups`.

File aggiunti per questo stack:

- `compose.prod.yml` — lo stack.
- `docker/prod/Dockerfile`, `docker/prod/nginx.Dockerfile`,
  `docker/prod/nginx.conf.template`, `docker/prod/php.ini`,
  `docker/prod/entrypoint.sh`.
- `env.production.example` — modello di config (`.env.production` lo genera `build.sh`).
- `build.sh` — build + avvio + verifica.
- `tools/db-migrate.sh` — dump dal MySQL fisico + ripristino nel MySQL Docker.
- `.dockerignore` — contesto di build pulito.

---

## 1. Prerequisiti sul server Docker

- Docker + plugin `docker compose` (v2).  Verifica: `docker compose version`.
- `openssl`, `curl`, `mysqldump` (`apt install mysql-client`).
- Le porte `8090` e `3307` libere (NPM occupa già la 80/443).

> **Perché porte diverse:** MySQL di sistema e Apache tengono occupate 3306/80/443.
> Lo stack usa **8090** per nginx e **3307** per MySQL (quest'ultima solo su
> `127.0.0.1`).

> ⚠️ **Architettura CPU.** `wkhtmltopdf` (i binari `h4cc/*-amd64`) esiste solo
> per **x86_64**. Costruisci l'immagine su host amd64: su ARM i PDF si rompono.

---

## 2. Preparare i file sul nuovo server

```bash
# sul server Docker
git clone <repo> mcs-app && cd mcs-app
# oppure rsync/copia la cartella del progetto (esclusa node_modules/vendor/.env)
```

Copia **anche** (non finiscono in git):
- il `.env` attuale (solo come riferimento per ricavare i valori reali della
  config, MAIL_* in particolare — NON va copiato dentro l'immagine);
- gli eventuali allegati già presenti in `storage/app/` (vedi sezione 5).

---

## 3. Primo avvio dello stack

```bash
chmod +x build.sh tools/db-migrate.sh
./build.sh
```

Alla prima esecuzione `build.sh`:

1. chiede **dominio pubblico**, `WEB_PORT` e `DB_HOST_PORT`;
2. crea `.env.production` generando `APP_KEY`, `DB_PASSWORD`,
   `DB_ROOT_PASSWORD` casuali (permessi `600`);
3. costruisce le immagini, avvia i container, attende `php-fpm` healthy;
4. applica le migrazioni e verifica che l'app risponda.

> ⚠️ **Compila a mano le voci SMTP** (`MAIL_HOST`/`MAIL_USERNAME`/`MAIL_PASSWORD`)
> dentro `.env.production`: `build.sh` non conosce il tuo provider di posta.
> Dopo la modifica: `docker compose --env-file .env.production -f compose.prod.yml up -d`.

Verifica:

```bash
curl http://127.0.0.1:8090/healthz      # → ok
./build.sh ps
```

---

## 4. Migrare il database dal MySQL fisico

### 4a. Sul server ATTUALE (prima di spegnere MySQL) — il dump

Copia la cartella `tools/` sul server attuale ed esegui il **dump** lì:

```bash
# sul server ATTUALE (MySQL fisico)
SRC_DB_NAME=ibp_oms SRC_DB_USER=root SRC_DB_PASS='<password>' \
    ./tools/db-migrate.sh dump
# → database/dumps/ibp_oms-<timestamp>.sql.gz
```

> Le credenziali reali del DB attuale le trovi nel `.env` del server corrente
> (`DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`). Qui l'esempio usa `ibp_oms`,
> ma il DB nuovo si chiama come `DB_DATABASE` in `.env.production` (default
> `mcslide`). **Non è un problema**: lo script NON usa `--databases`, quindi il
> dump non contiene `CREATE DATABASE` / `USE` e si importa in qualunque nome.

Dump manuale equivalente (stesse opzioni: transazione singola → nessun blocco
scritture; niente `--databases`, altrimenti il dump porta con sé il nome
vecchio):

```bash
mysqldump -h 127.0.0.1 -P 3306 -u root -p \
    --single-transaction --quick --routines --triggers \
    --default-character-set=utf8mb4 \
    ibp_oms | gzip > ibp_oms-$(date +%Y%m%d-%H%M).sql.gz
```

Copia il file sul server Docker:

```bash
# dall'attuale → docker
scp ibp_oms-<ts>.sql.gz utente@server-docker:~/mcs-app/database/dumps/
```

### 4b. Sul server Docker — il ripristino

```bash
# sul server DOCKER
cd mcs-app
mkdir -p database/dumps && cp ~/ibp_oms-<ts>.sql.gz database/dumps/
./tools/db-migrate.sh restore database/dumps/ibp_oms-<ts>.sql.gz
```

Lo script, in ordine:

1. attende che il container `db` sia `healthy`;
2. **ripulisce** il dump dai costrutti che MySQL 8 rifiuta quando il dump
   arriva da MySQL 5.7 — in particolare
   `ERROR 1231: Variable 'sql_mode' can't be set to the value of
   'NO_AUTO_CREATE_USER'` — e dai `DEFINER=` su viste/trigger/procedure;
3. importa nel database di destinazione (`DB_DATABASE`, o `MYSQL_DATABASE` del
   container come fallback);
4. **verifica** che il DB contenga delle tabelle e si ferma con un errore
   chiaro se è rimasto vuoto (indizio di un dump con `USE`/`CREATE DATABASE`);
5. lancia `php artisan migrate --force`, perché sul DB ripristinato mancano le
   migration nuove:
   - `2026_12_10_161500_add_enabled_to_products.php`
   - `2026_12_10_162000_add_enabled_to_warehouses.php`
   - `2026_12_10_170000_create_jobs_table.php` (tabella coda import)

   Se le migrazioni falliscono (tipico: la tabella `migrations` del dump non
   corrisponde ai file in `database/migrations/`) lo script **non** cancella
   nulla: i dati restano importati e l'errore indica come diagnosticare.

Verifica:

```bash
docker compose --env-file .env.production -f compose.prod.yml exec php-fpm \
    php artisan migrate:status
docker compose --env-file .env.production -f compose.prod.yml exec php-fpm \
    php artisan tinker --execute="echo \App\Models\Product::count().' prodotti';"
```

> ⚠️ Se hai usato `--databases` a mano, il dump contiene `USE ibp_oms`: i dati
> finiscono nello schema `ibp_oms`, non in `mcslide`, e il passo 4 te lo dice.
> Rimedio: rifai il dump senza `--databases`.
>
> ℹ️ Il vecchio MySQL di sistema non va disinstallato: resta la via di rollback
> (sezione 11).

---

## 5. Allegati e file caricati (facoltativo)

Se sul server attuale ci sono file caricati (import Excel in
`storage/app/warehouse_import_file`, PDF in `storage/app/public/tmp_pdf`,
`storage/app/public/` in generale), copiali nel volume `mcs-storage`:

```bash
# server DOCKER
docker compose --env-file .env.production -f compose.prod.yml cp \
    ./allegati/. php-fpm:/var/www/storage/app/public/
docker compose --env-file .env.production -f compose.prod.yml exec php-fpm \
    chown -R www-data:www-data /var/www/storage
```

---

## 6. Nginx Proxy Manager

In NPM crea un **Proxy Host**:

- **Domain Names**: il dominio pubblico (es. `wms.example.com`)
- **Scheme**: `http`
- **Forward Hostname/IP**: l'IP del server Docker (o il nome del container, se
  NPM condivide la stessa rete)
- **Forward Port**: `8090` (`WEB_PORT`)
- **Block Common Exploits**: attivo
- **Websockets Support**: attivo (Livewire ne ha bisogno)
- **SSL**: richiedi il certificato Let's Encrypt, attiva *Force SSL*

> ⚠️ Assicurati che NPM inoltri gli header `X-Forwarded-Proto`
> (`proxy_set_header X-Forwarded-Proto $scheme;` — è il default di NPM).
> Senza quello Laravel vedrebbe solo `http` e bloccherebbe CSS/JS come Mixed
> Content. `docker/prod/nginx.conf.template` li inoltra a PHP, e
> `TrustProxies` (`$proxies = "*"`) li accetta.
>
> ⚠️ Non usare `APP_URL` diverso dal dominio pubblico: serve a generare URL
> assoluti (asset, redirect, link notifiche).

---

## 7. Spegnere i servizi fisici

**Solo dopo** che NPM serve il dominio e il DB è stato ripristinato:

```bash
# sul server ATTUALE
sudo systemctl stop apache2 mysql
sudo systemctl disable apache2 mysql     # per non farli ripartire al reboot
```

Tieni per qualche giorno il vecchio MySQL **fermo ma non disinstallato**
(`sudo systemctl stop mysql` senza `purge`), così puoi tornare indietro.

---

## 8. Comandi utili (cheatsheet)

```bash
# stack
./build.sh                 # build + up + verifica
./build.sh up              # solo up
./build.sh down            # ferma (i volumi restano)
./build.sh ps
./build.sh logs php-fpm
./build.sh migrate

# licenza esportazioni (inventario / statistiche)
./build.sh license            # interattivo: mostra lo stato e chiede se attivare
./build.sh license status     # solo stato
./build.sh license on         # abilita per l'esercizio corrente
./build.sh license on 2027    # abilita per un esercizio specifico
./build.sh license off        # disabilita

# invocazione diretta equivalente
docker compose --env-file .env.production -f compose.prod.yml ps
docker compose --env-file .env.production -f compose.prod.yml logs -f web

# database
docker compose --env-file .env.production -f compose.prod.yml exec db \
    mysql -uroot -p"$DB_ROOT_PASSWORD"

# dump a caldo dal container (equivalente al backup giornaliero)
docker compose --env-file .env.production -f compose.prod.yml exec -T db \
    sh -c 'mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction \
    --quick --routines --triggers "$MYSQL_DATABASE"' | gzip \
    > database/dumps/mcslide-$(date +%Y%m%d-%H%M).sql.gz

# ripristino
./tools/db-migrate.sh restore database/dumps/mcslide-<ts>.sql.gz

# copiare il volume backup fuori dal server (fa parte del backup!)
docker run --rm -v mcs-app_mcs-backups:/b -v "$PWD":/out alpine \
    tar czf /out/backups.tar.gz -C /b .
```

---

## 8b. Licenza delle esportazioni

Le esportazioni di **inventario** (Export Xls Totali+Costo, Magazzino/Reparto,
GESTIONALE, Prodotti in giacenza) e il **proforma prodotti** sono consentite
solo per l'**esercizio coperto dalla licenza**.

I pulsanti di export restano **sempre visibili**: il blocco scatta solo al
tentativo di esportare un inventario di un esercizio diverso da quello
licenziato. Così l'utente vede sempre le funzionalità disponibili e riceve un
messaggio chiaro solo quando prova a uscire dall'esercizio licenziato.

Due variabili in `.env.production` (lette da `config/license.php`):

```dotenv
EXPORT_LICENSE_ENABLED=true     # false = nessun esercizio esportabile
EXPORT_LICENSE_YEAR=2026        # esercizio coperto dalla licenza
```

Gestione con il comando dedicato (modifica il file e ricrea i container):

```bash
./build.sh license          # stato + domanda interattiva
./build.sh license status   # solo stato
./build.sh license on       # attiva per l'esercizio corrente
./build.sh license on 2027  # attiva per un esercizio preciso
./build.sh license off      # disattiva
```

Quando l'export non è consentito:

- i pulsanti restano al loro posto (menu bulk delle misurazioni e proforma);
- l'export dell'esercizio licenziato funziona normalmente;
- l'export di un **esercizio diverso** viene bloccato con il messaggio
  *«Licenza non abilitata per l'esercizio YYYY: le esportazioni sono consentite
  solo per l'esercizio ZZZZ…»*, mostrato in cima alla pagina.

Il controllo avviene sull'esercizio effettivamente esportato: per il proforma
è il parametro `?year=` della richiesta, per gli export inventario è l'anno
della sessione inventariale selezionata. Il blocco è applicato sia nel
componente Livewire sia nel middleware `EnsureExportLicense` sulle route, così
non è aggirabile chiamando l'URL direttamente.

---

## 9. Note e limiti

- **Migrazioni**: le applica solo `php-fpm` all'avvio (variabile `RUN_MIGRATIONS`).
  `worker` e `scheduler` condividono l'immagine ma la impostano a `0`.
- **Import Excel**: `worker` resta in ascolto sulla coda `importFiles`. Se lo
  fermi, gli import restano in coda (visibili in `jobs`) e ripartono al riavvio.
- **Backup**: il dump finisce nel volume `mcs-backups` sul server. Un backup che
  vive solo sul server **non è un backup**: sincronizzalo fuori (rsync/S3).
- **`DB_PORT` vs `DB_HOST_PORT`**: `DB_PORT` e' la porta del DB *dentro* la rete
  Docker (3306, usata dall'app); `DB_HOST_PORT` e' la porta pubblicata
  sull'host (3307, solo per dump/ripristino). Non coincidono e non vanno confuse.
- **`public/build`**: gli asset Vite vengono compilati nell'immagine e il volume
  `mcs-public` viene riallineato a **ogni** avvio dell'entrypoint. Se pubblichi
  manualmente asset in `public/`, non finiranno nel volume: mettili nell'immagine
  o in `storage/app/public`.
- **Log**: `php-fpm` scrive su stderr → `docker logs`. Il log applicativo di
  Laravel resta in `storage/logs/laravel.log` (volume `mcs-storage`).
- **PDF**: richiede `wkhtmltopdf` binario x86_64 + libs X11/font installate
  nell'immagine. Da verificare con un export reale (vedi sezione 10).
- **HTTPS in `APP_URL`**: metti sempre l'URL pubblico `https://…`, mai `http` e
  mai con la porta interna: gli URL assoluti nelle email/notifiche devono
  combaciare con quello che vede il browser.

---

## 10. Verifica finale (prima di spegnere l'altro server)

- [ ] `curl http://127.0.0.1:8090/healthz` → `ok`
- [ ] Il dominio via NPM si apre in **https**, CSS/JS caricati (no Mixed Content)
- [ ] Login funziona (utente reale).
- [ ] Prodotti e Magazzini: badge Stato + bulk Abilita/Disabilita (solo admin/manager).
- [ ] Un export/import Excel va a buon fine (usa il `worker`).
- [ ] Un report PDF si genera (wkhtmltopdf).
- [ ] `docker compose … logs worker` senza errori dopo un import.

```bash
./build.sh logs worker
```

---

## 11. Rollback

Se qualcosa non torna:

```bash
./build.sh down                      # ferma Docker
sudo systemctl start apache2 mysql   # riaccende i servizi fisici
```

I dati restano intatti sia nei volumi Docker sia nel MySQL di sistema (che non
hai disinstallato). Ripristinare `APP_URL` dell'host fisico non è necessario se
non hai spento nulla.
