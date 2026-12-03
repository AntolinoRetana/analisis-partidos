<?php

namespace App\Services\Sincronizacion;

use App\Models\Fixture;
use App\Models\Injury;
use App\Models\Season;
use App\Models\Team;
use App\Services\Equipos\Equivalencias;
use Illuminate\Support\Carbon;

// Pasa las respuestas de API-Football a las tablas
class SincronizadorApiFootball
{
    private const ESTADISTICAS = [
        'Total Shots' => 'shots',
        'Shots on Goal' => 'shots_on_target',
        'Corner Kicks' => 'corners',
        'Fouls' => 'fouls',
        'Yellow Cards' => 'yellow_cards',
        'Red Cards' => 'red_cards',
        'expected_goals' => 'xg',
    ];

    public function __construct(private Equivalencias $equivalencias, private GuardadorDePartidos $partidos) {}

    public function equipos(array $respuesta): void
    {
        foreach ($respuesta['response'] ?? [] as $x) {
            $this->equipo($x['team'], $x['team']['country'] ?? null);
        }
    }

    public function partidos(Season $temporada, array $respuesta): void
    {
        // En una liga o copa nacional todos los equipos son del mismo país
        $pais = $temporada->competition->country;
        $pais = $pais === 'World' ? null : $pais;

        foreach ($respuesta['response'] ?? [] as $x) {
            $estado = self::estado($x);
            $terminado = in_array($estado, Fixture::TERMINADO, true);
            // Siempre el marcador de los 90 minutos (sin prórroga ni penales)
            $final = $terminado ? $x['score']['fulltime'] : [];
            $descanso = $terminado ? $x['score']['halftime'] : [];

            $datos = [
                'kickoff_at' => Carbon::parse($x['fixture']['date'])->utc(),
                'status' => $estado,
                'round' => $x['league']['round'] ?? null,
                'referee' => $x['fixture']['referee'] ?? null,
                'home_goals' => $final['home'] ?? null,
                'away_goals' => $final['away'] ?? null,
                'home_goals_ht' => $descanso['home'] ?? null,
                'away_goals_ht' => $descanso['away'] ?? null,
            ];

            // Errores de la fuente revisados a mano (config/fuentes.php)
            $datos = array_replace($datos, config('fuentes.correcciones_api_football')[$x['fixture']['id']] ?? []);

            $this->partidos->guardar($temporada, 'api_football_id', $x['fixture']['id'],
                $this->equipo($x['teams']['home'], $pais), $this->equipo($x['teams']['away'], $pais), $datos);
        }
    }

    // La API a veces marca "FT" un partido que tuvo prórroga o penales: se corrige con lo que trae en 'score'
    private static function estado(array $x): string
    {
        $estado = $x['fixture']['status']['short'];
        $conDatos = fn (?array $marcador) => ($marcador['home'] ?? null) !== null || ($marcador['away'] ?? null) !== null;

        if ($estado !== 'FT') {
            return $estado;
        }

        return match (true) {
            $conDatos($x['score']['penalty'] ?? null) => 'PEN',
            $conDatos($x['score']['extratime'] ?? null) => 'AET',
            default => 'FT',
        };
    }

    public function estadisticas(Fixture $partido, array $respuesta): void
    {
        foreach ($respuesta['response'] ?? [] as $x) {
            $equipo = $this->equipo($x['team'], null);

            if (! in_array($equipo->id, [$partido->home_team_id, $partido->away_team_id], true)) {
                continue;
            }

            $valores = array_column($x['statistics'], 'value', 'type');
            $datos = [];

            foreach (self::ESTADISTICAS as $tipo => $columna) {
                if (array_key_exists($tipo, $valores)) {
                    // La API manda null cuando fueron cero
                    $datos[$columna] = $valores[$tipo] ?? ($columna === 'xg' ? null : 0);
                }
            }

            $partido->stats()->updateOrCreate(['team_id' => $equipo->id], $datos);
        }
    }

    public function lesionados(Season $temporada, array $respuesta): void
    {
        $partidos = $temporada->fixtures()->whereNotNull('api_football_id')->pluck('id', 'api_football_id');
        Injury::whereIn('fixture_id', $partidos->values())->delete();

        foreach ($respuesta['response'] ?? [] as $x) {
            $partido = $partidos[$x['fixture']['id']] ?? null;

            if ($partido && ($x['player']['id'] ?? null)) {
                Injury::updateOrCreate(['fixture_id' => $partido, 'player_id' => $x['player']['id']], [
                    'team_id' => $this->equipo($x['team'], null)->id,
                    'player_name' => $x['player']['name'],
                    'type' => $x['player']['type'] ?? null,
                    'reason' => $x['player']['reason'] ?? null,
                ]);
            }
        }
    }

    private function equipo(array $dato, ?string $pais): Team
    {
        return $this->equivalencias->equipo('api_football', (string) $dato['id'], $dato['name'], $pais);
    }
}
