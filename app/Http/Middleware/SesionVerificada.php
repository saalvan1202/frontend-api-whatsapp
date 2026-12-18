<?php

namespace App\Http\Middleware;

use App\Services\VerificacionSesion;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * En el grupo `web`: con sesión iniciada, exige que el usuario esté activo y que la sesión
 * esté validada con el código OTP (o que el navegador sea confiable).
 */
class SesionVerificada
{
    // Rutas que se pueden usar sin la sesión validada.
    private const LIBRES = ['verificacion.*', 'logout', 'invitacion.*'];

    public function __construct(private VerificacionSesion $verificacion)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (!$user || $request->routeIs(...self::LIBRES)) {
            return $next($request);
        }

        if (!$user->activo() || ($user->id_cuenta && !$user->cuenta?->activo())) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'Tu usuario está desactivado. Habla con el administrador de la cuenta.']);
        }

        if (!$this->verificacion->activa() || $this->verificacion->verificada($request, $user)) {
            return $next($request);
        }

        if ($request->expectsJson() && !$request->header('X-Inertia')) {
            return response()->json(['message' => 'Valida tu sesión con el código que te enviamos por correo.'], 409);
        }

        return redirect()->guest(route('verificacion.mostrar'));
    }
}
