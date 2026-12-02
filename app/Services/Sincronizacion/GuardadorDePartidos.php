<?php

namespace App\Services\Sincronizacion;

use App\Models\Fixture;
use App\Models\Season;
use App\Models\Team;

// Crea o actualiza un partido sin duplicar el que haya traído otra fuente
class GuardadorDePartidos
{
    public function guardar(Season $temporada, string $columnaId, int $id, Team $local, Team $visita, array $datos): Fixture
    {
        $partido = Fixture::where($columnaId, $id)->first()
            ?? Fixture::where(['season_id' => $temporada->id, 'home_team_id' => $local->id, 'away_team_id' => $visita->id])
                ->whereNull($columnaId)
                ->whereBetween('kickoff_at', [
                    $datos['kickoff_at']->copy()->subDays(3), $datos['kickoff_at']->copy()->addDays(3),
                ])
                ->first()
            ?? new Fixture;

        // Un dato vacío no borra uno que ya estaba
        $partido->fill(array_filter($datos, fn ($v) => $v !== null));
        $partido->fill([
            $columnaId => $id,
            'season_id' => $temporada->id,
            'home_team_id' => $local->id,
            'away_team_id' => $visita->id,
        ])->save();

        // Si se corrigió un equipo, quitar estadísticas del equipo anterior
        $partido->stats()->whereNotIn('team_id', [$local->id, $visita->id])->delete();

        return $partido;
    }
}
