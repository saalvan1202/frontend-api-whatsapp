<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use App\Services\VerificacionSesion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

/**
 * Pantalla donde se ingresa el código OTP que llega por correo.
 */
class VerificacionSesionController extends Controller
{
    public function __construct(private VerificacionSesion $verificacion)
    {
    }

    public function mostrar(Request $request)
    {
        $user = $request->user();

        if (!$this->verificacion->activa() || $this->verificacion->verificada($request, $user)) {
            return redirect()->intended(RouteServiceProvider::HOME);
        }

        // Super admin con correo provisional: primero registra su correo real (solo en local).
        if ($user->necesitaCorreo()) {
            $pendiente = Cache::get($this->claveCorreo($user));

            return Inertia::render('Auth/VerificarSesion', [
                'email' => $pendiente ?? '',
                'necesitaCorreo' => ! $pendiente || ! $this->verificacion->hayCodigoVigente($user),
                'puedeRegistrarCorreo' => app()->isLocal(),
                'status' => session('status'),
                'errorEnvio' => app()->isLocal() ? null : 'Este usuario no tiene correo. Define SUPER_ADMIN_EMAIL en el servidor y vuelve a ejecutar el SuperAdminSeeder.',
            ]);
        }

        // Al entrar se envía un código, salvo que ya haya uno vigente.
        $error = null;
        if (!$this->verificacion->hayCodigoVigente($user)) {
            $error = $this->enviar($user);
        }

        return Inertia::render('Auth/VerificarSesion', [
            'email' => $user->email,
            'status' => session('status'),
            'errorEnvio' => $error,
        ]);
    }

    /** El super admin registra el correo donde recibirá el código (se guarda al validarlo). */
    public function registrarCorreo(Request $request)
    {
        $user = $request->user();
        abort_unless($user->necesitaCorreo() && app()->isLocal(), 403);

        $email = $request->validate([
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
        ])['email'];

        Cache::put($this->claveCorreo($user), $email, now()->addMinutes((int) config('auth.otp.minutos', 10)));
        $error = $this->enviar($user, $email);

        return $error ? back()->withErrors(['email' => $error]) : back()->with('status', "Te enviamos un código a {$email}.");
    }

    public function verificar(Request $request)
    {
        $data = $request->validate([
            'codigo' => 'required|digits:6',
            'recordar' => 'boolean',
        ]);

        $user = $request->user();
        $error = $this->verificacion->verificar($user, $data['codigo']);
        if ($error) {
            return back()->withErrors(['codigo' => $error]);
        }

        // Super admin: el correo con el que validó queda como su correo.
        if ($user->necesitaCorreo() && ($email = Cache::pull($this->claveCorreo($user)))) {
            $user->forceFill(['email' => $email])->save();
        }

        $request->session()->regenerate();
        $this->verificacion->marcar($request, $user);
        if ($data['recordar'] ?? true) {
            $this->verificacion->confiarNavegador($request, $user);
        }

        return redirect()->intended(RouteServiceProvider::HOME);
    }

    public function reenviar(Request $request)
    {
        $user = $request->user();
        $error = $this->enviar($user, $user->necesitaCorreo() ? Cache::get($this->claveCorreo($user)) : null);

        return $error ? back()->withErrors(['codigo' => $error]) : back()->with('status', 'Te enviamos un código nuevo.');
    }

    private function claveCorreo($user): string
    {
        return "otp:correo:{$user->id}";
    }

    private function enviar($user, ?string $destino = null): ?string
    {
        if ($user->necesitaCorreo() && ! $destino) {
            return 'Primero escribe tu correo.';
        }

        try {
            $espera = $this->verificacion->enviarCodigo($user, $destino);
        } catch (\Throwable $e) {
            Log::error('No se pudo enviar el código OTP', ['usuario' => $user->id, 'error' => $e->getMessage()]);
            return 'No se pudo enviar el correo. Intenta de nuevo en unos minutos o avisa al administrador.';
        }

        return $espera > 0 ? "Espera {$espera} segundos para pedir otro código." : null;
    }
}
