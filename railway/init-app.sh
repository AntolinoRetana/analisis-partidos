#!/bin/sh
# Al arrancar el servicio web en Railway: migraciones y cachés de Laravel.
# Va en el arranque (no en "Pre-Deploy"): Railway corre el pre-deploy en otro contenedor y ahí las cachés se pierden.
set -e

php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
