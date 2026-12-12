<?php

namespace App\Listeners;

use App\Events\CasoEntroAEtapa;
use App\Jobs\EnviarMensajeEtapa;

/** Al entrar un caso a una etapa, programa sus mensajes automáticos (de inmediato o tras unos minutos). */
class ProgramarMensajesEtapa
{
    public function handle(CasoEntroAEtapa $evento): void
    {
        $caso = $evento->caso;
        $etapa = $caso->etapa;
        if (! $etapa || ! $caso->instancia || ! $caso->id_contacto || $evento->anterior?->id === $etapa->id) {
            return;
        }

        foreach ($etapa->mensajes() as $i => $m) {
            if (! $m['activo']) {
                continue;
            }
            $job = new EnviarMensajeEtapa($caso->id, $etapa->id, $i, $caso->etapa_desde?->toIso8601String());
            dispatch($m['minutos'] > 0 ? $job->delay(now()->addMinutes($m['minutos'])) : $job);
        }
    }
}
