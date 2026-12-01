#!/bin/bash
# Pre-deploy de Railway: corre antes de cada despliegue, con las variables de entorno ya cargadas.
# Si algo falla (por ejemplo una migración), Railway cancela el despliegue y deja la versión anterior.

set -e

# Migraciones de la base de datos
php artisan migrate --force

# Limpiar y volver a generar las cachés de Laravel
php artisan optimize:clear
php artisan config:cache
php artisan event:cache
php artisan route:cache
php artisan view:cache
