# syntax=docker/dockerfile:1.7
# PHP runtime shared by the app (php-fpm), horizon, reverb and scheduler services.
FROM php:8.5-fpm-alpine AS base

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN set -eux; \
    apk add --no-cache bash git unzip postgresql-client fcgi tzdata; \
    install-php-extensions \
        bcmath \
        exif \
        gd \
        intl \
        opcache \
        pcntl \
        pdo_pgsql \
        redis \
        zip

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/entrypoint.sh /usr/local/bin/app-entrypoint
RUN chmod +x /usr/local/bin/app-entrypoint

WORKDIR /var/www/html

# ---------------------------------------------------------------------------
# dev: source is bind-mounted; runs as a user matching the host UID/GID so
# files written to storage/ and vendor/ stay editable on the host.
# ---------------------------------------------------------------------------
FROM base AS dev

ARG UID=1000
ARG GID=1000

RUN set -eux; \
    if ! getent group "${GID}" >/dev/null; then addgroup -g "${GID}" app; fi; \
    group_name="$(getent group "${GID}" | cut -d: -f1)"; \
    if ! getent passwd "${UID}" >/dev/null; then adduser -D -u "${UID}" -G "${group_name}" -h /home/app app; fi; \
    mkdir -p /home/app/.composer && chown -R "${UID}:${GID}" /home/app /var/www/html

ENV COMPOSER_HOME=/home/app/.composer

USER ${UID}:${GID}

ENTRYPOINT ["app-entrypoint"]
CMD ["php-fpm", "-F"]
