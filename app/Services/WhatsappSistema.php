<?php

namespace App\Services;

use App\Models\Dispositivos;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Número del negocio: el único dispositivo del super admin. Lo usa la plataforma para escribir
 * a los clientes (confirmación de cuenta, recordatorios, códigos). Cada envío queda en notificaciones_whatsapp.
 */
class WhatsappSistema
{
    public function __construct(private EvolutionApi $api) {}

    public function dispositivo(): ?Dispositivos
    {
        return Dispositivos::whatsapp()->whereIn('id_usuario', User::where('es_super_admin', true)->select('id'))
            ->orderBy('id')->first();
    }

    /** Deja solo dígitos; un celular peruano de 9 dígitos recibe el 51. */
    public static function normalizar(?string $numero): ?string
    {
        $digitos = preg_replace('/\D/', '', (string) $numero);
        if (strlen($digitos) === 9 && str_starts_with($digitos, '9')) {
            $digitos = '51'.$digitos;
        }

        return strlen($digitos) >= 10 && strlen($digitos) <= 15 ? $digitos : null;
    }

    /**
     * Envía un texto por el número del negocio. No lanza excepciones: devuelve el error (o null si salió).
     */
    public function enviarTexto(string $numero, string $texto, string $tipo, ?int $usuarioId = null): ?string
    {
        $destino = self::normalizar($numero);
        $dispositivo = $this->dispositivo();

        $error = match (true) {
            ! $destino => 'El número no es válido.',
            ! $dispositivo => 'No hay número del negocio conectado.',
            default => null,
        };

        if (! $error) {
            try {
                $this->api->send($dispositivo->instancia, 'sendText', ['number' => $destino, 'text' => $texto]);
            } catch (\Throwable $e) {
                $error = mb_substr($e->getMessage(), 0, 500);
            }
        }

        try {
            DB::table('notificaciones_whatsapp')->insert([
                'id_usuario' => $usuarioId,
                'tipo' => $tipo,
                'destinatario' => mb_substr($destino ?? (string) $numero, 0, 20),
                'estado' => $error ? 'fallido' : 'enviado',
                'error' => $error,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }

        return $error;
    }

    /** Mensaje de bienvenida / confirmación al registrarse un cliente. */
    public function confirmarCuenta(User $user): ?string
    {
        if (! $user->telefono) {
            return 'El usuario no tiene teléfono.';
        }

        $app = config('app.name');
        $texto = "¡Hola {$user->name}! 👋\n\nTu cuenta en *{$app}* fue creada correctamente.\n"
            ."Usuario: {$user->email}\n\n"
            ."Ya puedes conectar tus números de WhatsApp y empezar a atender a tus clientes.\n"
            .'Si no creaste esta cuenta, responde a este mensaje.';

        return $this->enviarTexto($user->telefono, $texto, 'confirmacion', $user->id);
    }
}
