FROM composer:2 AS composer

FROM php:8.3-fpm-bookworm

# Extensiones que necesita Laravel con PostgreSQL
RUN apt-get update \
 && apt-get install -y --no-install-recommends git unzip libpq-dev libzip-dev libicu-dev \
 && docker-php-ext-install pdo_pgsql intl zip bcmath pcntl opcache

COPY --from=composer /usr/bin/composer /usr/bin/composer

# Mismo usuario que en WSL, para no tener problemas de permisos
ARG UID=1000
ARG GID=1000
RUN groupadd -g ${GID} app && useradd -m -u ${UID} -g ${GID} app

WORKDIR /var/www/html
USER app
