<?php

namespace App\Listeners;

use App\Events\CasoEntroAEtapa;
use App\Jobs\EnviarMensajeEtapa;
use App\Services\AvanceAutomatico;

/** Al entrar un caso a una etapa, programa sus mensajes automáticos y el paso automático a otra etapa. */
class ProgramarMensajesEtapa
{
    public function __construct(private AvanceAutomatico $avance) {}

    public function handle(CasoEntroAEtapa $evento): void
    {
        $caso = $evento->caso;
        $etapa = $caso->etapa;
        if (! $etapa || $evento->anterior?->id === $etapa->id) {
            return;
        }
        $this->avance->alEntrar($evento);
        if (! $caso->instancia || ! $caso->id_contacto) {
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
