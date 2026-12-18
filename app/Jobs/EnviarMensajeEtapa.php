<?php

namespace App\Jobs;

use App\Models\Caso;
use App\Models\Dispositivos;
use App\Services\AvanceAutomatico;
use App\Services\AvanceIa;
use App\Services\Crm;
use App\Services\EvolutionApi;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

/**
 * Envía un mensaje automático de una etapa por el número del caso. Solo si el caso sigue en esa etapa
 * (si salió y volvió, $desde ya no coincide y no se repite). Queda en el historial del caso.
 */
class EnviarMensajeEtapa implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 150;

    public function __construct(public int $casoId, public int $etapaId, public int $indice, public ?string $desde) {}

    public function handle(EvolutionApi $api, Crm $crm, AvanceAutomatico $avance): void
    {
        $caso = Caso::with(['contacto', 'etapa', 'embudo', 'asignado'])->find($this->casoId);
        if (! $caso || $caso->id_etapa !== $this->etapaId || ! $caso->etapa || ! $caso->contacto?->jid || ! $caso->instancia) {
            return;
        }
        // Margen de 2 s: la base de datos redondea los microsegundos.
        if ($this->desde && (! $caso->etapa_desde || abs($caso->etapa_desde->diffInSeconds(Carbon::parse($this->desde), false)) > 2)) {
            return;
        }
        $mensaje = $caso->etapa->mensajes()[$this->indice] ?? null;
        if (! $mensaje || ! $mensaje['activo']) {
            return;
        }
        // El número debe seguir siendo de la cuenta.
        if (! Dispositivos::where('instancia', $caso->instancia)->where('id_usuario', $caso->id_cuenta)->exists()) {
            return;
        }

        $texto = self::componer($mensaje['texto'], $caso);
        try {
            AvanceIa::marcarAutomatico($caso->instancia, $texto);
            $api->send($caso->instancia, 'sendText', ['number' => $caso->contacto->jid, 'text' => $texto]);
            $crm->evento($caso, null, 'automatizacion', "Mensaje automático («{$caso->etapa->nombre}»): {$texto}", ['etapa' => $caso->etapa->id]);
        } catch (\Throwable $e) {
            $crm->evento($caso, null, 'automatizacion', 'No se pudo enviar el mensaje automático: '.mb_substr($e->getMessage(), 0, 200), ['etapa' => $caso->etapa->id, 'error' => true]);

            return;
        }
        // "Pasar a otra etapa después de los mensajes": lo programa el último en salir.
        $avance->trasMensaje($caso, $caso->etapa, $this->indice, $this->desde);
    }

    /** Reemplaza las variables: {nombre}, {caso}, {etapa}, {embudo}, {responsable}. */
    public static function componer(string $texto, Caso $caso): string
    {
        $nombre = trim((string) $caso->contacto?->nombre);

        return trim(strtr($texto, [
            '{nombre}' => $nombre !== '' ? explode(' ', $nombre)[0] : '',
            '{caso}' => $caso->codigo(),
            '{etapa}' => $caso->etapa?->nombre ?? '',
            '{embudo}' => $caso->embudo?->nombre ?? '',
            '{responsable}' => $caso->asignado?->name ?? '',
        ]));
    }
}
