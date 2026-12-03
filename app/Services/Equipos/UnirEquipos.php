<?php

namespace App\Services\Equipos;

use App\Models\Team;
use App\Services\Sincronizacion\UnirPartidosRepetidos;
use Illuminate\Support\Facades\DB;

// Junta en uno dos equipos que son el mismo club (por ejemplo, el CSV lo escribió distinto otra temporada)
class UnirEquipos
{
    public function __construct(private UnirPartidosRepetidos $repetidos) {}

    public function unir(Team $queda, Team $sobra): void
    {
        DB::transaction(function () use ($queda, $sobra) {
            DB::table('fixtures')->where('home_team_id', $sobra->id)->update(['home_team_id' => $queda->id]);
            DB::table('fixtures')->where('away_team_id', $sobra->id)->update(['away_team_id' => $queda->id]);

            foreach (['fixture_stats', 'scorers', 'injuries', 'standings', 'team_aliases'] as $tabla) {
                DB::table($tabla)->where('team_id', $sobra->id)->update(['team_id' => $queda->id]);
            }

            // El id de la API es único: se suelta antes de pasarlo
            $idApi = $sobra->api_football_id;
            $sobra->update(['api_football_id' => null]);
            $queda->update([
                'api_football_id' => $queda->api_football_id ?? $idApi,
                'country' => $queda->country ?? $sobra->country,
            ]);
            $sobra->delete();

            $this->repetidos->unir();
        });
    }
}
