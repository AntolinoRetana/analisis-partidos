<?php

namespace App\Services\Presentacion;

use App\Models\Fixture;

// Tarjetas del árbitro designado esta temporada: amarillas y rojas promedio por partido (de los dos equipos), con
// cuántos partidos. Solo información: desde la 2.6.1 el árbitro no cambia las probabilidades de tarjetas.
final class ArbitroDeLaTemporada
{
    // ['arbitro' => , 'partidos' => N, 'amarillas' => , 'rojas' => ] o null si no hay árbitro o partidos con datos
    public static function de(Fixture $partido): ?array
    {
        if (! $partido->referee) {
            return null;
        }

        $partidos = Fixture::with('stats')
            ->where('referee', $partido->referee)
            ->whereHas('season', fn ($q) => $q->where('current', true))
            ->where('kickoff_at', '<', $partido->kickoff_at)
            ->whereNotNull('home_goals')
            ->get()
            // Solo los que tienen las tarjetas de los dos equipos
            ->filter(fn (Fixture $f) => $f->stats->count() === 2 && $f->stats->every(fn ($s) => $s->yellow_cards !== null && $s->red_cards !== null));

        if ($partidos->isEmpty()) {
            return null;
        }

        return [
            'arbitro' => $partido->referee,
            'partidos' => $partidos->count(),
            'amarillas' => round($partidos->avg(fn ($f) => $f->stats->sum('yellow_cards')), 1),
            'rojas' => round($partidos->avg(fn ($f) => $f->stats->sum('red_cards')), 1),
        ];
    }
}
