# syntax=docker/dockerfile:1
# ─────────────────────────────────────────────────────────────
# An-Nur Smart System — image produksi (multi-stage)
# Stage 1: build asset Vite (Vue)  →  Stage 2: composer deps  →  Stage 3: runtime
# Runtime = php-fpm + nginx + supervisor (php-fpm, nginx, queue:work, scheduler)
# ─────────────────────────────────────────────────────────────

# ---- Stage 1: composer dependencies (prod) ----
# Didahulukan karena stage asset butuh vendor/tightenco/ziggy saat build Vite.
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --prefer-dist \
    --no-interaction --optimize-autoloader --ignore-platform-reqs

# ---- Stage 2: build frontend (Vite) ----
FROM node:20-alpine AS assets
WORKDIR /app
COPY package*.json ./
# package-lock.json dibuat di Windows → binary native rollup utk Linux-musl
# (Alpine) tak ikut, npm menghormati lockfile shg tetap bug "Cannot find
# module @rollup/rollup-linux-x64-musl". Hapus lockfile agar npm resolve
# ulang optional deps sesuai platform/arch container. (Bug npm optional deps.)
RUN rm -f package-lock.json && npm install --no-audit --no-fund
COPY . .
# app.js mengimpor ZiggyVue dari vendor/tightenco/ziggy (bukan npm) → sediakan
# paket itu dari stage vendor sebelum build agar Vite bisa me-resolve.
COPY --from=vendor /app/vendor/tightenco/ziggy ./vendor/tightenco/ziggy
RUN npm run build

# ---- Stage 3: runtime ----
FROM php:8.2-fpm-alpine AS runtime
WORKDIR /var/www/html

# Ekstensi PHP + nginx + supervisor
RUN apk add --no-cache \
        nginx supervisor bash \
        icu-dev oniguruma-dev libzip-dev libpng-dev freetype-dev libjpeg-turbo-dev libwebp-dev \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_mysql mbstring bcmath gd zip exif pcntl intl opcache \
    && apk del .build-deps \
    # nginx dijalankan sbg www-data → folder kerja/temp-nya (default milik user
    # 'nginx', mode 700) harus dimiliki www-data, jika tidak upload besar (foto
    # kamera) yang di-buffer ke client_body_temp → "Permission denied" → 500 nginx.
    && chown -R www-data:www-data /var/lib/nginx

# Kode aplikasi + hasil build dari stage sebelumnya
COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build

# Konfigurasi runtime
COPY docker/php.ini          /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/nginx.conf       /etc/nginx/nginx.conf
COPY docker/supervisord.conf /etc/supervisord.conf
COPY docker/entrypoint.sh    /usr/local/bin/entrypoint.sh

RUN chmod +x /usr/local/bin/entrypoint.sh \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views \
               storage/logs storage/app/public bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

# Penanda build. Sengaja diletakkan PALING AKHIR: setiap nilai baru
# membatalkan cache lapisan di bawahnya, jadi kalau ARG ini ada di atas, tiap
# deploy akan membangun ulang seluruh image dari nol. .git tidak ikut ke dalam
# image (lihat .dockerignore), karena itu sha-nya harus disuntikkan dari luar.
ARG APP_BUILD=""
ENV APP_BUILD=${APP_BUILD}

EXPOSE 80
ENTRYPOINT ["entrypoint.sh"]
CMD ["supervisord", "-c", "/etc/supervisord.conf"]
