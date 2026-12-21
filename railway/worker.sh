#!/bin/bash
# Servicio "worker" de Railway: mismo repo y mismas variables que la web, con este comando de inicio:
#   bash railway/worker.sh
# Corre el programador de tareas (automatizaciones, seguimientos, recordatorios) y la cola de trabajos.
# Si cualquiera de los dos termina (la cola lo hace cada hora) o se cae, se vuelve a levantar aquí mismo: no depende
# de la política de reinicio de Railway.

set -e

php artisan config:cache
php artisan event:cache

set +e

# Mantiene un proceso corriendo. Al detener el servicio (SIGTERM) deja que termine lo que está haciendo.
mantener() {
    local nombre=$1 detener=0 hijo='' codigo
    shift
    trap 'detener=1; [ -n "$hijo" ] && kill -TERM "$hijo" 2>/dev/null' TERM INT
    while [ "$detener" = 0 ]; do
        "$@" &
        hijo=$!
        wait "$hijo"
        codigo=$?
        if [ "$detener" = 1 ]; then
            wait "$hijo" 2>/dev/null
            break
        fi
        echo "[worker] $nombre terminó (código $codigo); se levanta de nuevo."
        sleep 3
    done
}

# Programador: ejecuta app/Console/Kernel.php cada minuto.
mantener programador php artisan schedule:work &
programador=$!

# Cola: respuestas del bot, notificaciones y mensajes automáticos. Se reinicia cada hora para liberar memoria.
mantener cola php artisan queue:work --tries=3 --backoff=30 --max-time=3600 --sleep=3 &
cola=$!

trap 'kill -TERM "$programador" "$cola" 2>/dev/null' TERM INT
wait "$programador" "$cola"
# La señal interrumpe el primer wait: se espera a que ambos cierren bien.
wait "$programador" "$cola"
