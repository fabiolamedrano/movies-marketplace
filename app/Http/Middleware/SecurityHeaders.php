<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /** Después de la petición: agrega cabeceras de seguridad a cada respuesta. */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // El navegador no debe adivinar el tipo de contenido
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        // Impide mostrar la respuesta dentro de un iframe (clickjacking)
        $response->headers->set('X-Frame-Options', 'DENY');

        return $response;
    }
}
