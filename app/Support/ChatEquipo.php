<?php

namespace App\Support;

use App\Models\ChatAsignacion;
use App\Models\ChatNota;
use App\Models\User;

/**
 * Derivación de chats, resolución y notas internas. Cada cambio queda como nota en el historial del chat
 * y se avisa en tiempo real por ChatEventos (tipo "asignacion" o "nota").
 */
class ChatEquipo
{
    public static function derivar(int $cuentaId, string $instancia, string $jid, ?User $destino, User $autor, ?string $nota = null): ChatAsignacion
    {
        $asignacion = ChatAsignacion::firstOrNew(['instancia' => $instancia, 'jid' => $jid]);
        $anterior = $asignacion->id_asignado;

        $asignacion->fill([
            'id_cuenta' => $cuentaId,
            'id_asignado' => $destino?->id,
            'estado' => 'abierto',
            'asignado_por' => $autor->id,
            'resuelto_por' => null,
            'resuelto_en' => null,
        ])->save();

        $texto = $destino ? 'Derivó el chat a ' . $destino->nombreCompleto() : 'Quitó la derivación del chat';
        if ($nota) {
            $texto .= ": {$nota}";
        }

        self::avisar($instancia, $asignacion, $anterior, self::registrar($instancia, $jid, $autor->id, 'derivado', $texto));

        return $asignacion;
    }

    public static function resolver(int $cuentaId, string $instancia, string $jid, User $autor): ChatAsignacion
    {
        $asignacion = ChatAsignacion::firstOrNew(['instancia' => $instancia, 'jid' => $jid]);
        $asignacion->fill([
            'id_cuenta' => $cuentaId,
            'estado' => 'resuelto',
            'resuelto_por' => $autor->id,
            'resuelto_en' => now(),
        ])->save();

        self::avisar($instancia, $asignacion, $asignacion->id_asignado, self::registrar($instancia, $jid, $autor->id, 'resuelto', 'Marcó el chat como resuelto'));

        return $asignacion;
    }

    // Si el cliente vuelve a escribir, el chat resuelto se reabre con la misma persona.
    public static function reabrirSiResuelto(string $instancia, string $jid): void
    {
        $asignacion = ChatAsignacion::where('instancia', $instancia)->where('jid', $jid)->where('estado', 'resuelto')->first();
        if (! $asignacion) {
            return;
        }

        $asignacion->update(['estado' => 'abierto', 'resuelto_por' => null, 'resuelto_en' => null]);

        self::avisar($instancia, $asignacion, $asignacion->id_asignado, self::registrar($instancia, $jid, null, 'reabierto', 'El cliente volvió a escribir: el chat se reabrió'));
    }

    public static function nota(string $instancia, string $jid, User $autor, string $texto): ChatNota
    {
        $nota = self::registrar($instancia, $jid, $autor->id, 'nota', $texto);
        ChatEventos::agregar($instancia, ['tipo' => 'nota', 'jid' => $jid, 'nota' => $nota->resumen()]);

        return $nota;
    }

    private static function registrar(string $instancia, string $jid, ?int $usuario, string $tipo, string $texto): ChatNota
    {
        return ChatNota::create(['instancia' => $instancia, 'jid' => $jid, 'id_usuario' => $usuario, 'tipo' => $tipo, 'texto' => $texto])
            ->load('usuario');
    }

    private static function avisar(string $instancia, ChatAsignacion $asignacion, ?int $anterior, ChatNota $nota): void
    {
        $asignacion->load('asignado');

        ChatEventos::agregar($instancia, [
            'tipo' => 'asignacion',
            'jid' => $asignacion->jid,
            'asignacion' => $asignacion->resumen(),
            'anterior' => $anterior,
            'nota' => $nota->resumen(),
        ]);
    }
}
