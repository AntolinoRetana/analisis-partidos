FROM composer:2 AS composer

FROM php:8.3-fpm-bookworm

# Extensiones que necesita Laravel con PostgreSQL
RUN apt-get update \
 && apt-get install -y --no-install-recommends git unzip libpq-dev libzip-dev libicu-dev \
 && docker-php-ext-install pdo_pgsql intl zip bcmath pcntl opcache

# pg_dump y pg_restore de la misma versión que el servidor (PostgreSQL 17), para las copias de seguridad.
# Vienen del repositorio oficial de PostgreSQL (Debian solo trae la 15); sirve en amd64 y arm64.
RUN apt-get install -y --no-install-recommends curl ca-certificates \
 && install -d /usr/share/postgresql-common/pgdg \
 && curl -fsSL -o /usr/share/postgresql-common/pgdg/apt.postgresql.org.asc https://www.postgresql.org/media/keys/ACCC4CF8.asc \
 && echo "deb [signed-by=/usr/share/postgresql-common/pgdg/apt.postgresql.org.asc] https://apt.postgresql.org/pub/repos/apt bookworm-pgdg main" > /etc/apt/sources.list.d/pgdg.list \
 && apt-get update \
 && apt-get install -y --no-install-recommends postgresql-client-17 \
 && rm -rf /var/lib/apt/lists/*

COPY --from=composer /usr/bin/composer /usr/bin/composer

# Mismo usuario que en WSL, para no tener problemas de permisos
ARG UID=1000
ARG GID=1000
RUN groupadd -g ${GID} app && useradd -m -u ${UID} -g ${GID} app

WORKDIR /var/www/html
USER app
