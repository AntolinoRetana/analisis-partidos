<?php

namespace App\Services\Presentacion;

use App\Models\Fixture;
use App\Models\Team;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

// "Esta temporada · local en casa vs visita fuera": promedios a favor y en contra de los partidos de liga de la
// temporada actual jugados antes de este partido. Solo presentación: lee fixtures y fixture_stats, no calcula nada del modelo.
final class CasaYFuera
{
    // dato => [nombre en pantalla, columnas de fixture_stats que se suman]; goles sale del marcador
    public const DATOS = [
        'goles' => ['Goles', null],
        'remates' => ['Remates', ['shots']],
        'remates_a_puerta' => ['Al arco', ['shots_on_target']],
        'corners' => ['Córners', ['corners']],
        // Tarjetas = amarillas + rojas, como en el modelo
        'tarjetas' => ['Tarjetas', ['yellow_cards', 'red_cards']],
        'faltas' => ['Faltas', ['fouls']],
    ];

    // ['local' => resumen del local en casa, 'visita' => resumen de la visita fuera]
    public static function de(Fixture $partido): array
    {
        return [
            'local' => self::resumen($partido->homeTeam, true, $partido->kickoff_at),
            'visita' => self::resumen($partido->awayTeam, false, $partido->kickoff_at),
        ];
    }

    // ['partidos' => N, 'pocos' => bool, 'datos' => [dato => ['favor' => , 'contra' => , 'partidos' => M] o null]]
    public static function resumen(Team $equipo, bool $enCasa, Carbon $antes): array
    {
        $lado = $enCasa ? 'home_team_id' : 'away_team_id';
        $partidos = Fixture::with('stats')
            ->where($lado, $equipo->id)
            ->whereHas('season', fn ($q) => $q->where('current', true)->whereHas('competition', fn ($c) => $c->where('type', 'liga')))
            ->where('kickoff_at', '<', $antes)
            ->whereNotNull('home_goals')->whereNotNull('away_goals')
            ->get();

        $datos = [];

        foreach (self::DATOS as $dato => [, $columnas]) {
            $valores = $partidos->map(fn (Fixture $f) => self::numeros($f, $equipo->id, $columnas))->filter()->values();
            $datos[$dato] = $valores->isEmpty() ? null : [
                'favor' => round($valores->avg('favor'), 1),
                'contra' => round($valores->avg('contra'), 1),
                'partidos' => $valores->count(),
            ];
        }

        return [
            'partidos' => $partidos->count(),
            'pocos' => $partidos->count() < config('presentacion.casa_y_fuera.partidos_minimo'),
            'datos' => $datos,
        ];
    }

    // ['favor' => , 'contra' => ] del equipo en ese partido, o null si falta algún dato
    private static function numeros(Fixture $f, int $equipo, ?array $columnas): ?array
    {
        $rival = $f->home_team_id === $equipo ? $f->away_team_id : $f->home_team_id;

        if ($columnas === null) {
            $local = $f->home_team_id === $equipo;

            return ['favor' => $local ? $f->home_goals : $f->away_goals, 'contra' => $local ? $f->away_goals : $f->home_goals];
        }

        $favor = self::suma($f->stats, $equipo, $columnas);
        $contra = self::suma($f->stats, $rival, $columnas);

        return $favor === null || $contra === null ? null : ['favor' => $favor, 'contra' => $contra];
    }

    private static function suma(Collection $stats, int $equipo, array $columnas): ?int
    {
        $fila = $stats->firstWhere('team_id', $equipo);
        $suma = 0;

        foreach ($columnas as $columna) {
            if ($fila?->{$columna} === null) {
                return null;
            }
            $suma += (int) $fila->{$columna};
        }

        return $suma;
    }
}
