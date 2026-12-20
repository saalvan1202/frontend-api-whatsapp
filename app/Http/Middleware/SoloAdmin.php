<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Solo el administrador de la cuenta. A un colaborador se le manda al chat.
 */
class SoloAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->esAdmin()) {
            return $next($request);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            abort(403, 'Solo el administrador de la cuenta puede hacer esto.');
        }

        return redirect()->route('chat');
    }
}
