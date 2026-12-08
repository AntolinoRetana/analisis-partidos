<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

// Pide usuario y clave (HTTP Basic Auth) antes de cualquier página, también /up. Si ACCESO_USUARIO o ACCESO_CLAVE
// están vacíos no entra nadie (mejor cerrado que abierto por un olvido). Solo ACCESO_ACTIVO=false lo apaga.
class ClaveDeAcceso
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('acceso.activo')) {
            return $next($request);
        }

        $usuario = config('acceso.usuario');
        $clave = config('acceso.clave');

        if ($usuario === '' || $clave === '') {
            Log::warning('Candado de acceso sin usuario o clave (ACCESO_USUARIO, ACCESO_CLAVE): no entra nadie.');

            return $this->pedirClave();
        }

        // hash_equals: compara sin dar pistas por el tiempo que tarda (se revisan los dos siempre)
        $usuarioBien = hash_equals($usuario, (string) $request->getUser());
        $claveBien = hash_equals($clave, (string) $request->getPassword());

        return $usuarioBien && $claveBien ? $next($request) : $this->pedirClave();
    }

    private function pedirClave(): Response
    {
        return response('Hace falta usuario y clave.', 401, ['WWW-Authenticate' => 'Basic realm="Analisis de partidos", charset="UTF-8"']);
    }
}
