<?php

namespace App\Services\Sincronizacion;

use App\Models\ApiResponse;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Season;
use App\Models\Team;
use App\Services\FootballDataOrg\ClienteFootballDataOrg;
use Illuminate\Support\Facades\DB;

// Vuelve a pasar a las tablas todo lo ya descargado, sin gastar consultas
class ReaplicarGuardados
{
    public function __construct(
        private SincronizadorApiFootball $api,
        private SincronizadorFootballDataOrg $fdo,
        private UnirPartidosRepetidos $repetidos,
    ) {}

    public function todo(): void
    {
        DB::transaction(function () {
            // Primero equipos (traen país), luego partidos y al final lo que depende de ellos
            foreach ($this->guardadas('teams?%') as $r) {
                $this->api->equipos($r->payload);
            }

            foreach ($this->guardadas('fixtures?league=%') as $r) {
                parse_str(substr($r->key, strlen('fixtures?')), $p);

                if ($temporada = $this->temporada((int) $p['league'], (int) $p['season'])) {
                    $this->api->partidos($temporada, $r->payload);
                }
            }

            foreach ($this->guardadas('fixtures/statistics?%') as $r) {
                parse_str(substr($r->key, strlen('fixtures/statistics?')), $p);

                if ($partido = Fixture::where('api_football_id', $p['fixture'])->first()) {
                    $this->api->estadisticas($partido, $r->payload);
                }
            }

            foreach ($this->guardadas('injuries?%') as $r) {
                parse_str(substr($r->key, strlen('injuries?')), $p);

                if ($temporada = $this->temporada((int) $p['league'], (int) $p['season'])) {
                    $this->api->lesionados($temporada, $r->payload);
                }
            }

            foreach (config('fuentes.football_data_org') as $id => $codigo) {
                $this->desdeFdo($id, "competitions/{$codigo}/matches", 'partidos');
            }

            foreach (config('fuentes.goleadores') as $id => $codigo) {
                $this->desdeFdo($id, ClienteFootballDataOrg::rutaGoleadores($codigo), 'goleadores');
            }

            // Tras corregir un nombre, el mismo partido puede estar dos veces (una por fuente)
            $this->repetidos->unir();

            // Borrar equipos que quedaron sin nada tras una corrección
            Team::whereNull('csv_name')
                ->whereNotIn('id', DB::table('team_aliases')->select('team_id'))
                ->whereNotIn('id', DB::table('fixtures')->select('home_team_id'))
                ->whereNotIn('id', DB::table('fixtures')->select('away_team_id'))
                ->whereNotIn('id', DB::table('standings')->select('team_id'))
                ->whereNotIn('id', DB::table('scorers')->select('team_id'))
                ->whereNotIn('id', DB::table('injuries')->select('team_id'))
                ->whereNotIn('id', DB::table('fixture_stats')->select('team_id'))
                ->delete();
        });
    }

    private function desdeFdo(int $id, string $ruta, string $metodo): void
    {
        $r = ApiResponse::where('key', "fdo:{$ruta}")->first();
        $inicio = $r?->payload['filters']['season'] ?? null;

        if ($inicio && ($temporada = $this->temporada($id, (int) $inicio))) {
            $this->fdo->{$metodo}($temporada, $r->payload);
        }
    }

    private function guardadas(string $patron)
    {
        return ApiResponse::where('key', 'like', $patron)->orderBy('id')->get();
    }

    private function temporada(int $idCompeticion, int $anio): ?Season
    {
        return Competition::where('api_football_id', $idCompeticion)->first()
            ?->seasons()->firstOrCreate(['year' => $anio]);
    }
}
