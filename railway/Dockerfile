# Imagen para Railway (temporal, mientras se monta la Raspberry Pi). La laptop y la Pi siguen con docker-compose.
# Un solo contenedor: FrankenPHP sirve la página. Funciona en amd64 y arm64.

# 1. Estilos y JavaScript (Vite)
FROM node:22-bookworm-slim AS estilos
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
RUN npm run build

# 2. Dependencias de PHP (sin las de desarrollo)
FROM composer:2 AS composer

FROM dunglas/frankenphp:1-php8.3-bookworm
RUN install-php-extensions pdo_pgsql intl zip bcmath pcntl opcache
COPY --from=composer /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
COPY --from=estilos /app/public/build ./public/build
RUN composer dump-autoload --optimize --no-dev \
 && php artisan package:discover --ansi \
 && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

# Seguro por defecto: producción y sin detalles de errores (las variables de Railway pueden cambiarlo, no hace falta)
ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr

# Web: migraciones y cachés, y después el servidor en el puerto que da Railway (PORT)
CMD ["sh", "-c", "sh railway/init-app.sh && exec frankenphp php-server --root public/ --listen :${PORT:-8080}"]
