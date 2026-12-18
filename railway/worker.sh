#!/bin/bash
# Servicio "worker" de Railway: mismo repo y mismas variables que la web, con este comando de inicio:
#   bash railway/worker.sh
# Corre el programador de tareas (automatizaciones, seguimientos, recordatorios) y la cola de trabajos.

set -e

php artisan config:cache
php artisan event:cache

# Programador: ejecuta app/Console/Kernel.php cada minuto.
php artisan schedule:work &

# Cola: mensajes automáticos y llamadas a Google. Se reinicia cada hora para liberar memoria.
exec php artisan queue:work --tries=3 --backoff=30 --max-time=3600 --sleep=3
