<?php

namespace App\Services\Presentacion;

use App\Models\Fixture;
use App\Models\Team;
use Illuminate\Support\Carbon;

// Últimos partidos y descanso de un equipo antes de una fecha (en cualquier competición guardada)
class FormaDelEquipo
{
    // Partidos que no se jugaron
    private const SIN_JUGAR = ['PST', 'CANC', 'ABD', 'SUSP'];

    // Del más reciente al más antiguo
    public function ultimos(Team $equipo, Carbon $antes, int $cuantos = 5): array
    {
        return $this->deEquipo($equipo)->where('kickoff_at', '<', $antes)
            ->whereIn('status', Fixture::TERMINADO)->whereNotNull('home_goals')
            ->with(['homeTeam', 'awayTeam', 'season.competition', 'stats', 'predictions'])
            ->orderByDesc('kickoff_at')->limit($cuantos)->get()
            ->map(function (Fixture $f) use ($equipo) {
                $casa = $f->home_team_id === $equipo->id;
                [$favor, $contra] = $casa ? [$f->home_goals, $f->away_goals] : [$f->away_goals, $f->home_goals];

                return [
                    'fecha' => $f->kickoff_at->local(),
                    'rival' => ($casa ? $f->awayTeam : $f->homeTeam)->name,
                    'casa' => $casa,
                    'marcador' => "{$favor}-{$contra}",
                    'resultado' => $favor > $contra ? 'G' : ($favor === $contra ? 'E' : 'P'),
                    'competicion' => $f->season->competition->name,
                    // Medio tiempo, visto desde el equipo (null si no está guardado)
                    'mt' => $f->home_goals_ht === null || $f->away_goals_ht === null ? null
                        : ($casa ? "{$f->home_goals_ht}-{$f->away_goals_ht}" : "{$f->away_goals_ht}-{$f->home_goals_ht}"),
                    // Córners, tarjetas, remates y al arco: a favor y en contra ([] si no hay datos)
                    'numeros' => NumerosDelPartido::aFavorYEnContra($f, $equipo->id),
                    // Total del partido: lo que pasó y lo que esperaba el modelo antes ([dato => número o null])
                    'reales' => NumerosDelPartido::totales($f),
                    'esperados' => EsperadosPasados::de($f),
                    // Para medir al rival (FuerzaDelRival)
                    'rival_id' => $casa ? $f->away_team_id : $f->home_team_id,
                    'inicio' => $f->kickoff_at,
                    'season' => $f->season,
                ];
            })->all();
    }

    // Días desde el partido anterior, aunque aún no se haya jugado: ['dias' => , 'competicion' => ] o null
    public function descanso(Team $equipo, Carbon $inicio): ?array
    {
        $previo = $this->deEquipo($equipo)->where('kickoff_at', '<', $inicio)
            ->whereNotIn('status', self::SIN_JUGAR)
            ->with('season.competition')->orderByDesc('kickoff_at')->first();

        return $previo ? [
            'dias' => (int) $previo->kickoff_at->local()->startOfDay()->diffInDays($inicio->local()->startOfDay()),
            'competicion' => $previo->season->competition->name,
        ] : null;
    }

    // Próximo partido guardado después de este (solo hay calendario de ligas y Champions). "Posibles rotaciones" si es
    // de otra competición y llega en pocos días.
    public function despues(Team $equipo, Fixture $partido): ?array
    {
        $siguiente = $this->deEquipo($equipo)->where('kickoff_at', '>', $partido->kickoff_at)
            ->whereNotIn('status', self::SIN_JUGAR)
            ->with('season.competition', 'homeTeam', 'awayTeam')->orderBy('kickoff_at')->first();

        if (! $siguiente) {
            return null;
        }

        $dias = (int) $partido->kickoff_at->local()->startOfDay()->diffInDays($siguiente->kickoff_at->local()->startOfDay());
        $competicion = $siguiente->season->competition;
        $otra = $competicion->id !== $partido->season->competition_id;

        return [
            'dias' => $dias,
            'rival' => ($siguiente->home_team_id === $equipo->id ? $siguiente->awayTeam : $siguiente->homeTeam)->name,
            'competicion' => config("presentacion.calendario.nombres_cortos.{$competicion->name}", $competicion->name),
            'otra' => $otra,
            'rotaciones' => $otra && $dias <= config('presentacion.calendario.dias_rotaciones'),
        ];
    }

    private function deEquipo(Team $equipo)
    {
        return Fixture::query()->where(fn ($q) => $q->where('home_team_id', $equipo->id)->orWhere('away_team_id', $equipo->id));
    }
}
