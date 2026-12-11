# syntax=docker/dockerfile:1
# MCSlide WMS — immagine applicativa di PRODUZIONE (php-fpm).
#
# Multi-stage: estensioni PHP + dipendenze + asset si compilano nel builder,
# nel runtime finiscono solo i file necessari. Niente dev deps.
#
# VERSIONE PHP: 8.2, non 8.3. composer.lock fissa nette/schema v1.2.3 e
# nette/utils v4.0.0, che dichiarano `php >=... <8.3`: con PHP 8.3 `composer
# install` fallisce con "does not satisfy that requirement". 8.2 e' l'ultima
# versione compatibile con il lock e con Laravel 9.
#
# NOTE SUI NOMI DELLE LIBRERIE: l'immagine base php:8.2-fpm e' Debian 13
# (trixie), quindi i pacchetti runtime hanno nomi diversi da Debian 12:
# libicu76 (non libicu72), libzip5 (non libzip4), libpng16-16t64,
# libfreetype-dev (non libfreetype6-dev). Se un domani la base cambia,
# `apt-get install` fallira' dicendo esattamente quale nome non esiste.
#
# ATTENZIONE ARCHITETTURA: wkhtmltopdf (h4cc/*-amd64 nel progetto) e' un
# binario x86_64 precompilato. Questa immagine va costruita SOLO per
# linux/amd64 (default su VPS x86). Su ARM i PDF falliscono.

# ---------- Stage 1: builder ----------
FROM php:8.2-fpm AS builder

ENV DEBIAN_FRONTEND=noninteractive

# Toolchain + librerie di sviluppo per compilare le estensioni, e node/npm per
# gli asset (su Debian 13 sono in apt: nessun repo nodesource da aggiungere).
RUN --mount=type=cache,target=/var/cache/apt,sharing=locked \
    apt-get update && apt-get install -y --no-install-recommends \
        curl ca-certificates git unzip zip nodejs npm \
        libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev \
        libfreetype-dev libonig-dev libxml2-dev \
        libssl-dev \
        autoconf dpkg-dev file g++ gcc libc-dev make pkg-config re2c \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_mysql intl zip bcmath gd opcache pcntl exif \
    && rm -rf /var/lib/apt/lists/*

# Estensione phpredis. Laravel qui ha REDIS_CLIENT=phpredis (config/database.php):
# senza questa estensione il worker muore con `Class "Redis" not found`.
# `--no-interaction` accetta i default.
RUN pecl install redis \
    && docker-php-ext-enable redis

RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

WORKDIR /var/www

# Solo i manifest: finche' i lock non cambiano, questo layer resta in cache.
# `--no-scripts` perche' artisan non e' ancora stato copiato.
COPY composer.json composer.lock ./
RUN --mount=type=cache,target=/root/.cache/composer \
    composer install --no-dev --no-interaction --no-progress --prefer-dist \
        --no-scripts --no-autoloader

COPY package.json package-lock.json ./
RUN --mount=type=cache,target=/root/.npm npm ci --ignore-scripts

COPY . /var/www

# Autoload ottimizzato (esegue anche package:discover via post-autoload-dump).
RUN --mount=type=cache,target=/root/.cache/composer \
    composer dump-autoload --no-dev --optimize --no-interaction

# Asset frontend (resources/js/app.js via Vite). Il manifest finisce in
# public/build dentro l'immagine: il volume `public` lo riallinea a ogni avvio.
RUN npm run build && rm -rf node_modules

# ---------- Stage 2: runtime ----------
FROM php:8.2-fpm

ENV DEBIAN_FRONTEND=noninteractive
ENV TZ=Europe/Rome

# 1) librerie condivise delle estensioni compilate nel builder
#    (intl, zip, gd, ...)
# 2) librerie che servono a wkhtmltopdf (patched qt) + font per i PDF
# 3) mysql-client per il backup/ripristino e netcat per l'healthcheck
RUN --mount=type=cache,target=/var/cache/apt,sharing=locked \
    apt-get update && apt-get install -y --no-install-recommends \
        libicu76 libzip5 libpng16-16t64 libjpeg62-turbo libfreetype6 \
        libonig5 libxml2 \
        libxrender1 libfontconfig1 libx11-6 libxext6 libxcb1 libexpat1 \
        libbrotli1 libuuid1 \
        fonts-dejavu-core fonts-liberation \
        default-mysql-client netcat-openbsd redis-tools tzdata ca-certificates \
    && ln -snf /usr/share/zoneinfo/$TZ /etc/localtime && echo $TZ > /etc/timezone \
    && rm -rf /var/lib/apt/lists/*

# Le estensioni non native vivono SOLO nello stage builder: senza questo COPY
# il runtime ripartirebbe da php:8.2-fpm con le sole estensioni di base.
COPY --from=builder /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=builder /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/

COPY docker/prod/php.ini /usr/local/etc/php/conf.d/zz-mcs.ini
COPY docker/prod/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint

WORKDIR /var/www
COPY --chown=www-data:www-data --from=builder /var/www /var/www

# Copia "pulita" per riallineare il volume `public` a ogni redeploy
# (gli asset Vite hanno un hash: un volume vecchio servirebbe CSS/JS superati).
COPY --chown=www-data:www-data --from=builder /var/www/public /var/www/public-init

RUN mkdir -p /var/www/storage/framework/{cache/data,sessions,views} \
             /var/www/storage/logs \
             /var/www/storage/app/{public,livewire-tmp,warehouse_import_file} \
             /var/www/bootstrap/cache \
    && chown -R www-data:www-data /var/www/storage /var/www/bootstrap/cache

# HOME scrivibile: `php artisan tinker` (psysh) vuole ~/.config/psysh e
# www-data non ha una home propria. /tmp e' sempre scrivibile.
ENV HOME=/tmp

USER www-data
ENTRYPOINT ["entrypoint"]
EXPOSE 9000
CMD ["php-fpm"]
