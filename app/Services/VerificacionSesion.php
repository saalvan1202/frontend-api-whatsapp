<?php

namespace App\Services;

use App\Models\DispositivoConfiable;
use App\Models\User;
use App\Notifications\CodigoVerificacion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Validación de la sesión con un código OTP por correo y navegadores confiables.
 */
class VerificacionSesion
{
    public const COOKIE = 'navegador_confiable';

    private const SESION = 'otp_verificado';

    private const ESPERA_REENVIO = 60; // segundos entre envíos

    public function activa(): bool
    {
        return (bool) config('auth.otp.activo');
    }

    /**
     * ¿La sesión ya está validada? Si el navegador es confiable, la valida sin pedir código.
     */
    public function verificada(Request $request, User $user): bool
    {
        // El super admin (cuenta de Prime Code) entra sin código OTP.
        if ($user->esSuperAdmin()) {
            return true;
        }

        if ($request->session()->get(self::SESION) === $user->id) {
            return true;
        }

        $valor = $request->cookie(self::COOKIE);
        if (! $valor) {
            return false;
        }

        $confiable = DispositivoConfiable::where('id_usuario', $user->id)
            ->where('token', hash('sha256', $valor))
            ->where('expira_en', '>', now())
            ->first();

        if (! $confiable) {
            return false;
        }

        $confiable->update(['ultimo_uso' => now(), 'ip' => $request->ip()]);
        $this->marcar($request, $user);

        return true;
    }

    public function marcar(Request $request, User $user): void
    {
        $request->session()->put(self::SESION, $user->id);

        if (! $user->email_verified_at) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }
    }

    // Registra el navegador como confiable y deja la cookie en la respuesta.
    public function confiarNavegador(Request $request, User $user): void
    {
        $valor = Str::random(64);
        $dias = (int) config('auth.otp.dias_confianza', 30);

        DispositivoConfiable::create([
            'id_usuario' => $user->id,
            'token' => hash('sha256', $valor),
            'agente' => Str::limit((string) $request->userAgent(), 250, ''),
            'ip' => $request->ip(),
            'ultimo_uso' => now(),
            'expira_en' => now()->addDays($dias),
        ]);

        Cookie::queue(self::COOKIE, $valor, $dias * 24 * 60, null, null, null, true, false, 'lax');
    }

    /**
     * Envía un código nuevo. Devuelve los segundos que faltan si se pidió hace muy poco (0 = enviado).
     */
    /**
     * @param  string|null  $destino  correo distinto al del usuario (el super admin registrando su correo real)
     */
    public function enviarCodigo(User $user, ?string $destino = null): int
    {
        $espera = Cache::get($this->claveEspera($user));
        if ($espera && $espera > now()->timestamp) {
            return $espera - now()->timestamp;
        }

        $codigo = (string) random_int(100000, 999999);
        $minutos = (int) config('auth.otp.minutos', 10);

        Cache::put($this->clave($user), ['hash' => Hash::make($codigo), 'intentos' => 0], now()->addMinutes($minutos));
        Cache::put($this->claveEspera($user), now()->timestamp + self::ESPERA_REENVIO, self::ESPERA_REENVIO);

        $destino
            ? \Illuminate\Support\Facades\Notification::route('mail', $destino)->notify(new CodigoVerificacion($codigo, $minutos))
            : $user->notify(new CodigoVerificacion($codigo, $minutos));

        return 0;
    }

    public function hayCodigoVigente(User $user): bool
    {
        return Cache::has($this->clave($user));
    }

    /**
     * @return string|null null si el código es correcto; si no, el mensaje de error.
     */
    public function verificar(User $user, string $codigo): ?string
    {
        $datos = Cache::get($this->clave($user));
        if (! $datos) {
            return 'El código venció. Pide uno nuevo.';
        }

        if ($datos['intentos'] >= (int) config('auth.otp.intentos', 5)) {
            Cache::forget($this->clave($user));

            return 'Demasiados intentos. Pide un código nuevo.';
        }

        if (! Hash::check($codigo, $datos['hash'])) {
            $datos['intentos']++;
            Cache::put($this->clave($user), $datos, now()->addMinutes((int) config('auth.otp.minutos', 10)));

            return 'El código no es correcto.';
        }

        Cache::forget($this->clave($user));

        return null;
    }

    private function clave(User $user): string
    {
        return "otp:{$user->id}";
    }

    private function claveEspera(User $user): string
    {
        return "otp:espera:{$user->id}";
    }
}
