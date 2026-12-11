FROM composer:2.10.2 AS composer

FROM php:8.5.8-fpm-alpine3.23

RUN set -eux; \
    apk add --no-cache fcgi git libpq libzip unzip; \
    apk add --no-cache --virtual .build-deps $PHPIZE_DEPS libzip-dev postgresql-dev; \
    docker-php-ext-install -j"$(nproc)" bcmath pcntl pdo_pgsql zip; \
    apk del .build-deps

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY --chmod=755 docker/php/scripts/php-fpm-healthcheck.sh /usr/local/bin/php-fpm-healthcheck.sh
COPY --chmod=755 docker/php/scripts/laravel-setup.sh /usr/local/bin/laravel-setup.sh
COPY docker/php/conf/development.ini /usr/local/etc/php/conf.d/zzz-overrides.ini

ARG USER_ID=1000
ARG GROUP_ID=1000

RUN set -eux; \
    deluser www-data; \
    group_name="$(getent group "${GROUP_ID}" | cut -d: -f1 || true)"; \
    if [ -z "${group_name}" ]; then \
        group_name=aloware; \
        addgroup -g "${GROUP_ID}" -S "${group_name}"; \
    fi; \
    adduser -D -u "${USER_ID}" -S -G "${group_name}" www-data; \
    echo 'pm.status_path = /status' >> /usr/local/etc/php-fpm.d/zz-docker.conf

WORKDIR /var/www/aloware
USER www-data

EXPOSE 9000

CMD ["php-fpm"]
