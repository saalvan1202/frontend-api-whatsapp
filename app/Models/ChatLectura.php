<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Mensajes sin ver por chat (instancia + jid), contados por Hilead: el webhook suma 1 por cada mensaje recibido y
 * vuelve a 0 cuando respondemos (desde Hilead o el celular) o alguien abre el chat en Hilead.
 * Reemplaza al "unreadCount" de la API, que no baja cuando los mensajes se leen en el celular.
 * esperando_desde: primer mensaje del cliente sin respuesta (abrir el chat no lo borra; solo responder).
 * Lo usa el aviso de casos pendientes (App\Console\Commands\AvisarPendientes).
 */
class ChatLectura extends Model
{
    protected $table = 'chat_lecturas';

    protected $fillable = ['instancia', 'jid', 'no_leidos', 'ultimo_recibido_en', 'esperando_desde', 'leido_en'];

    protected $casts = ['ultimo_recibido_en' => 'datetime', 'esperando_desde' => 'datetime', 'leido_en' => 'datetime'];

    /** Llegó un mensaje del cliente: suma 1 (crea la fila si no existe). */
    public static function recibido(string $instancia, string $jid): void
    {
        $ahora = now();
        DB::table('chat_lecturas')->upsert(
            [['instancia' => $instancia, 'jid' => $jid, 'no_leidos' => 1, 'ultimo_recibido_en' => $ahora, 'esperando_desde' => $ahora, 'created_at' => $ahora, 'updated_at' => $ahora]],
            ['instancia', 'jid'],
            [
                'no_leidos' => DB::raw('chat_lecturas.no_leidos + 1'), 'ultimo_recibido_en' => $ahora, 'updated_at' => $ahora,
                'esperando_desde' => DB::raw('COALESCE(chat_lecturas.esperando_desde, excluded.esperando_desde)'),
            ],
        );
    }

    /** Se abrió el chat: queda en 0 (pero sigue esperando respuesta). */
    public static function leido(string $instancia, string $jid): void
    {
        static::where('instancia', $instancia)->where('jid', $jid)->where('no_leidos', '>', 0)
            ->update(['no_leidos' => 0, 'leido_en' => now(), 'updated_at' => now()]);
    }

    /** Respondimos (desde Hilead o el celular): en 0 y ya no espera respuesta. */
    public static function respondido(string $instancia, string $jid): void
    {
        static::where('instancia', $instancia)->where('jid', $jid)
            ->where(fn ($q) => $q->where('no_leidos', '>', 0)->orWhereNotNull('esperando_desde'))
            ->update(['no_leidos' => 0, 'esperando_desde' => null, 'leido_en' => now(), 'updated_at' => now()]);
    }

    /** @return array<string, int> jid → mensajes sin ver (solo los que tienen alguno). */
    public static function mapa(string $instancia): array
    {
        return static::where('instancia', $instancia)->where('no_leidos', '>', 0)->pluck('no_leidos', 'jid')->all();
    }
}
