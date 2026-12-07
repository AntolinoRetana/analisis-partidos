<?php

namespace App\Services\FootballDataOrg;

use App\Models\ApiResponse;
use App\Services\ApiFootball\ContadorDeConsultas;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;
use RuntimeException;

// Única puerta hacia football-data.org (fuente secundaria). Cada consulta pasa por el contador del día.
class ClienteFootballDataOrg
{
    // Límite del plan gratis
    private const POR_MINUTO = 10;

    // Nombre en el contador de consultas
    public const API = 'football-data-org';

    public function __construct(private ContadorDeConsultas $contador) {}

    // Sin "limit" solo da los 10 primeros
    public static function rutaGoleadores(string $codigo): string
    {
        return "competitions/{$codigo}/scorers?limit=500";
    }

    // Plantillas de los equipos de una competición (nombre, posición y número de cada jugador)
    public static function rutaPlantillas(string $codigo): string
    {
        return "competitions/{$codigo}/teams";
    }

    // Devuelve la respuesta guardada si es de hoy. $fresca: consulta aunque haya una de hoy (resultados del momento).
    // $guardar = false: no se guarda la respuesta cruda (plantillas: traen fecha de nacimiento y nacionalidad).
    public function get(string $ruta, bool $fresca = false, bool $guardar = true): array
    {
        $llave = "fdo:{$ruta}";
        $guardada = $fresca || ! $guardar ? null : ApiResponse::where('key', $llave)->first();

        if ($guardada?->fetched_at->isSameDay(now())) {
            return $guardada->payload;
        }

        $clave = config('services.football_data_org.key');

        if (blank($clave)) {
            throw new RuntimeException('Falta FOOTBALL_DATA_ORG_KEY en el archivo .env.');
        }

        // Si se llenó el minuto, se espera
        while (! RateLimiter::attempt('football-data-org', self::POR_MINUTO, fn () => true, 60)) {
            Sleep::for(RateLimiter::availableIn('football-data-org') + 1)->seconds();
        }

        // Falla con LimiteDeConsultasAlcanzado si ya se llegó al tope del día
        $this->contador->reservar(self::API);

        try {
            $respuesta = Http::baseUrl(config('services.football_data_org.base_url'))
                ->withHeaders(['X-Auth-Token' => $clave])
                ->timeout(30)
                ->get($ruta);
        } catch (ConnectionException) {
            throw new RuntimeException('No se pudo conectar con football-data.org.');
        }

        // La fuente pidió esperar: no es un error de datos
        if ($respuesta->status() === 429) {
            throw new DemasiadasConsultas('football-data.org pidió esperar (demasiadas consultas).');
        }

        if ($respuesta->failed() || ! is_array($respuesta->json())) {
            throw new RuntimeException("football-data.org respondió con error {$respuesta->status()}.");
        }

        $datos = $this->sinCuotas($respuesta->json());

        if ($guardar) {
            ApiResponse::updateOrCreate(['key' => $llave], ['payload' => $datos, 'fetched_at' => now()]);
        }

        return $datos;
    }

    // Regla de oro: las cuotas de esta fuente ni se guardan
    public function sinCuotas(array $datos): array
    {
        unset($datos['odds']);

        return array_map(fn ($v) => is_array($v) ? $this->sinCuotas($v) : $v, $datos);
    }
}
