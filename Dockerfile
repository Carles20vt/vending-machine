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
