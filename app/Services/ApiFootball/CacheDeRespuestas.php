<?php

namespace App\Services\ApiFootball;

use App\Models\ApiResponse;
use Closure;
use Illuminate\Support\Facades\Cache;

// Devuelve lo guardado y solo pide a la API si ya no sirve
class CacheDeRespuestas
{
    public function __construct(private ClienteApiFootball $cliente) {}

    // $vigente recibe lo guardado y dice si todavía sirve
    public function obtener(string $ruta, array $parametros, Closure $vigente): array
    {
        ksort($parametros);
        $llave = $ruta.'?'.http_build_query($parametros);

        // El candado evita que dos procesos pidan lo mismo a la vez
        return Cache::lock("api:{$llave}", 30)->block(25, function () use ($ruta, $parametros, $llave, $vigente) {
            $guardada = ApiResponse::where('key', $llave)->first();

            if ($guardada && $vigente($guardada)) {
                return $guardada->payload;
            }

            $datos = $this->cliente->get($ruta, $parametros);

            ApiResponse::updateOrCreate(['key' => $llave], ['payload' => $datos, 'fetched_at' => now()]);

            return $datos;
        });
    }
}
