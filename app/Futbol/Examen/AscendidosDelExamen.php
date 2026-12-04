<?php

namespace App\Futbol\Examen;

use App\Futbol\Cruzado\FactoresCruzados;
use App\Futbol\Cruzado\FactoresDelEstudio;
use App\Futbol\Cruzado\FuerzaEnSuLiga;
use App\Futbol\Fuerza\AjusteDeFuerzas;
use App\Futbol\Fuerza\HistorialDeLiga;
use App\Futbol\Fuerza\Parametros;
use App\Futbol\Fuerza\PartidoJugado;
use App\Models\Competition;
use App\Models\Fixture;
use Closure;
use Illuminate\Support\Collection;

// Fase 4, paso 9: equipos recién ascendidos, medido como variante (el modelo oficial no cambia).
//  - Oficial: el ascendido arranca 0.2 por debajo del promedio en ataque y defensa (modelo.parametros.ascendido).
//  - Variante: arranca con su fuerza en la división de abajo, convertida con el tipo de cambio del modelo cruzado
//    (factores congelados del estudio): peso × fuerza abajo + (factor de abajo − factor de la liga).
// En los dos, el equipo se acerca a ese punto con los mismos partidos imaginarios y luego mandan sus partidos.
// Solo goles. Recorre la liga día a día como el MotorDelExamen (cada partido solo con partidos anteriores).
final class AscendidosDelExamen
{
    private const DIA = 86400;

    public function __construct(
        private AjusteDeFuerzas $ajuste,
        private HistorialDeLiga $historial,
        private FuerzaEnSuLiga $enSuLiga,
        private FactoresDelEstudio $estudio,
    ) {}

    // Ligas cuya división de abajo tenemos (mismo país, código del CSV con el número siguiente: E0 → E1, SP1 → SP2):
    // [liga, división de abajo]
    public static function ligas(): Collection
    {
        $conCsv = Competition::where('type', 'liga')->whereNotNull('csv_code')->orderBy('id')->get();

        return $conCsv->map(function (Competition $liga) use ($conCsv) {
            $division = self::division($liga->csv_code);
            $abajo = $division ? $conCsv->first(fn (Competition $c) => self::division($c->csv_code) === [$division[0], $division[1] + 1]) : null;

            return $abajo ? [$liga, $abajo] : null;
        })->filter()->values();
    }

    // 'SP1' → ['SP', 1]; null si el código no lleva división ('new/MEX')
    public static function division(string $codigo): ?array
    {
        return preg_match('/^([A-Z]+)(\d)$/', $codigo, $m) ? [$m[1], (int) $m[2]] : null;
    }

    // Recorre las temporadas $anios de la liga. $equipo recibe cada equipo nuevo; $fila, cada partido.
    public function liga(Competition $liga, Competition $abajo, array $anios, Closure $equipo, Closure $fila): int
    {
        ModeloCongelado::revisar();
        $factores = $this->estudio->factores();
        $todos = $this->historial->partidos($liga, now()->addYear());
        $fixtures = Fixture::query()->with('season')
            ->whereHas('season', fn ($q) => $q->where('competition_id', $liga->id)->whereIn('year', $anios))
            ->get()->keyBy(fn (Fixture $f) => self::clave($f->kickoff_at->getTimestamp(), $f->home_team_id, $f->away_team_id));

        $ascendidos = $centros = $origenes = [];

        foreach ($anios as $anio) {
            $ascendidos[$anio] = HistorialDeLiga::ascendidos($this->historial->equipos($liga, $anio), $this->historial->equipos($liga, $anio - 1));
            [$centros[$anio], $origenes[$anio]] = $this->nuevos($liga, $abajo, $anio, $ascendidos[$anio], $todos, $factores, $equipo);
        }

        // Partido número N de cada equipo en su temporada, y los partidos de cada día
        $jornadas = $cuenta = $dias = [];

        foreach ($todos as $x) {
            foreach ([$x->local, $x->visita] as $e) {
                $jornadas[self::clave($x->fecha, $x->local, $x->visita)][] = $cuenta[$x->temporada][$e] = ($cuenta[$x->temporada][$e] ?? 0) + 1;
            }

            if (in_array($x->temporada, $anios, true) && isset($fixtures[self::clave($x->fecha, $x->local, $x->visita)])) {
                $dias[intdiv($x->fecha, self::DIA)][] = $x;
            }
        }

        $periodos = [];

        foreach (config('examenes.periodos') as $periodo => $delPeriodo) {
            foreach ($delPeriodo as $anio) {
                $periodos[$anio] = $periodo;
            }
        }

        $p = Parametros::desdeConfig();
        $previas = [];
        $hechos = 0;

        foreach ($dias as $dia => $delDia) {
            $corte = $dia * self::DIA;
            $antes = array_values(array_filter($todos, fn (PartidoJugado $x) => $x->fecha < $corte));
            $delDiaFuerzas = [];

            foreach ($delDia as $x) {
                $anio = $x->temporada;

                foreach (['oficial' => [], 'variante' => $centros[$anio]] as $cual => $suyos) {
                    $delDiaFuerzas[$cual] ??= $previas["{$cual}|{$anio}"] =
                        $this->ajuste->ajustar($antes, $corte, $p, $ascendidos[$anio], $previas["{$cual}|{$anio}"] ?? null, 'goles', $suyos);
                }

                [$ol, $ov] = $delDiaFuerzas['oficial']->golesEsperados($x->local, $x->visita);
                [$vl, $vv] = $delDiaFuerzas['variante']->golesEsperados($x->local, $x->visita);
                [$jl, $jv] = $jornadas[self::clave($x->fecha, $x->local, $x->visita)];

                $fila([
                    'fixture_id' => $fixtures[self::clave($x->fecha, $x->local, $x->visita)]->id,
                    'competition_id' => $liga->id,
                    'periodo' => $periodos[$anio] ?? 'otro',
                    'temporada' => $anio,
                    'jornada_local' => $jl,
                    'jornada_visita' => $jv,
                    'origen_local' => $origenes[$anio][$x->local] ?? null,
                    'origen_visita' => $origenes[$anio][$x->visita] ?? null,
                    'oficial_local' => $ol,
                    'oficial_visita' => $ov,
                    'variante_local' => $vl,
                    'variante_visita' => $vv,
                    'goles_local' => $x->golesLocal,
                    'goles_visita' => $x->golesVisita,
                ]);
                $hechos++;
            }
        }

        return $hechos;
    }

    // De dónde viene cada equipo nuevo y, si viene de la división de abajo, su punto de partida convertido.
    // Su fuerza abajo se mide al inicio del día de su primer partido en la liga (antes, su último partido de liga
    // fue en la división de abajo). Devuelve [[equipo => [ataque, defensa]], [equipo => origen]].
    private function nuevos(Competition $liga, Competition $abajo, int $anio, array $nuevos, array $todos, FactoresCruzados $f, Closure $equipo): array
    {
        $centros = $origenes = [];
        $division = self::division($liga->csv_code);
        // Cuánto más fuerte es la liga que la de abajo (positivo: la liga es más fuerte)
        $cambio = $f->fuerzaDeLiga($liga->id) - $f->fuerzaDeLiga($abajo->id);

        foreach ($nuevos as $e) {
            $primero = collect($todos)->first(fn (PartidoJugado $x) => $x->temporada === $anio && in_array($e, [$x->local, $x->visita], true));

            if (! $primero) {
                continue;
            }

            $corte = intdiv($primero->fecha, self::DIA) * self::DIA;
            $antes = $this->enSuLiga->ligaDe($e, $corte);
            $anterior = $antes ? Competition::find($antes[0]) : null;
            $suya = $anterior?->csv_code ? self::division($anterior->csv_code) : null;
            $fila = ['competition_id' => $liga->id, 'temporada' => $anio, 'team_id' => $e, 'liga_anterior_id' => $anterior?->id,
                'ataque_anterior' => null, 'defensa_anterior' => null, 'centro_ataque' => null, 'centro_defensa' => null];

            if ($anterior?->id === $abajo->id) {
                [, $ataque, $defensa] = $this->enSuLiga->de($e, $corte);
                $centros[$e] = [$f->peso * $ataque - $cambio, $f->peso * $defensa - $cambio];
                $fila = ['origen' => 'abajo', 'ataque_anterior' => $ataque, 'defensa_anterior' => $defensa,
                    'centro_ataque' => $centros[$e][0], 'centro_defensa' => $centros[$e][1]] + $fila;
            } elseif ($suya && $division && $suya[0] === $division[0] && $suya[1] < $division[1]) {
                $fila = ['origen' => 'arriba'] + $fila;
            } else {
                $fila = ['origen' => $anterior ? 'otra' : 'sin_datos'] + $fila;
            }

            $origenes[$e] = $fila['origen'];
            $equipo($fila);
        }

        return [$centros, $origenes];
    }

    private static function clave(int $fecha, int $local, int $visita): string
    {
        return "{$fecha}|{$local}|{$visita}";
    }
}
