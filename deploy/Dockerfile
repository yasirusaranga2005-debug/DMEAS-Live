# syntax=docker/dockerfile:1

# ---------- Stage 1: build frontend assets (Vite / Echo / Tailwind) ----------
FROM node:22-alpine AS assets
WORKDIR /src
COPY web/package.json web/package-lock.json ./
RUN npm ci
COPY web/resources ./resources
COPY web/public ./public
COPY web/vite.config.js ./
# Vite bakes VITE_REVERB_* into resources/js/echo.js at build time.
# Pass them via --build-arg or docker-compose build.args.
ARG VITE_APP_NAME=DMEAS
ARG VITE_REVERB_APP_KEY=""
ARG VITE_REVERB_HOST=""
ARG VITE_REVERB_PORT=443
ARG VITE_REVERB_SCHEME=https
ENV VITE_APP_NAME=$VITE_APP_NAME \
    VITE_REVERB_APP_KEY=$VITE_REVERB_APP_KEY \
    VITE_REVERB_HOST=$VITE_REVERB_HOST \
    VITE_REVERB_PORT=$VITE_REVERB_PORT \
    VITE_REVERB_SCHEME=$VITE_REVERB_SCHEME
RUN npm run build

# ---------- Stage 2: install PHP dependencies ----------
FROM composer:2 AS vendor
WORKDIR /app
COPY web/composer.json web/composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --optimize-autoloader

# ---------- Stage 3: PHP 8.4-FPM runtime ----------
FROM php:8.4-fpm-bookworm

# System libraries required by PHP extensions (gd, intl, zip, gmp, mbstring, curl, mysql)
RUN apt-get update && apt-get install -y --no-install-recommends \
        ca-certificates \
        libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev \
        libicu-dev libzip-dev libgmp-dev libonig-dev libcurl4-openssl-dev \
        unzip curl \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_mysql mbstring exif pcntl bcmath gd intl zip gmp opcache

COPY deploy/php.ini /usr/local/etc/php/conf.d/99-dmeas.ini

WORKDIR /var/www/html

COPY web/ ./
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /src/public/build ./public/build

# Ensure Laravel writable directories exist with correct ownership
RUN mkdir -p \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        storage/app/private \
        storage/app/dmeas-private \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

# Re-run package discovery now that the full app source is present
RUN php artisan package:discover --ansi || true

EXPOSE 9000
CMD ["php-fpm"]
