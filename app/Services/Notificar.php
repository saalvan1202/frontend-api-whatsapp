<?php

namespace App\Services;

use App\Models\Caso;
use App\Models\CrmAjuste;
use App\Models\User;
use App\Notifications\AvisoCrm;

/**
 * Notificaciones del CRM (campanita + push). No se envían a personas desactivadas ni con la invitación pendiente.
 * Destinatario por defecto de lo que entra a la cola: el coordinador de entrada; si no hay, el admin de la cuenta.
 */
class Notificar
{
    public static function a(?User $user, string $tipo, string $titulo, string $texto, string $url, array $extra = [], bool $push = true): void
    {
        if (! $user || ! $user->activo() || $user->invitacionPendiente()) {
            return;
        }
        $user->notify(new AvisoCrm([
            'tipo' => $tipo, 'titulo' => $titulo, 'texto' => mb_substr($texto, 0, 300), 'url' => $url, 'push' => $push,
        ] + $extra));
    }

    /** Sobre un caso: enlaza al caso y lleva su id (en el celular, la notificación nueva del caso reemplaza a la anterior). */
    public static function caso(?User $user, Caso $caso, string $tipo, string $titulo, string $texto, bool $push = true): void
    {
        self::a($user, $tipo, $titulo, $texto, self::urlCaso($caso), ['caso' => $caso->id, 'codigo' => $caso->codigo()], $push);
    }

    public static function urlCaso(Caso $caso): string
    {
        return route('crm', ['embudo' => $caso->id_embudo ?? 'cola', 'caso' => $caso->id]);
    }

    /** Quien recibe los casos que entran: coordinador de entrada o, si no hay, el admin de la cuenta. */
    public static function receptor(int $cuentaId): ?User
    {
        return CrmAjuste::de($cuentaId)->coordinador() ?? User::find($cuentaId);
    }
}
