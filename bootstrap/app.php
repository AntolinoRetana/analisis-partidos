<?php

use App\Http\Middleware\ClaveDeAcceso;
use App\Http\Middleware\SoloAdmin;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['admin' => SoloAdmin::class]);
        // Usuario y clave para toda la página (ACCESO_USUARIO y ACCESO_CLAVE; sin ellos no entra nadie)
        $middleware->prepend(ClaveDeAcceso::class);
        // Proxies de confianza: la red interna (nginx de Docker, que recibe lo de Tailscale Funnel). Así los enlaces y
        // los estilos salen con https y se ve la IP real de cada visitante. TRUSTED_PROXIES lo cambia (Railway: *).
        $middleware->trustProxies(at: env('TRUSTED_PROXIES') ?: ['127.0.0.1', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
