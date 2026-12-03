<?php

namespace App\Futbol\Patrones;

use App\Models\Fixture;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

// Lee de la base los partidos que miran los patrones: cualquier competición guardada, marcador de los 90 minutos
final class HistorialDePatrones
{
    // Ganados en la mesa: no se jugaron de verdad
    private const EN_LA_MESA = ['AWD', 'WO'];

    // Se leen de más para poder separar casa y fuera
    private const LEER = 60;

    // Solo partidos anteriores a $corte (timestamp)
    public function muestra(Fixture $partido, int $corte): MuestraDePatrones
    {
        $hasta = Carbon::createFromTimestamp($corte);
        $local = $partido->home_team_id;
        $visita = $partido->away_team_id;
        $inicioLocal = $this->inicioDeTemporada($local, $hasta);
        $inicioVisita = $this->inicioDeTemporada($visita, $hasta);

        $h2h = $this->terminados($hasta)
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('fixtures.home_team_id', $local)->where('fixtures.away_team_id', $visita))
                ->orWhere(fn ($q) => $q->where('fixtures.home_team_id', $visita)->where('fixtures.away_team_id', $local)))
            ->limit(config('modelo.patrones.h2h'))->get()
            ->map(fn ($f) => self::desdeElEquipo($f, $local))->all();

        return new MuestraDePatrones(
            $this->recortar($this->delEquipo($local, $hasta), true, $inicioLocal),
            $this->recortar($this->delEquipo($visita, $hasta), false, $inicioVisita),
            $h2h, $inicioLocal, $inicioVisita,
        );
    }

    // Partidos terminados de unas temporadas antes de $hasta, vistos desde el local
    public function partidosDe(array $temporadas, Carbon $hasta): array
    {
        return $this->terminados($hasta)
            ->whereIn('fixtures.season_id', $temporadas)
            ->get()
            ->map(fn ($f) => self::desdeElEquipo($f, $f->home_team_id))->all();
    }

    // Un partido terminado (marcador de 90 minutos y estadísticas), visto desde el local.
    // null si no terminó, no tiene marcador o se ganó en la mesa.
    public function delPartido(Fixture $partido): ?PartidoDelEquipo
    {
        $f = $this->terminados(now()->addYears(10))->where('fixtures.id', $partido->id)->first();

        return $f ? self::desdeElEquipo($f, $f->home_team_id) : null;
    }

    // Primer partido de la liga que juega el equipo esta temporada (la última con un partido suyo antes del corte)
    public function inicioDeTemporada(int $equipo, Carbon $hasta): ?int
    {
        $temporada = Fixture::query()
            ->join('seasons', 'seasons.id', '=', 'fixtures.season_id')
            ->join('competitions', 'competitions.id', '=', 'seasons.competition_id')
            ->where('competitions.type', 'liga')
            ->where(fn ($q) => $q->where('fixtures.home_team_id', $equipo)->orWhere('fixtures.away_team_id', $equipo))
            ->where('fixtures.kickoff_at', '<', $hasta)
            ->orderByDesc('fixtures.kickoff_at')
            ->value('fixtures.season_id');

        return $temporada ? Fixture::where('season_id', $temporada)->orderBy('kickoff_at')->first(['kickoff_at'])->kickoff_at->getTimestamp() : null;
    }

    private function delEquipo(int $equipo, Carbon $hasta): array
    {
        return $this->terminados($hasta)
            ->where(fn ($q) => $q->where('fixtures.home_team_id', $equipo)->orWhere('fixtures.away_team_id', $equipo))
            ->limit(self::LEER)->get()
            ->map(fn ($f) => self::desdeElEquipo($f, $equipo))->all();
    }

    // Se guarda solo lo que usan los patrones: los últimos de todos, los últimos en su condición y la temporada
    private function recortar(array $partidos, bool $casa, ?int $inicio): array
    {
        $maximo = max(config('modelo.patrones.ventanas'));
        $todos = $condicion = 0;

        return array_values(array_filter($partidos, function (PartidoDelEquipo $x) use ($casa, $inicio, $maximo, &$todos, &$condicion) {
            $enCondicion = $x->casa === $casa;
            $sirve = ++$todos <= $maximo
                || ($enCondicion && $condicion < $maximo)
                || ($enCondicion && $inicio !== null && $x->fecha >= $inicio);
            $condicion += $enCondicion ? 1 : 0;

            return $sirve;
        }));
    }

    private function terminados(Carbon $hasta): Builder
    {
        return Fixture::query()
            ->whereIn('fixtures.status', array_values(array_diff(Fixture::TERMINADO, self::EN_LA_MESA)))
            ->whereNotNull('fixtures.home_goals')
            ->whereNotNull('fixtures.away_goals')
            ->where('fixtures.kickoff_at', '<', $hasta)
            ->leftJoin('fixture_stats as xl', fn ($j) => $j->on('xl.fixture_id', '=', 'fixtures.id')->on('xl.team_id', '=', 'fixtures.home_team_id'))
            ->leftJoin('fixture_stats as xv', fn ($j) => $j->on('xv.fixture_id', '=', 'fixtures.id')->on('xv.team_id', '=', 'fixtures.away_team_id'))
            ->orderByDesc('fixtures.kickoff_at')
            ->orderByDesc('fixtures.id')
            ->select(['fixtures.kickoff_at', 'fixtures.home_team_id', 'fixtures.home_goals', 'fixtures.away_goals',
                'xl.corners as corners_l', 'xv.corners as corners_v', 'xl.shots as remates_l', 'xv.shots as remates_v',
                'xl.shots_on_target as a_puerta_l', 'xv.shots_on_target as a_puerta_v',
                'xl.yellow_cards as amarillas_l', 'xv.yellow_cards as amarillas_v', 'xl.red_cards as rojas_l', 'xv.red_cards as rojas_v']);
    }

    private static function desdeElEquipo(Fixture $f, int $equipo): PartidoDelEquipo
    {
        $casa = $f->home_team_id === $equipo;
        $suma = fn (?int $a, ?int $b) => $a === null || $b === null ? null : $a + $b;
        $pares = [
            'corners' => [$f->corners_l, $f->corners_v],
            'tarjetas' => [$suma($f->amarillas_l, $f->rojas_l), $suma($f->amarillas_v, $f->rojas_v)],
            'remates' => [$f->remates_l, $f->remates_v],
            'remates_a_puerta' => [$f->a_puerta_l, $f->a_puerta_v],
        ];
        $estadisticas = [];

        foreach ($pares as $dato => [$l, $v]) {
            if ($l !== null && $v !== null) {
                $estadisticas[$dato] = $casa ? [$l, $v] : [$v, $l];
            }
        }

        return new PartidoDelEquipo($f->kickoff_at->getTimestamp(), $casa, $casa ? $f->home_goals : $f->away_goals,
            $casa ? $f->away_goals : $f->home_goals, $estadisticas);
    }
}
