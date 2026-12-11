<?php

namespace App\Http\Middleware;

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
            'flash' => [
                'message' => fn () => $request->session()->get('message'),
                // Resumen del último envío de estado (EstadoController@store).
                'envio' => fn () => $request->session()->get('envio'),
            ],
        ];
    }
}
