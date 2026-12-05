<?php

namespace App\Services\Presentacion;

use App\Futbol\Tabla\TablaDeLiga;
use App\Models\Competition;
use App\Models\Fixture;
use Illuminate\Support\Carbon;

// Qué tan fuerte era cada rival de "Cómo llegan": su puesto en la tabla de su liga justo antes de ese partido
// (TablaDeLiga, con nuestros resultados). Tercio de arriba = F, del medio = M, de abajo = D. Solo presentación.
final class FuerzaDelRival
{
    private const SIN_TABLA = ['letra' => null, 'puesto' => null, 'de' => null];

    public function __construct(private TablaDeLiga $tabla) {}

    // Agrega 'fuerza' a cada partido de FormaDelEquipo::ultimos: ['letra' => 'F'|'M'|'D'|null, 'puesto' => , 'de' => ].
    // $porEquipo: ['local' => partidos, 'visita' => partidos]. Cada liga se lee una sola vez para todas sus fechas.
    public function agregar(array $porEquipo): array
    {
        $ligas = [];
        $pedidos = [];

        foreach ($porEquipo as $lado => $partidos) {
            foreach ($partidos as $i => $x) {
                if ($liga = $this->ligaDelRival($x['rival_id'], $x['inicio'], $x['season'])) {
                    $clave = "{$liga[0]->id}|{$liga[1]}";
                    $ligas[$clave] = $liga;
                    $pedidos[$clave][] = [$lado, $i];
                }
            }
        }

        $fuerzas = [];

        foreach ($pedidos as $clave => $lista) {
            [$competicion, $temporada] = $ligas[$clave];
            $tablas = $this->tabla->enFechas($competicion, $temporada, array_map(fn ($li) => $porEquipo[$li[0]][$li[1]]['inicio'], $lista));

            foreach ($lista as $k => [$lado, $i]) {
                $fuerzas[$lado][$i] = self::medir($tablas[$k], $porEquipo[$lado][$i]['rival_id']);
            }
        }

        foreach ($porEquipo as $lado => $partidos) {
            foreach ($partidos as $i => $x) {
                $porEquipo[$lado][$i]['fuerza'] = $fuerzas[$lado][$i] ?? self::SIN_TABLA;
            }
        }

        return $porEquipo;
    }

    // Un solo rival en una fecha (para revisar o probar)
    public function de(int $rival, Carbon $inicio, $season): array
    {
        $x = ['rival_id' => $rival, 'inicio' => $inicio, 'season' => $season];

        return $this->agregar(['x' => [$x]])['x'][0]['fuerza'];
    }

    private static function medir(array $tabla, int $rival): array
    {
        $fila = collect($tabla)->firstWhere('equipo', $rival);
        $n = count($tabla);

        // Primeras jornadas: con pocos partidos el puesto todavía no dice nada
        if (! $fila || $n < 3 || $fila['pj'] < config('presentacion.fuerza_del_rival.partidos_minimo')) {
            return self::SIN_TABLA;
        }

        return ['letra' => self::letra($fila['puesto'], $n), 'puesto' => $fila['puesto'], 'de' => $n];
    }

    // Tercio de arriba F, del medio M, de abajo D (con 20: 1-6 F, 7-13 M, 14-20 D)
    public static function letra(int $puesto, int $equipos): string
    {
        return match (true) {
            3 * $puesto <= $equipos => 'F',
            3 * $puesto > 2 * $equipos => 'D',
            default => 'M',
        };
    }

    // [liga, temporada] del rival: la del partido si fue de liga; si no (copa u otra liga), la liga que jugaba el
    // rival en esa fecha (su último partido de liga antes, si no pasó demasiado tiempo)
    private function ligaDelRival(int $rival, Carbon $inicio, $season): ?array
    {
        $competicion = $season->competition;

        if ($competicion->type === 'liga') {
            return [$competicion, $season->year];
        }

        $ultimo = Fixture::query()
            ->join('seasons', 'seasons.id', '=', 'fixtures.season_id')
            ->join('competitions', 'competitions.id', '=', 'seasons.competition_id')
            ->where('competitions.type', 'liga')
            ->where(fn ($q) => $q->where('fixtures.home_team_id', $rival)->orWhere('fixtures.away_team_id', $rival))
            ->where('fixtures.kickoff_at', '<', $inicio)
            ->whereIn('fixtures.status', Fixture::TERMINADO)
            ->orderByDesc('fixtures.kickoff_at')
            ->first(['fixtures.kickoff_at', 'seasons.year', 'seasons.competition_id']);

        if (! $ultimo || $ultimo->kickoff_at->diffInDays($inicio) > config('presentacion.fuerza_del_rival.dias_sin_liga')) {
            return null;
        }

        return [Competition::find($ultimo->competition_id), (int) $ultimo->year];
    }
}
