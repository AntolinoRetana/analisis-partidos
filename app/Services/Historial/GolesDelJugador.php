<?php

namespace App\Services\Historial;

use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Scorer;
use Illuminate\Support\Carbon;

// Goles de un jugador en un partido, sin datos por partido: se comparan sus goles en la tabla de goleadores
// de antes (guardada en el pronóstico) y de después. Solo vale si el equipo jugó un único partido entre
// las dos descargas.
final class GolesDelJugador
{
    // La descarga de después debe ser al menos estas horas posterior al inicio (partido ya terminado)
    private const HORAS_DE_PARTIDO = 3;

    // Goles en el partido; 'pendiente' si aún no hay descarga de después; null si hay duda (sin datos)
    public function goles(Prediction $p, Fixture $partido, string $lado, string $nombre): int|string|null
    {
        $antes = collect($p->details['goleadores'][$lado] ?? [])->firstWhere('nombre', $nombre);

        if (! $antes || empty($antes['descargado'])) {
            return null;
        }

        $equipo = $lado === 'local' ? $partido->home_team_id : $partido->away_team_id;
        $tabla = Scorer::where(['season_id' => $partido->season_id, 'team_id' => $equipo]);
        $descarga = (clone $tabla)->max('fetched_at');

        if (! $descarga || Carbon::parse($descarga)->lessThan($partido->kickoff_at->copy()->addHours(self::HORAS_DE_PARTIDO))) {
            return 'pendiente';
        }

        // Partidos del equipo en esta competición entre las dos descargas: tiene que ser solo este
        $entre = Fixture::where('season_id', $partido->season_id)
            ->where(fn ($q) => $q->where('home_team_id', $equipo)->orWhere('away_team_id', $equipo))
            ->where('kickoff_at', '>', Carbon::createFromTimestamp($antes['descargado']))
            ->where('kickoff_at', '<', $descarga)
            ->pluck('id')->all();
        $despues = (clone $tabla)->where('player_name', $nombre)->first();

        if ($entre !== [$partido->id] || ! $despues || $despues->goals < $antes['goles']) {
            return null;
        }

        return $despues->goals - $antes['goles'];
    }
}
