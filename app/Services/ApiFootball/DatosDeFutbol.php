<?php

namespace App\Services\ApiFootball;

use App\Models\ApiResponse;
use App\Models\Fixture;
use App\Models\Team;
use Illuminate\Support\Carbon;

// Aquí están las reglas de cuándo volver a pedir cada dato
class DatosDeFutbol
{
    // Espera mínima antes de volver a consultar un partido sin terminar
    private const MINUTOS_PARTIDO_PENDIENTE = 15;

    public function __construct(private CacheDeRespuestas $cache) {}

    // Lista de ligas: cambia poco, 1 vez por semana
    public function ligas(): array
    {
        return $this->cache->obtener('leagues', [],
            fn (ApiResponse $r) => $r->fetched_at->gt(now()->subWeek()));
    }

    // Calendario completo de una competición: 1 vez al día
    public function partidosDeLiga(int $liga, int $temporada): array
    {
        return $this->cache->obtener('fixtures', ['league' => $liga, 'season' => $temporada],
            fn (ApiResponse $r) => $r->fetched_at->isSameDay(now()));
    }

    // Calendario de una temporada ya terminada: se descarga una vez y queda para siempre
    public function partidosDeTemporadaTerminada(int $liga, int $temporada): array
    {
        return $this->cache->obtener('fixtures', ['league' => $liga, 'season' => $temporada], fn () => true);
    }

    // Córners, tarjetas y remates de un partido terminado. Si llega vacío, se reintenta otro día.
    public function estadisticasDePartido(int $id): array
    {
        return $this->cache->obtener('fixtures/statistics', ['fixture' => $id],
            fn (ApiResponse $r) => ! empty($r->payload['response']) || $r->fetched_at->isSameDay(now()));
    }

    // Lesionados y suspendidos: 1 vez al día por competición
    public function lesionados(int $liga, int $temporada): array
    {
        return $this->cache->obtener('injuries', ['league' => $liga, 'season' => $temporada],
            fn (ApiResponse $r) => $r->fetched_at->isSameDay(now()));
    }

    // Tabla de posiciones: 1 vez al día por liga
    public function posiciones(int $liga, int $temporada): array
    {
        return $this->cache->obtener('standings', ['league' => $liga, 'season' => $temporada],
            fn (ApiResponse $r) => $r->fetched_at->isSameDay(now()));
    }

    // Partidos de un día: 1 sola consulta por fecha
    public function partidosDelDia(string $fecha): array
    {
        return $this->cache->obtener('fixtures', ['date' => $fecha], fn () => true);
    }

    // Un partido terminado se descarga una vez y queda para siempre
    public function partido(int $id): array
    {
        return $this->cache->obtener('fixtures', ['id' => $id], function (ApiResponse $r) {
            $estado = $r->payload['response'][0]['fixture']['status']['short'] ?? null;

            return in_array($estado, Fixture::TERMINADO, true)
                || $r->fetched_at->gt(now()->subMinutes(self::MINUTOS_PARTIDO_PENDIENTE));
        });
    }

    // Estadísticas: solo si el equipo jugó desde la última descarga
    public function estadisticasDeEquipo(Team $equipo, int $liga, int $temporada): array
    {
        return $this->cache->obtener('teams/statistics',
            ['league' => $liga, 'season' => $temporada, 'team' => $equipo->api_football_id],
            fn (ApiResponse $r) => ! $this->terminadosDesde($r->fetched_at)
                ->where(fn ($q) => $q->where('home_team_id', $equipo->id)->orWhere('away_team_id', $equipo->id))
                ->exists());
    }

    // Historial entre dos equipos: solo si volvieron a enfrentarse
    public function enfrentamientos(Team $uno, Team $otro): array
    {
        // Mismo orden siempre, para no guardar dos veces el mismo historial
        $ids = [$uno->api_football_id, $otro->api_football_id];
        sort($ids);
        $equipos = [$uno->id, $otro->id];

        return $this->cache->obtener('fixtures/headtohead', ['h2h' => implode('-', $ids)],
            fn (ApiResponse $r) => ! $this->terminadosDesde($r->fetched_at)
                ->whereIn('home_team_id', $equipos)
                ->whereIn('away_team_id', $equipos)
                ->exists());
    }

    private function terminadosDesde(Carbon $fecha)
    {
        // Se restan 3 horas por si el partido estaba en juego al descargar
        return Fixture::whereIn('status', Fixture::TERMINADO)
            ->where('kickoff_at', '>', $fecha->copy()->subHours(3))
            ->where('kickoff_at', '<=', now());
    }
}
