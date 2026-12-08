<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

// Pide usuario y clave (HTTP Basic Auth) antes de mostrar cualquier página, si ACCESO_USUARIO y ACCESO_CLAVE están
// puestos. Si solo hay uno de los dos, no deja pasar a nadie (mejor cerrado que abierto por un olvido).
// /up queda libre: es la revisión de salud del servidor y no muestra datos.
class ClaveDeAcceso
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = config('acceso.usuario');
        $clave = config('acceso.clave');

        if (($usuario === '' && $clave === '') || $request->is('up')) {
            return $next($request);
        }

        if ($usuario === '' || $clave === '') {
            Log::warning('Candado de acceso a medias: falta ACCESO_USUARIO o ACCESO_CLAVE. No entra nadie.');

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
