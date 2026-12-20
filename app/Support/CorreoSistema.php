<?php

namespace App\Support;

use App\Models\CanalCorreo;
use App\Models\CorreoEnviado;
use App\Notifications\CodigoVerificacion;
use App\Notifications\InvitacionColaborador;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Canal de correo activo (elegido en el panel del super admin) y registro de cada correo enviado.
 */
class CorreoSistema
{
    // Cabecera interna que une el aviso "enviando" con la confirmación (Symfony clona el mensaje al enviarlo).
    public const CABECERA = 'X-Registro-Correo';

    // Opcionales: tipo y canal explícitos (p. ej. el correo de prueba de un canal que no está activo).
    public const CABECERA_TIPO = 'X-Tipo-Correo';

    public const CABECERA_CANAL = 'X-Canal-Correo';

    /** Configuración del .env antes de aplicar el canal activo (para mostrarla como respaldo). */
    private static array $respaldo = [];

    private static ?int $canalId = null;

    public const TIPOS = [
        CodigoVerificacion::class => 'otp',
        InvitacionColaborador::class => 'invitacion',
        ResetPassword::class => 'restablecer',
    ];

    /** Si hay un canal activo, reemplaza la configuración SMTP del .env. */
    public static function aplicarCanalActivo(): void
    {
        self::$respaldo = [
            'mailer' => config('mail.default'),
            'host' => config('mail.mailers.smtp.host'),
            'remitente' => config('mail.from.address'),
        ];

        try {
            $canal = Cache::rememberForever(CanalCorreo::CACHE, function () {
                if (! Schema::hasTable('canales_correo')) {
                    return false;
                }
                $c = CanalCorreo::where('activo', true)->first();

                return $c ? ['id' => $c->id, 'mailer' => $c->configMailer(), 'from' => ['address' => $c->remitente_correo, 'name' => $c->remitente_nombre ?: config('app.name')]] : false; // false (no null) para que también se guarde en caché
            });
        } catch (\Throwable) {
            return; // sin base de datos (instalación, build): se usa el .env
        }

        if (! $canal) {
            return;
        }

        self::$canalId = $canal['id'];
        config([
            'mail.default' => 'canal',
            'mail.mailers.canal' => $canal['mailer'],
            'mail.from' => $canal['from'],
        ]);
    }

    public static function respaldo(): array
    {
        return self::$respaldo;
    }

    public static function canalId(): ?int
    {
        return self::$canalId;
    }

    public static function alEnviar(MessageSending $event): void
    {
        try {
            $cabeceras = $event->message->getHeaders();
            $tipo = $cabeceras->get(self::CABECERA_TIPO)?->getBodyAsString()
                ?? self::TIPOS[$event->data['__laravel_notification'] ?? ''] ?? 'otro';
            $canal = $cabeceras->get(self::CABECERA_CANAL)?->getBodyAsString();
            $para = collect($event->message->getTo())->map->getAddress()->implode(', ');

            // Se registra como fallido y se corrige al confirmarse el envío.
            $registro = CorreoEnviado::create([
                'id_canal' => $canal ? (int) $canal : self::$canalId,
                'tipo' => $tipo,
                'destinatario' => mb_substr($para, 0, 250),
                'asunto' => mb_substr((string) $event->message->getSubject(), 0, 250),
                'estado' => 'fallido',
            ]);
            $event->message->getHeaders()->addTextHeader(self::CABECERA, (string) $registro->id);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public static function alConfirmar(MessageSent $event): void
    {
        try {
            $id = $event->message->getHeaders()->get(self::CABECERA)?->getBodyAsString();
            if ($id) {
                CorreoEnviado::whereKey((int) $id)->update(['estado' => 'enviado']);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
