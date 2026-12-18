<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Panel /super: solo el super admin de la plataforma.
 */
class SoloSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->esSuperAdmin()) {
            return $next($request);
        }

        abort(403, 'Solo el super admin puede entrar aquí.');
    }
}
