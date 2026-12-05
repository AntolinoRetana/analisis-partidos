<?php

namespace App\Services\Sincronizacion;

use App\Models\Fixture;
use Illuminate\Support\Facades\DB;

// Une el mismo partido guardado dos veces (una por fuente) cuando un nombre de equipo se corrigió tarde.
// Las cuotas de la copia borrada vuelven en el siguiente csv:importar.
class UnirPartidosRepetidos
{
    private const COLUMNAS = ['api_football_id', 'fdo_id', 'kickoff_at', 'status', 'round', 'referee',
        'home_goals', 'away_goals', 'home_goals_ht', 'away_goals_ht'];

    // Devuelve cuántas copias se unieron
    public function unir(): int
    {
        // Misma temporada, mismo local y visita...
        $grupos = Fixture::query()
            ->select('season_id', 'home_team_id', 'away_team_id')
            ->groupBy('season_id', 'home_team_id', 'away_team_id')
            ->havingRaw('count(*) > 1')
            ->get();

        $unidos = 0;

        foreach ($grupos as $g) {
            $partidos = Fixture::where($g->only(['season_id', 'home_team_id', 'away_team_id']))->orderBy('id')->get();

            foreach ($partidos as $i => $queda) {
                foreach ($partidos->slice($i + 1) as $sobra) {
                    // ...y menos de 3 días de diferencia (en una liga pueden jugarse dos veces en la temporada)
                    if ($queda->exists && $sobra->exists && abs($queda->kickoff_at->diffInDays($sobra->kickoff_at)) <= 3
                        && $this->juntar($queda, $sobra)) {
                        $unidos++;
                    }
                }
            }
        }

        return $unidos;
    }

    // false si no se pudo unir
    private function juntar(Fixture $queda, Fixture $sobra): bool
    {
        // Lo que apostó la práctica automática nunca se borra: se queda el partido que lo tiene. Si los dos tienen, no
        // se unen (no debería pasar: solo el que tenía pronóstico antes del inicio puede tenerlo).
        $apostado = fn (Fixture $f) => DB::table('practica_automatica')->where('fixture_id', $f->id)->exists();

        if ($apostado($sobra)) {
            if ($apostado($queda)) {
                return false;
            }

            [$queda, $sobra] = [$sobra, $queda];
        }

        DB::transaction(function () use ($queda, $sobra) {
            $faltan = [];

            foreach (self::COLUMNAS as $c) {
                if ($queda->{$c} === null && $sobra->{$c} !== null) {
                    $faltan[$c] = $sobra->{$c};
                }
            }

            // Los ids de cada fuente son únicos: se sueltan antes de pasarlos
            $sobra->update(['api_football_id' => null, 'fdo_id' => null]);
            $queda->update($faltan);

            // Estadísticas y lesionados que el partido que queda no tenga
            $tiene = $queda->stats()->pluck('team_id');
            $sobra->stats()->whereNotIn('team_id', $tiene)->update(['fixture_id' => $queda->id]);
            DB::table('injuries')->where('fixture_id', $sobra->id)
                ->whereNotIn('player_id', DB::table('injuries')->where('fixture_id', $queda->id)->select('player_id'))
                ->update(['fixture_id' => $queda->id]);
            DB::table('cambios_de_hora')->where('fixture_id', $sobra->id)->update(['fixture_id' => $queda->id]);

            $sobra->delete();
        });

        return true;
    }
}
