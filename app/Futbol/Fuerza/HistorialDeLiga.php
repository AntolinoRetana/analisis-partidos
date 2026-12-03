<?php

namespace App\Futbol\Fuerza;

use App\Models\Competition;
use App\Models\Fixture;
use DateTimeInterface;

// Lee de la base los partidos terminados de una liga
final class HistorialDeLiga
{
    // Partidos anteriores a $hasta, ordenados por fecha
    public function partidos(Competition $liga, DateTimeInterface $hasta): array
    {
        return Fixture::query()
            ->join('seasons', 'seasons.id', '=', 'fixtures.season_id')
            ->where('seasons.competition_id', $liga->id)
            ->whereIn('fixtures.status', Fixture::TERMINADO)
            ->whereNotNull('fixtures.home_goals')
            ->whereNotNull('fixtures.away_goals')
            ->where('fixtures.kickoff_at', '<', $hasta)
            ->orderBy('fixtures.kickoff_at')
            ->orderBy('fixtures.id')
            ->leftJoin('fixture_stats as xl', fn ($j) => $j->on('xl.fixture_id', '=', 'fixtures.id')->on('xl.team_id', '=', 'fixtures.home_team_id'))
            ->leftJoin('fixture_stats as xv', fn ($j) => $j->on('xv.fixture_id', '=', 'fixtures.id')->on('xv.team_id', '=', 'fixtures.away_team_id'))
            ->get(['fixtures.kickoff_at', 'seasons.year', 'home_team_id', 'away_team_id', 'home_goals', 'away_goals',
                'xl.xg as xg_local', 'xv.xg as xg_visita'])
            ->map(fn ($f) => new PartidoJugado($f->kickoff_at->getTimestamp(), $f->year, $f->home_team_id,
                $f->away_team_id, $f->home_goals, $f->away_goals,
                $f->xg_local === null ? null : (float) $f->xg_local, $f->xg_visita === null ? null : (float) $f->xg_visita))
            ->all();
    }

    // Equipos inscritos en una temporada (aunque aún no hayan jugado)
    public function equipos(Competition $liga, int $temporada): array
    {
        $partidos = Fixture::query()
            ->join('seasons', 'seasons.id', '=', 'fixtures.season_id')
            ->where('seasons.competition_id', $liga->id)
            ->where('seasons.year', $temporada)
            ->get(['home_team_id', 'away_team_id']);

        return $partidos->pluck('home_team_id')->merge($partidos->pluck('away_team_id'))->unique()->values()->all();
    }

    // Equipos que no estaban la temporada anterior. Sin datos del año anterior, no se marca a nadie.
    public static function ascendidos(array $equipos, array $equiposAnterior): array
    {
        return $equiposAnterior === [] ? [] : array_values(array_diff($equipos, $equiposAnterior));
    }
}
