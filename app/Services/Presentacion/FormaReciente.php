<?php

namespace App\Services\Presentacion;

use App\Models\Fixture;
use App\Models\Team;
use Illuminate\Support\Carbon;

// "Forma reciente" de los partidos de copa de un día (reporte:forma): de cada equipo, sus últimos 5 de liga (como
// "Cómo llegan") y sus últimos 5 en esta copa (como "En esta Champions"), con el promedio de cada tabla.
// Solo presentación: lee partidos jugados; sin cuotas, probabilidades ni niveles.
final class FormaReciente
{
    // dato => nombre en pantalla (los de NumerosDelPartido, sin las faltas)
    public const DATOS = ['Córners' => 'corners', 'Tarjetas' => 'tarjetas', 'Remates' => 'remates', 'Al arco' => 'remates_a_puerta'];

    private const CUANTOS = 5;

    public function __construct(private FormaDelEquipo $forma, private EnEstaCopa $copa) {}

    // Partidos de copa del día (fecha en hora de El Salvador), por hora de inicio
    public function partidosDelDia(string $fecha)
    {
        $inicio = Carbon::parse($fecha, config('app.display_timezone'))->startOfDay();

        return Fixture::with('homeTeam', 'awayTeam', 'season.competition')
            ->whereHas('season.competition', fn ($c) => $c->where('type', 'copa'))
            ->where('kickoff_at', '>=', $inicio->copy()->utc())->where('kickoff_at', '<', $inicio->copy()->addDay()->utc())
            ->orderBy('kickoff_at')->orderBy('id')->get();
    }

    /**
     * ['copa' => nombre corto, 'local' => equipo, 'visita' => equipo]. Equipo: ['nombre',
     * 'liga' => ['partidos' => filas, 'promedio' => [nombre => ['favor', 'contra'] o null], 'solo_marcador' => bool],
     * 'copa' => ['partidos' => filas, 'promedio' => ['Goles' => ['favor', 'contra']] o null]].
     */
    public function de(Fixture $partido): array
    {
        $copa = $this->copa->de($partido);

        return [
            'copa' => config('presentacion.calendario.nombres_cortos')[$partido->season->competition->name] ?? $partido->season->competition->name,
            'local' => $this->equipo($partido->homeTeam, $partido, $copa['local']),
            'visita' => $this->equipo($partido->awayTeam, $partido, $copa['visita']),
        ];
    }

    private function equipo(Team $equipo, Fixture $partido, array $enCopa): array
    {
        $liga = collect($this->forma->ultimos($equipo, $partido->kickoff_at, self::CUANTOS, 'liga'))->map(fn (array $x) => [
            'fecha' => $x['fecha'],
            'rival' => $x['rival'],
            'donde' => $x['casa'] ? 'casa' : 'fuera',
            'marcador' => $x['marcador'],
            'goles' => array_map('intval', explode('-', $x['marcador'])),
            'competicion' => $x['competicion'],
            // Las ligas de los CSV "new/" solo traen el marcador
            'solo_marcador' => str_starts_with((string) $x['season']->competition->csv_code, 'new/'),
            'numeros' => collect($x['numeros'])->keyBy('nombre')->only(array_keys(self::DATOS))->all(),
        ]);
        $copa = collect($enCopa['partidos'])->take(self::CUANTOS);

        return [
            'nombre' => $equipo->name,
            'liga' => [
                'partidos' => $liga->all(),
                'promedio' => $liga->isEmpty() ? null : [
                    'Goles' => self::promedio($liga->map(fn ($x) => ['favor' => $x['goles'][0], 'contra' => $x['goles'][1]])),
                    ...collect(self::DATOS)->mapWithKeys(fn ($d, $nombre) => [$nombre => self::promedio($liga->map(fn ($x) => $x['numeros'][$nombre] ?? null))])->all(),
                ],
                'solo_marcador' => $liga->isNotEmpty() && $liga->every(fn ($x) => $x['solo_marcador']),
            ],
            'copa' => [
                'partidos' => $copa->all(),
                'promedio' => $copa->isEmpty() ? null : ['Goles' => self::promedio($copa)],
            ],
        ];
    }

    // ['favor', 'contra'] con 1 decimal, solo de los partidos con el dato; null si ninguno lo tiene
    private static function promedio($filas): ?array
    {
        $filas = $filas->filter()->values();

        return $filas->isEmpty() ? null : ['favor' => round($filas->avg('favor'), 1), 'contra' => round($filas->avg('contra'), 1), 'partidos' => $filas->count()];
    }
}
