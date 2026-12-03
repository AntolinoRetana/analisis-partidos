<?php

namespace App\Services\ApiFootball;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;

// Única puerta de salida hacia API-Football
class ClienteApiFootball
{
    private const API = 'football';

    public function __construct(private ContadorDeConsultas $contador) {}

    // Devuelve el JSON completo de la respuesta
    public function get(string $ruta, array $parametros = []): array
    {
        $clave = config('services.api_football.key');

        if (blank($clave)) {
            throw new ErrorDeApiFootball('Falta API_FOOTBALL_KEY en el archivo .env.');
        }

        $this->esperarTurno();

        // Cuenta aunque después falle: la API pudo haberla recibido
        $this->contador->reservar(self::API);

        try {
            $respuesta = Http::baseUrl(config('services.api_football.base_url'))
                ->withHeaders(['x-apisports-key' => $clave])
                ->acceptJson()
                ->timeout(20)
                ->get(ltrim($ruta, '/'), $parametros);
        } catch (ConnectionException) {
            throw new ErrorDeApiFootball('No se pudo conectar con API-Football.');
        }

        $this->sincronizarContador($respuesta->header('x-ratelimit-requests-limit'),
            $respuesta->header('x-ratelimit-requests-remaining'));

        if ($respuesta->status() === 429) {
            throw new ErrorDeApiFootball('API-Football: demasiadas consultas por minuto. Revisa API_FOOTBALL_PER_MINUTE.');
        }

        if ($respuesta->failed()) {
            throw new ErrorDeApiFootball("API-Football respondió con error {$respuesta->status()}.");
        }

        $datos = $respuesta->json();

        if (! is_array($datos)) {
            throw new ErrorDeApiFootball('API-Football devolvió una respuesta que no se entiende.');
        }

        // La API puede responder 200 y traer errores adentro
        if (! empty($datos['errors'])) {
            throw new ErrorDeApiFootball('API-Football: '.json_encode($datos['errors'], JSON_UNESCAPED_UNICODE));
        }

        return $datos;
    }

    // El plan también limita las consultas por minuto: si se llenó el minuto, se espera
    private function esperarTurno(): void
    {
        $llave = 'api-football:por-minuto';

        while (! RateLimiter::attempt($llave, max(1, (int) config('services.api_football.per_minute')), fn () => true, 60)) {
            Sleep::for(RateLimiter::availableIn($llave) + 1)->seconds();
        }
    }

    private function sincronizarContador(string $limite, string $quedan): void
    {
        if (is_numeric($limite) && is_numeric($quedan)) {
            $this->contador->sincronizar(self::API, (int) $limite - (int) $quedan);
        }
    }
}
