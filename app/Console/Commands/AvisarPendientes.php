<?php

namespace App\Console\Commands;

use App\Models\Caso;
use App\Models\ChatLectura;
use App\Models\CrmAjuste;
use App\Models\User;
use App\Services\Notificar;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Avisa (campanita + push) los casos sin atender después de crm_ajustes.minutos_pendiente (30 por defecto):
 *  - el cliente escribió y nadie le respondió (chat_lecturas.esperando_desde), o
 *  - sigue en la cola de entrada sin derivar.
 * Al responsable del caso; si no tiene, al coordinador de entrada o al admin. Se repite cada tantos minutos,
 * máximo MAX_AVISOS veces por espera (casos.avisos). Solo esperas de las últimas 24 h. Corre cada 5 min (Kernel).
 */
class AvisarPendientes extends Command
{
    protected $signature = 'crm:avisar-pendientes';

    protected $description = 'Avisa los casos que llevan un tiempo sin respuesta o sin derivar';

    public const MAX_AVISOS = 3;

    public function handle(): int
    {
        $enviados = 0;
        $cuentas = Caso::whereIn('estado', ['abierto', 'cola'])->distinct()->pluck('id_cuenta');

        foreach ($cuentas as $cuenta) {
            $ajustes = CrmAjuste::de($cuenta);
            $minutos = (int) $ajustes->minutos_pendiente;
            if ($minutos <= 0) {
                continue;
            }
            $limite = now()->subMinutes($minutos);
            $receptor = Notificar::receptor($cuenta);

            $casos = Caso::where('id_cuenta', $cuenta)->whereIn('estado', ['abierto', 'cola'])
                ->where('updated_at', '>=', now()->subDay())
                ->with(['contacto:id,jid,nombre,telefono', 'asignado'])
                ->get();

            // Esperas de respuesta de esos chats, en una sola consulta.
            $esperas = ChatLectura::whereNotNull('esperando_desde')->where('esperando_desde', '>=', now()->subDay())
                ->whereIn('jid', $casos->pluck('contacto.jid')->filter()->unique())
                ->get(['instancia', 'jid', 'esperando_desde'])
                ->keyBy(fn ($l) => "{$l->instancia}|{$l->jid}");

            foreach ($casos as $caso) {
                $espera = $caso->contacto ? $esperas->get("{$caso->instancia}|{$caso->contacto->jid}")?->esperando_desde : null;
                $motivo = null;
                if ($espera && $espera->lte($limite)) {
                    $motivo = ['clave' => 'respuesta:'.$espera->timestamp, 'desde' => $espera];
                } elseif ($caso->estado === 'cola' && $caso->etapa_desde && $caso->etapa_desde->lte($limite) && $caso->etapa_desde->gte(now()->subDay())) {
                    $motivo = ['clave' => 'cola:'.$caso->etapa_desde->timestamp, 'desde' => $caso->etapa_desde];
                }
                if (! $motivo || ! $this->toca($caso, $motivo['clave'], $minutos)) {
                    continue;
                }

                $destino = $caso->asignado && $caso->asignado->activo() ? $caso->asignado : $receptor;
                $this->avisar($caso, $destino, $motivo['clave'], $motivo['desde']);
                $enviados++;
            }
        }

        $this->info("Avisos de pendientes: {$enviados}");

        return self::SUCCESS;
    }

    /** Primera vez en esta espera, o pasaron otros $minutos desde el último aviso (máximo MAX_AVISOS). */
    private function toca(Caso $caso, string $clave, int $minutos): bool
    {
        $a = $caso->avisos ?? [];
        if (($a['clave'] ?? null) !== $clave) {
            return true;
        }

        return ($a['n'] ?? 0) < self::MAX_AVISOS
            && (! isset($a['ultimo']) || Carbon::parse($a['ultimo'])->lte(now()->subMinutes($minutos)->addSeconds(30)));
    }

    private function avisar(Caso $caso, ?User $destino, string $clave, Carbon $desde): void
    {
        $a = $caso->avisos ?? [];
        $n = ($a['clave'] ?? null) === $clave ? ($a['n'] ?? 0) + 1 : 1;
        // Sin tocar updated_at: el aviso no cuenta como actividad del caso.
        $caso->timestamps = false;
        $caso->update(['avisos' => ['clave' => $clave, 'n' => $n, 'ultimo' => now()->toIso8601String()]]);
        $caso->timestamps = true;

        $hace = self::tiempo($desde);
        $quien = $caso->contacto?->etiqueta() ?? 'El cliente';
        [$titulo, $texto] = str_starts_with($clave, 'respuesta:')
            ? ["Sin responder hace {$hace} · {$caso->codigo()}", "{$quien} espera respuesta. {$caso->titulo}"]
            : ["En la cola hace {$hace} · {$caso->codigo()}", "Nadie lo derivó todavía. {$caso->titulo}"];

        Notificar::caso($destino, $caso, 'pendiente', $titulo, $texto);
    }

    private static function tiempo(Carbon $desde): string
    {
        $min = (int) $desde->diffInMinutes(now());

        return $min < 60 ? "{$min} min" : intdiv($min, 60).' h'.($min % 60 ? ' '.($min % 60).' min' : '');
    }
}
