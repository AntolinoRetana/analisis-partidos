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

    public function partidos(Season $temporada, array $respuesta): void
    {
        foreach ($respuesta['matches'] ?? [] as $x) {
            // En eliminatorias aún sin definir no hay equipos
            if (empty($x['homeTeam']['id']) || empty($x['awayTeam']['id'])) {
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

            $this->partidos->guardar($temporada, 'fdo_id', $x['id'],
                $this->equipo($temporada, $x['homeTeam']), $this->equipo($temporada, $x['awayTeam']), [
                    'kickoff_at' => Carbon::parse($x['utcDate'])->utc(),
                    'status' => $estado,
                    'round' => isset($x['matchday']) ? "Jornada {$x['matchday']}" : ($x['stage'] ?? null),
                    'referee' => $x['referees'][0]['name'] ?? null,
                    'home_goals' => $final['home'] ?? null,
                    'away_goals' => $final['away'] ?? null,
                    'home_goals_ht' => $final ? ($x['score']['halfTime']['home'] ?? null) : null,
                    'away_goals_ht' => $final ? ($x['score']['halfTime']['away'] ?? null) : null,
                ]);
        }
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
