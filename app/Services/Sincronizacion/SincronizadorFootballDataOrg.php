<?php

namespace App\Services\Sincronizacion;

use App\Models\Scorer;
use App\Models\Season;
use App\Models\Team;
use App\Services\Equipos\Equivalencias;
use Illuminate\Support\Carbon;

// Pasa las respuestas de football-data.org a las tablas
class SincronizadorFootballDataOrg
{
    private const ESTADOS = [
        'FINISHED' => 'FT', 'AWARDED' => 'AWD', 'POSTPONED' => 'PST', 'CANCELLED' => 'CANC',
        'SUSPENDED' => 'SUSP', 'IN_PLAY' => 'LIVE', 'PAUSED' => 'LIVE',
    ];

    public function __construct(private Equivalencias $equivalencias, private GuardadorDePartidos $partidos) {}

    // $soloConCsv: en ligas con CSV se saltan los partidos de equipos aún sin emparejar con su nombre del CSV.
    // Devuelve los nombres saltados (para revisarlos en /admin/equipos).
    public function partidos(Season $temporada, array $respuesta, bool $soloConCsv = false): array
    {
        $saltados = [];
        $arbitroDelCsv = in_array($temporada->competition->api_football_id, config('fuentes.arbitro_del_csv'), true);

        foreach ($respuesta['matches'] ?? [] as $x) {
            // En eliminatorias aún sin definir no hay equipos
            if (empty($x['homeTeam']['id']) || empty($x['awayTeam']['id'])) {
                continue;
            }

            $local = $this->equipo($temporada, $x['homeTeam']);
            $visita = $this->equipo($temporada, $x['awayTeam']);

            if ($soloConCsv && ($local->csv_name === null || $visita->csv_name === null)) {
                foreach ([[$local, $x['homeTeam']], [$visita, $x['awayTeam']]] as [$equipo, $dato]) {
                    if ($equipo->csv_name === null) {
                        $saltados[$dato['name']] = true;
                    }
                }

                continue;
            }

            $estado = self::ESTADOS[$x['status']] ?? 'NS';
            $duracion = $x['score']['duration'] ?? 'REGULAR';

            if ($estado === 'FT' && $duracion !== 'REGULAR') {
                $estado = $duracion === 'EXTRA_TIME' ? 'AET' : 'PEN';
            }

            // Marcador de los 90 minutos; si hubo prórroga viene aparte
            $final = $duracion === 'REGULAR' ? ($x['score']['fullTime'] ?? []) : ($x['score']['regularTime'] ?? []);
            $final = in_array($estado, ['FT', 'AET', 'PEN', 'AWD'], true) ? $final : [];

            $this->partidos->guardar($temporada, 'fdo_id', $x['id'], $local, $visita, [
                'kickoff_at' => Carbon::parse($x['utcDate'])->utc(),
                'status' => $estado,
                'round' => isset($x['matchday']) ? "Jornada {$x['matchday']}" : ($x['stage'] ?? null),
                'referee' => $arbitroDelCsv ? null : ($x['referees'][0]['name'] ?? null),
                'home_goals' => $final['home'] ?? null,
                'away_goals' => $final['away'] ?? null,
                'home_goals_ht' => $final ? ($x['score']['halfTime']['home'] ?? null) : null,
                'away_goals_ht' => $final ? ($x['score']['halfTime']['away'] ?? null) : null,
            ]);
        }

        return array_keys($saltados);
    }

    public function goleadores(Season $temporada, array $respuesta): void
    {
        Scorer::where('season_id', $temporada->id)->delete();

        foreach ($respuesta['scorers'] ?? [] as $x) {
            Scorer::create([
                'season_id' => $temporada->id,
                'team_id' => $this->equipo($temporada, $x['team'])->id,
                'player_id' => $x['player']['id'],
                'player_name' => $x['player']['name'],
                'goals' => $x['goals'] ?? 0,
                // Sin asistencias la fuente manda null: son 0
                'assists' => $x['assists'] ?? 0,
                'penalties' => $x['penalties'] ?? null,
                'played' => $x['playedMatches'] ?? null,
                'fetched_at' => now(),
            ]);
        }
    }

    private function equipo(Season $temporada, array $dato): Team
    {
        $competicion = $temporada->competition;

        return $this->equivalencias->equipo('football_data_org', (string) $dato['id'], $dato['name'],
            $competicion->type === 'liga' ? $competicion->country : null, [$dato['shortName'] ?? '']);
    }
}
