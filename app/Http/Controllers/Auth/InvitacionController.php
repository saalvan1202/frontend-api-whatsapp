<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\VerificacionSesion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;

/**
 * El colaborador abre el enlace del correo de invitación y crea su contraseña.
 * El enlace prueba que el correo es suyo: la sesión queda validada y el navegador confiable.
 */
class InvitacionController extends Controller
{
    public function mostrar(Request $request, string $token)
    {
        $user = $this->buscar($token);

        return Inertia::render('Auth/AceptarInvitacion', [
            'token' => $token,
            'valida' => (bool) $user,
            'nombre' => $user?->name,
            'email' => $user?->email,
            'cuenta' => $user?->cuenta?->nombreCompleto(),
            'area' => $user?->rol?->nombre,
        ]);
    }

    public function aceptar(Request $request, string $token, VerificacionSesion $verificacion)
    {
        $user = $this->buscar($token);
        if (!$user) {
            return back()->withErrors(['password' => 'La invitación venció o ya se usó. Pide al administrador que te la reenvíe.']);
        }

        $request->validate([
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user->forceFill([
            'password' => $request->input('password'),
            'token_invitacion' => null,
            'invitacion_expira' => null,
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        // Si había otra sesión abierta en este navegador, se cierra.
        if (Auth::check()) {
            Auth::guard('web')->logout();
        }
        Auth::login($user);
        $request->session()->regenerate();

        $verificacion->marcar($request, $user);
        $verificacion->confiarNavegador($request, $user);

        return redirect()->route('chat')->with('message', '¡Bienvenido! Tu cuenta está lista.');
    }

    private function buscar(string $token): ?User
    {
        if (strlen($token) !== 64) {
            return null;
        }

        return User::where('token_invitacion', hash('sha256', $token))
            ->where('invitacion_expira', '>', now())
            ->first();
    }
}
