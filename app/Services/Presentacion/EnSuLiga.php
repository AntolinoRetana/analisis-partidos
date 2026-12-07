<?php

namespace App\Services\Presentacion;

use App\Futbol\Cruzado\FuerzaEnSuLiga;
use App\Models\Fixture;
use App\Models\Season;
use Illuminate\Support\Collection;

// "En su liga" (partidos de copa): cómo juega cada equipo en su propia liga, temporada actual, antes de este partido.
// El local con sus partidos en casa y la visita con los de fuera (y "todos"), al lado del promedio de su liga.
// Solo presentación: lee fixtures y fixture_stats; la liga sale con la misma regla del modelo cruzado, sin calcular fuerzas.
final class EnSuLiga
{
    // dato => [nombre en pantalla, columnas de fixture_stats que se suman]; goles sale del marcador
    public const DATOS = [
        'goles' => ['Goles', null],
        'corners' => ['Córners', ['corners']],
        'remates' => ['Remates', ['shots']],
        'remates_a_puerta' => ['Al arco', ['shots_on_target']],
        'tarjetas' => ['Tarjetas', ['yellow_cards', 'red_cards']],
    ];

    // Los que se juegan de verdad (sin los ganados en la mesa)
    private const JUGADOS = ['FT', 'AET', 'PEN'];

    public function __construct(private FuerzaEnSuLiga $fuerza) {}

    /**
     * ['local' => equipo o null, 'visita' => equipo o null, 'distintas' => bool]. Cada equipo:
     * ['liga' => nombre, 'liga_id' => , 'principal' => 'casa'|'fuera', 'vistas' => ['casa'|'fuera'|'todos' => vista]].
     * Vista: ['partidos' => N, 'datos' => [dato => ['favor', 'contra', 'partidos'] o null],
     * 'liga' => [dato => ['favor', 'contra'] o null]]. null = el equipo no tiene liga con datos.
     */
    public function de(Fixture $partido): array
    {
        $local = $this->equipo($partido->home_team_id, $partido, 'casa');
        $visita = $this->equipo($partido->away_team_id, $partido, 'fuera');

        return [
            'local' => $local,
            'visita' => $visita,
            'distintas' => $local && $visita && $local['liga_id'] !== $visita['liga_id'],
        ];
    }

    private function equipo(int $equipo, Fixture $partido, string $principal): ?array
    {
        $liga = $this->fuerza->ligaDe($equipo, $partido->kickoff_at->getTimestamp());
        $temporada = $liga ? Season::with('competition')->where(['competition_id' => $liga[0], 'year' => $liga[1]])->first() : null;

        if (! $temporada) {
            return null;
        }

        // Partidos de su liga en esa temporada, jugados antes de este partido
        $antes = Fixture::with('stats')->where('season_id', $temporada->id)->whereIn('status', self::JUGADOS)
            ->whereNotNull('home_goals')->whereNotNull('away_goals')
            ->where('kickoff_at', '<', $partido->kickoff_at)->get();
        $suyos = $antes->filter(fn (Fixture $f) => in_array($equipo, [$f->home_team_id, $f->away_team_id], true));

        return [
            'liga' => $temporada->competition->name,
            'liga_id' => $temporada->competition_id,
            'principal' => $principal,
            'vistas' => [
                'casa' => $this->vista($suyos->where('home_team_id', $equipo), $equipo, $antes, 'casa'),
                'fuera' => $this->vista($suyos->where('away_team_id', $equipo), $equipo, $antes, 'fuera'),
                'todos' => $this->vista($suyos, $equipo, $antes, 'todos'),
            ],
        ];
    }

    private function vista(Collection $partidos, int $equipo, Collection $liga, string $donde): array
    {
        $datos = $promedios = [];

        foreach (self::DATOS as $dato => [, $columnas]) {
            $datos[$dato] = self::promedio($partidos->map(fn (Fixture $f) => CasaYFuera::numeros($f, $equipo, $columnas)));
            // La liga: los locales en casa, las visitas fuera o cada equipo en todos sus partidos
            $promedios[$dato] = self::promedio($liga->flatMap(fn (Fixture $f) => array_filter([
                $donde !== 'fuera' ? CasaYFuera::numeros($f, $f->home_team_id, $columnas) : null,
                $donde !== 'casa' ? CasaYFuera::numeros($f, $f->away_team_id, $columnas) : null,
            ])));
        }

        return ['partidos' => $partidos->count(), 'datos' => $datos, 'liga' => $promedios];
    }

    // ['favor' => , 'contra' => , 'partidos' => ] con 1 decimal, o null sin ningún partido con el dato
    private static function promedio(Collection $valores): ?array
    {
        $valores = $valores->filter()->values();

        return $valores->isEmpty() ? null : [
            'favor' => round($valores->avg('favor'), 1),
            'contra' => round($valores->avg('contra'), 1),
            'partidos' => $valores->count(),
        ];
    }
}
