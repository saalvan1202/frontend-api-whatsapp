<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Qué mensajes del chat escribió un agente de IA (etiqueta "Respondido por IA").
 * Al cargar el chat se busca por el id del mensaje. En vivo, el webhook puede llegar antes de que la API devuelva el id:
 * ahí se reconoce por el chat y el texto que se está enviando.
 */
class MensajesIa
{
    public const DIAS = 180;

    /** Antes de enviar. */
    public static function anunciar(string $instancia, string $jid, string $texto, string $agente): void
    {
        Cache::put(self::clave($instancia, $jid, $texto), $agente, now()->addMinutes(5));
    }

    /** Después de enviar: guarda el id que devolvió la API. Si falla solo se pierde la etiqueta. */
    public static function guardar(string $instancia, ?string $id, string $agente): void
    {
        if (! $id) {
            return;
        }
        try {
            DB::table('agente_mensajes')->insertOrIgnore([
                'instancia' => $instancia, 'id_mensaje' => $id, 'agente' => mb_substr($agente, 0, 80), 'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Etiqueta de IA: '.$e->getMessage());
        }
    }

    /** Mensaje en vivo (webhook): agrega `ia` con el nombre del agente si lo escribió él. */
    public static function marcarEnVivo(string $instancia, array $mensaje): array
    {
        if ($mensaje['deMi'] && $mensaje['jid'] && filled($mensaje['texto'])
            && $agente = Cache::get(self::clave($instancia, $mensaje['jid'], $mensaje['texto']))) {
            $mensaje['ia'] = $agente;
        }

        return $mensaje;
    }

    /** @param  iterable<array>  $mensajes  mensajes de ChatMensaje */
    public static function marcar(string $instancia, iterable $mensajes): array
    {
        $mensajes = collect($mensajes);
        $agentes = DB::table('agente_mensajes')->where('instancia', $instancia)
            ->whereIn('id_mensaje', $mensajes->where('deMi', true)->pluck('id')->filter()->values())->pluck('agente', 'id_mensaje');

        return $mensajes->map(fn ($m) => isset($agentes[$m['id']]) ? $m + ['ia' => $agentes[$m['id']]] : $m)->values()->all();
    }

    private static function clave(string $instancia, string $jid, string $texto): string
    {
        return "agente:ia:{$instancia}:{$jid}:".md5(trim($texto));
    }
}
