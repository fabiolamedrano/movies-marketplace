<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Login y registro: pocos intentos por minuto por IP (frena la fuerza bruta)
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(
            config('marketplace.auth_attempts_per_minute')
        )->by($request->ip()));

        // Límite general de la API: por usuario si está autenticado, si no por IP
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(
            config('marketplace.api_requests_per_minute')
        )->by($request->user('sanctum')?->id ?: $request->ip()));
    }
}
