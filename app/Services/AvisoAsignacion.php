<?php

namespace App\Services;

use App\Jobs\AvisarAsignacion;
use App\Models\Caso;
use App\Models\Contacto;
use App\Models\User;

/**
 * Avisa a una persona (correo + WhatsApp si tiene celular) cuando le derivan un chat o le asignan un caso,
 * también cuando lo hace el sistema. No avisa si se lo asignó ella misma, si está desactivada o si aún no aceptó la invitación.
 */
class AvisoAsignacion
{
    public static function chat(User $destino, ?User $autor, int $cuentaId, string $instancia, string $jid, ?string $nota = null): void
    {
        if (! self::corresponde($destino, $autor)) {
            return;
        }
        $contacto = Contacto::where('id_cuenta', $cuentaId)->where('jid', $jid)->first();

        AvisarAsignacion::dispatch($destino->id, [
            'tipo' => 'chat',
            'autor' => $autor?->nombreCompleto(),
            'contacto' => $contacto?->etiqueta() ?? (str_ends_with($jid, '@s.whatsapp.net') ? '+'.explode('@', $jid)[0] : 'un contacto'),
            'nota' => $nota,
            'url' => route('chat', ['instancia' => $instancia, 'jid' => $jid]),
        ]);
    }

    public static function caso(Caso $caso, User $destino, ?User $autor): void
    {
        if (! self::corresponde($destino, $autor)) {
            return;
        }
        $caso->loadMissing(['embudo', 'etapa', 'contacto']);

        AvisarAsignacion::dispatch($destino->id, [
            'tipo' => 'caso',
            'caso' => $caso->id,
            'autor' => $autor?->nombreCompleto(),
            'codigo' => $caso->codigo(),
            'titulo' => $caso->titulo,
            'contacto' => $caso->contacto?->etiqueta(),
            'embudo' => $caso->embudo?->nombre,
            'etapa' => $caso->etapa?->nombre,
            'url' => route('crm', ['embudo' => $caso->id_embudo ?? 'cola', 'caso' => $caso->id]),
        ]);
    }

    private static function corresponde(User $destino, ?User $autor): bool
    {
        return $destino->id !== $autor?->id && $destino->estado !== 'I' && ! $destino->invitacionPendiente();
    }
}
