# YTP API image: PHP-FPM with the extensions Laravel + PostgreSQL + Redis need.
# Used by the `api` (php-fpm) and `queue` (queue worker) services.
#
# Build context: repository root (see docker-compose.yml).

FROM composer:2.11 AS composer

FROM php:8.5-fpm-alpine AS base

# Runtime libraries for the extensions below.
RUN apk add --no-cache \
        icu-libs libzip libpng libjpeg-turbo freetype libpq fcgi \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS icu-dev libzip-dev libpng-dev libjpeg-turbo-dev \
        freetype-dev postgresql-dev linux-headers \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql intl zip gd bcmath pcntl \
    && pecl install redis-6.3.0 \
    && docker-php-ext-enable redis \
    && apk del .build-deps \
    && rm -rf /tmp/pear ~/.pearrc

# OPcache is built into PHP 8.5; configure it, plus PHP and FPM settings.
COPY infrastructure/docker/php/conf.d/ytp.ini /usr/local/etc/php/conf.d/zz-ytp.ini
COPY infrastructure/docker/php/fpm/zz-ytp.conf /usr/local/etc/php-fpm.d/zz-ytp.conf

COPY --from=composer /usr/bin/composer /usr/bin/composer
ENV COMPOSER_HOME=/tmp/composer COMPOSER_NO_INTERACTION=1

COPY infrastructure/docker/php/entrypoint.sh /usr/local/bin/ytp-entrypoint
RUN chmod +x /usr/local/bin/ytp-entrypoint

WORKDIR /var/www/api
ENTRYPOINT ["ytp-entrypoint"]
CMD ["php-fpm"]

# FPM health probe used by docker-compose (`php-fpm-healthcheck`-style ping).
HEALTHCHECK --interval=10s --timeout=3s --start-period=10s --retries=5 \
    CMD SCRIPT_NAME=/fpm-ping SCRIPT_FILENAME=/fpm-ping REQUEST_METHOD=GET \
        cgi-fcgi -bind -connect 127.0.0.1:9000 | grep -q pong || exit 1
