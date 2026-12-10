# One-container production image for Render (or any host that runs a single
# Docker web service): nginx serves the built React portal, the payer app's
# browser build at /pay/, and proxies /api to PHP-FPM, while supervisord also
# runs the queue worker and the scheduler.
# Build from the repo root:  docker build -f docker/render/Dockerfile .

# --- 1. Web portal (React + Vite) ---------------------------------------------
FROM node:24-bookworm-slim AS web
WORKDIR /workspace
# Manifests first so the dependency layer is cached between code changes.
# mobile/package.json is only there so the lockfile's workspace list matches.
COPY package.json package-lock.json tsconfig.base.json ./
COPY packages/shared/package.json packages/shared/
COPY web/package.json web/
COPY mobile/package.json mobile/
RUN npm ci --workspace web --workspace packages/shared --include-workspace-root --no-audit --no-fund
COPY packages/shared packages/shared
COPY web web
RUN npm run build -w web

# --- 1b. Payer app, browser build (Expo web export, served at /pay/) ----------
FROM node:24-bookworm-slim AS payer
WORKDIR /workspace
ENV CI=1 EXPO_NO_TELEMETRY=1
COPY package.json package-lock.json tsconfig.base.json ./
COPY packages/shared/package.json packages/shared/
COPY web/package.json web/
COPY mobile/package.json mobile/
RUN npm ci --workspace mobile --workspace packages/shared --include-workspace-root --no-audit --no-fund
COPY packages/shared packages/shared
COPY mobile mobile
# app.json sets baseUrl /pay; the app calls the same site's /api/v1 on web.
RUN cd mobile && npx expo export --platform web --output-dir /out

# --- 2. PHP dependencies ------------------------------------------------------
FROM composer:2 AS vendor
WORKDIR /app
COPY api/composer.json api/composer.lock ./
# Dev packages stay: the demo seeder uses model factories (Faker).
# Scripts run later, once the whole app is present.
RUN composer install --no-interaction --no-progress --no-scripts --prefer-dist --optimize-autoloader --ignore-platform-reqs

# --- 3. Runtime ---------------------------------------------------------------
FROM php:8.5-fpm-alpine

# Same PHP extensions as the dev image, minus Redis (the hosted demo uses the
# database for queues and cache; opcache is built into PHP 8.5). gettext
# provides envsubst for nginx's $PORT.
RUN apk add --no-cache nginx supervisor gettext libpq libzip icu-libs \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS postgresql-dev libzip-dev icu-dev linux-headers \
    && docker-php-ext-install pdo_pgsql pcntl intl bcmath zip \
    && apk del .build-deps

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-paydesk.ini
COPY docker/render/nginx.conf.template /etc/nginx/paydesk.conf.template
COPY docker/render/supervisord.conf /etc/supervisord.conf
COPY docker/render/start.sh /usr/local/bin/paydesk-start

WORKDIR /var/www/html
COPY --chown=www-data:www-data api ./
COPY --chown=www-data:www-data --from=vendor /app/vendor ./vendor
COPY --from=web /workspace/web/dist /var/www/web
COPY --from=payer /out /var/www/pay

RUN chmod +x /usr/local/bin/paydesk-start \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/private \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache

# The portal links payers to the browser app (GET /demo payer_app_url).
ENV PORT=10000 PAYER_APP_URL=/pay/
EXPOSE 10000

CMD ["paydesk-start"]
