# PHP-FPM image for the Laravel API, the queue worker and the scheduler.
# PHP 8.5 matches the version composer.lock was resolved with.
FROM php:8.5-fpm-alpine

# Run as the host user's UID/GID so files written into the bind-mounted
# api/ folder (vendor, storage, logs) stay owned by the developer.
ARG UID=1000
ARG GID=1000

# Runtime libraries plus build deps for the PHP extensions we need:
#   pdo_pgsql  PostgreSQL         redis  phpredis client (cache, queues)
#   pcntl      queue:work signals intl/bcmath/zip  common Laravel needs
RUN apk add --no-cache libpq libzip icu-libs shadow \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS postgresql-dev libzip-dev icu-dev linux-headers \
    && docker-php-ext-install pdo_pgsql pcntl intl bcmath zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps \
    && usermod -u "${UID}" www-data \
    && groupmod -g "${GID}" www-data

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-paydesk.ini

WORKDIR /var/www/html
USER www-data

CMD ["php-fpm"]
