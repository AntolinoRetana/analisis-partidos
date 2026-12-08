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
        // Usuario y clave para toda la página al publicarla (solo si ACCESO_USUARIO y ACCESO_CLAVE están puestos)
        $middleware->prepend(ClaveDeAcceso::class);
        // Detrás de un proxy con HTTPS (Railway): TRUSTED_PROXIES=* para que los enlaces salgan con https y se vea la IP
        // real de cada visitante. Sin la variable, igual que antes. (Variable del sistema, no del .env: sirve con caché.)
        $middleware->trustProxies(at: env('TRUSTED_PROXIES') ?: null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
