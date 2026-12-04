<?php

namespace App\Services\ApiFootball;

use Illuminate\Support\Facades\DB;

// Lleva la cuenta diaria (en UTC) de cada API
class ContadorDeConsultas
{
    // Límite del día de cada API (configurable en .env)
    private const LIMITES = [
        'football' => 'services.api_football.daily_limit',
        'football-data-org' => 'services.football_data_org.daily_limit',
    ];

    public function limite(string $api = 'football'): int
    {
        return (int) config(self::LIMITES[$api] ?? self::LIMITES['football']);
    }

    public function usadas(string $api): int
    {
        return (int) $this->fila($api, $this->hoy())->value('requests');
    }

    // Aparta una consulta antes de hacerla. Falla si ya no quedan.
    public function reservar(string $api): void
    {
        $dia = $this->hoy();

        DB::table('api_usage')->insertOrIgnore([
            'api' => $api,
            'date' => $dia,
            'requests' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Sumar solo si queda cupo, en una sola operación
        $sumadas = $this->fila($api, $dia)
            ->where('requests', '<', $this->limite($api))
            ->increment('requests', 1, ['updated_at' => now()]);

        if ($sumadas === 0) {
            throw new LimiteDeConsultasAlcanzado($api, $this->limite($api));
        }
    }

    // Si la API dice que se han gastado más, se usa su número
    public function sincronizar(string $api, int $usadasSegunApi): void
    {
        $this->fila($api, $this->hoy())
            ->where('requests', '<', $usadasSegunApi)
            ->update(['requests' => $usadasSegunApi, 'updated_at' => now()]);
    }

    private function fila(string $api, string $dia)
    {
        return DB::table('api_usage')->where('api', $api)->where('date', $dia);
    }

    private function hoy(): string
    {
        return now('UTC')->toDateString();
    }
}
