# syntax=docker/dockerfile:1

ARG PHP_VERSION=8.4

FROM composer:2 AS composer

# ---------------------------------------------------------------------------
# dev: everything needed to run the test suites and the QA tools
# ---------------------------------------------------------------------------
FROM php:${PHP_VERSION}-cli-alpine AS dev

ARG UID=1000
ARG GID=1000

RUN apk add --no-cache --virtual .build-deps $PHPIZE_DEPS linux-headers \
    && pecl install pcov \
    && docker-php-ext-enable pcov \
    && apk del .build-deps \
    && apk add --no-cache git unzip

COPY --from=composer /usr/bin/composer /usr/bin/composer

# Reuse the group when the GID already exists in the image (e.g. GID 20 on macOS).
RUN getent group "${GID}" > /dev/null || addgroup -g "${GID}" app \
    && adduser -D -u "${UID}" -G "$(getent group "${GID}" | cut -d: -f1)" app

ENV COMPOSER_CACHE_DIR=/tmp/composer-cache

WORKDIR /app
USER app

# ---------------------------------------------------------------------------
# vendor: runtime dependencies and an authoritative class map, built on the
# same PHP as the runtime so the platform check is meaningful
# ---------------------------------------------------------------------------
FROM php:${PHP_VERSION}-cli-alpine AS vendor

RUN apk add --no-cache unzip
COPY --from=composer /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-autoloader --no-scripts --no-interaction --no-progress
# The class map can only be built once the classes are there.
COPY src/ src/
RUN composer dump-autoload --no-dev --classmap-authoritative \
    && composer check-platform-reqs --no-dev

# ---------------------------------------------------------------------------
# prod: only what `bin/vending` needs, run by a non-root user
# ---------------------------------------------------------------------------
FROM php:${PHP_VERSION}-cli-alpine AS prod

# Production PHP settings; errors go to standard error, never mixed with the
# responses on standard output.
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf 'display_errors = stderr\n' > "$PHP_INI_DIR/conf.d/zz-console.ini" \
    && adduser -D -u 1000 app

WORKDIR /app
COPY --from=vendor /app/vendor/ vendor/
COPY composer.json ./
COPY bin/ bin/
COPY config/ config/
COPY src/ src/
# The state directory belongs to the runtime user, so a named volume mounted
# on it starts writable.
RUN mkdir -p var/state && chown -R app:app var

USER app
VOLUME /app/var/state
ENTRYPOINT ["/app/bin/vending"]
