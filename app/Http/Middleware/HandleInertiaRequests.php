<?php

namespace App\Http\Middleware;

use App\Models\Caso;
use App\Models\Embudo;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): string|null
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user(),
                // Admin de la cuenta o colaborador: el menú y el chat muestran solo lo permitido.
                'esAdmin' => fn () => $request->user()?->esAdmin() ?? false,
                'esSuperAdmin' => fn () => $request->user()?->esSuperAdmin() ?? false,
                'permisos' => fn () => $request->user()?->permisos() ?? [],
                'area' => fn () => $request->user()?->rol?->nombre,
                'cuenta' => fn () => $request->user()?->id_cuenta ? $request->user()->cuenta?->nombreCompleto() : null,
            ],
            // Submenú "Pipeline" del menú lateral: hasta dos embudos, la cola y la configuración (según permisos).
            'menuCrm' => fn () => $this->menuCrm($request),
            // Notificaciones push: clave pública VAPID (null si el servidor no las tiene configuradas).
            'push' => fn () => $request->user() ? ['clave' => app(\App\Services\PushNotificaciones::class)->clavePublica()] : null,
            'flash' => [
                'message' => fn () => $request->session()->get('message'),
                // Resumen del último envío de estado (EstadoController@store).
                'envio' => fn () => $request->session()->get('envio'),
            ],
        ];
    }

    private function menuCrm(Request $request): ?array
    {
        $user = $request->user();
        if (! $user || ! $user->tienePermiso('crm.ver')) {
            return null;
        }

        $embudos = Embudo::deCuenta($user->cuentaId())->where('activo', true);

        return [
            'embudos' => (clone $embudos)->limit(2)->get(['id', 'nombre', 'color'])->toArray(),
            'totalEmbudos' => $embudos->count(),
            'cola' => $user->tienePermiso('crm.todos'),
            'colaTotal' => $user->tienePermiso('crm.todos') ? Caso::where('id_cuenta', $user->cuentaId())->where('estado', 'cola')->count() : 0,
            'configurar' => $user->tienePermiso('embudos.configurar'),
        ];
    }
}
