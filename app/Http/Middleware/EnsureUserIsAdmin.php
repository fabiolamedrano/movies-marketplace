<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsAdmin
{
    /**
     * Protege las rutas de moderación. Se usa despues de auth:sanctum,
     * así que aquí ya sabemos quién es el usuario: solo falta ver si es admin.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->isAdmin()) {
            abort(403, 'Esta acción es solo para administradores.');
        }

        return $next($request);
    }
}
