<?php

namespace App\Futbol\Bajas;

use App\Models\Fixture;
use App\Models\Scorer;
use Illuminate\Support\Collection;

// Jugadores de la tabla de goleadores de un equipo con su parte de goles + asistencias del equipo.
// La tabla es la de la temporada del partido o, si no hay (por ejemplo, en una copa), la de su liga más reciente.
final class ParteDelJugador
{
    // [nombre => ['goles' => , 'asistencias' => , 'parte' => ]], de mayor a menor parte
    public function delEquipo(Fixture $partido, int $equipo): array
    {
        $filas = $this->tabla($partido, $equipo);
        $total = $filas->sum(fn (Scorer $s) => $s->goals + ($s->assists ?? 0));

        if ($total <= 0) {
            return [];
        }

        return $filas
            ->mapWithKeys(fn (Scorer $s) => [$s->player_name => ['goles' => $s->goals, 'asistencias' => $s->assists ?? 0,
                'parte' => ($s->goals + ($s->assists ?? 0)) / $total]])
            ->sortByDesc('parte')
            ->all();
    }

    private function tabla(Fixture $partido, int $equipo): Collection
    {
        $propia = Scorer::where(['season_id' => $partido->season_id, 'team_id' => $equipo])->get();

        if ($propia->isNotEmpty()) {
            return $propia;
        }

        $temporada = Scorer::query()
            ->join('seasons', 'seasons.id', '=', 'scorers.season_id')
            ->join('competitions', 'competitions.id', '=', 'seasons.competition_id')
            ->where('competitions.type', 'liga')
            ->where('scorers.team_id', $equipo)
            ->orderByDesc('seasons.year')
            ->value('scorers.season_id');

        return $temporada ? Scorer::where(['season_id' => $temporada, 'team_id' => $equipo])->get() : collect();
    }
}
