<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Contador diario de mensajes por dispositivo (tabla uso_whatsapp), alimentado por el webhook.
 * Un mismo mensaje puede llegar en MESSAGES_UPSERT y SEND_MESSAGE: se cuenta una sola vez.
 * Solo cuenta lo posterior a la vinculación del número ($desde): el historial que WhatsApp sincroniza no.
 */
class UsoWhatsapp
{
    public const ZONA = 'America/Lima';

    public static function registrar(string $instancia, array $mensaje, ?CarbonInterface $desde = null): void
    {
        $hora = (int) ($mensaje['hora'] ?? 0);
        if ($hora && (($desde && $hora < $desde->getTimestamp()) || $hora < now()->subHours(6)->getTimestamp())) {
            return; // anterior a la vinculación, o historial que la API reenvía al sincronizar
        }
        if (empty($mensaje['id']) || ($mensaje['tipo'] ?? null) === 'reaccion') {
            return;
        }
        // Estados de los contactos: no son mensajes de la cuenta.
        if (($mensaje['jid'] ?? null) === 'status@broadcast' && empty($mensaje['deMi'])) {
            return;
        }
        if (! Cache::add("uso:visto:{$instancia}:{$mensaje['id']}", 1, now()->addHours(6))) {
            return;
        }

        $columna = ! empty($mensaje['deMi']) ? 'enviados' : 'recibidos';
        $fecha = now(self::ZONA)->toDateString();

        try {
            DB::table('uso_whatsapp')->upsert(
                [['instancia' => $instancia, 'fecha' => $fecha, 'enviados' => $columna === 'enviados' ? 1 : 0, 'recibidos' => $columna === 'recibidos' ? 1 : 0]],
                ['instancia', 'fecha'],
                [$columna => DB::raw("uso_whatsapp.{$columna} + 1")],
            );
        } catch (\Throwable $e) {
            report($e); // las estadísticas nunca deben romper el webhook
        }
    }
}
