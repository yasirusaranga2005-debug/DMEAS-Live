# syntax=docker/dockerfile:1

# ---------- Base PHP 8.4-FPM with required extensions ----------
FROM php:8.4-fpm-bookworm AS php-base

RUN apt-get update && apt-get install -y --no-install-recommends \
        ca-certificates \
        libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev \
        libicu-dev libzip-dev libgmp-dev libonig-dev libcurl4-openssl-dev \
        unzip curl \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_mysql mbstring exif pcntl bcmath gd intl zip gmp opcache \
    && rm -rf /var/lib/apt/lists/*

# ---------- Stage 1: install PHP dependencies with exact PHP 8.4 extensions ----------
FROM php-base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY web/composer.json web/composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --optimize-autoloader

# ---------- Stage 2: build frontend assets (Vite 8 / Echo / Tailwind 4) ----------
# Uses Debian glibc (node:22-bookworm-slim) and omits the Windows-generated package-lock.json
# so npm resolves Linux native optional binaries (@rolldown/binding, @tailwindcss/oxide, lightningcss).
FROM node:22-bookworm-slim AS assets
RUN apt-get update && apt-get install -y --no-install-recommends ca-certificates && rm -rf /var/lib/apt/lists/*
WORKDIR /src
COPY web/package.json ./
RUN npm install --ignore-scripts --no-audit --no-fund
COPY --from=vendor /app/vendor ./vendor
COPY web/resources ./resources
COPY web/public ./public
COPY web/vite.config.js ./
RUN mkdir -p storage/framework/views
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

# ---------- Stage 3: final PHP 8.4-FPM runtime ----------
FROM php-base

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

RUN php artisan package:discover --ansi || true

EXPOSE 9000
CMD ["php-fpm"]
