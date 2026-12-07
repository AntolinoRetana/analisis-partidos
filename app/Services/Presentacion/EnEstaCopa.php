<?php

namespace App\Services\Presentacion;

use App\Futbol\Cruzado\HistorialDeCopas;
use App\Models\Fixture;
use Illuminate\Support\Collection;

// "En esta Champions" (o la copa que sea): los partidos anteriores de cada equipo en esta misma competición y
// temporada, con el promedio de goles. Córners y remates no hay (sin datos de copa en el plan gratis).
// Solo presentación: lee fixtures.
final class EnEstaCopa
{
    private const JUGADOS = ['FT', 'AET', 'PEN'];

    public function __construct(private HistorialDeCopas $copas) {}

    /**
     * ['local' => equipo, 'visita' => equipo]. Equipo: ['partidos' => [['fecha', 'rival', 'favor', 'contra',
     * 'mt_favor', 'mt_contra', 'donde' => 'casa'|'fuera'|'neutral', 'resultado' => 'G'|'E'|'P']] (el más reciente
     * arriba), 'goles' => ['favor', 'contra'] o null].
     */
    public function de(Fixture $partido): array
    {
        $partido->loadMissing('season.competition');
        $antes = Fixture::with('homeTeam', 'awayTeam')->where('season_id', $partido->season_id)
            ->whereIn('status', self::JUGADOS)->whereNotNull('home_goals')->whereNotNull('away_goals')
            ->where('kickoff_at', '<', $partido->kickoff_at)->orderByDesc('kickoff_at')->get();

        return [
            'local' => $this->equipo($partido->home_team_id, $antes, $partido),
            'visita' => $this->equipo($partido->away_team_id, $antes, $partido),
        ];
    }

    private function equipo(int $equipo, Collection $antes, Fixture $partido): array
    {
        $filas = $antes->filter(fn (Fixture $f) => in_array($equipo, [$f->home_team_id, $f->away_team_id], true))
            ->map(function (Fixture $f) use ($equipo, $partido) {
                $local = $f->home_team_id === $equipo;
                [$favor, $contra] = $local ? [$f->home_goals, $f->away_goals] : [$f->away_goals, $f->home_goals];
                [$mtFavor, $mtContra] = $local ? [$f->home_goals_ht, $f->away_goals_ht] : [$f->away_goals_ht, $f->home_goals_ht];

                return [
                    'fecha' => $f->kickoff_at,
                    'rival' => ($local ? $f->awayTeam : $f->homeTeam)->name,
                    'favor' => $favor,
                    'contra' => $contra,
                    'mt_favor' => $mtFavor,
                    'mt_contra' => $mtContra,
                    'donde' => $this->copas->esNeutral($partido->season->competition, $f->round, $f->neutral) ? 'neutral' : ($local ? 'casa' : 'fuera'),
                    'resultado' => $favor > $contra ? 'G' : ($favor < $contra ? 'P' : 'E'),
                ];
            })->values();

        return [
            'partidos' => $filas->all(),
            'goles' => $filas->isEmpty() ? null : ['favor' => round($filas->avg('favor'), 1), 'contra' => round($filas->avg('contra'), 1)],
        ];
    }
}
