<?php

namespace App\Futbol\Examen;

use App\Futbol\Confianza\EscalaDeConfianza;
use App\Futbol\Confianza\Nivel;
use App\Futbol\Patrones\DetectorDePatrones;
use App\Futbol\Patrones\HistorialDePatrones;
use App\Models\Fixture;
use Closure;
use Illuminate\Support\Facades\DB;

// Fase 4, paso 7: las señales de patrones en estudio y exámenes. Solo mide: no cambia el modelo ni la escala.
// El motor guardó el nivel oficial (A, sin señales) y el nivel con señales (B). Aquí se recuentan las lecturas de
// cada opción de 55 % o más (con la misma muestra y el mismo corte que el motor) para saber por qué cambió.
final class SenalesDelExamen
{
    private const DIA = 86400;

    public const CLAVES = ['temporada_local', 'temporada_visita', 'ultimos_local', 'ultimos_visita', 'h2h'];

    private const LETRAS = ['favor' => 'F', 'contra' => 'C', 'neutral' => 'N'];

    // Opciones con nivel por probabilidad (por debajo, la escala no lee señales)
    public const CON_NIVEL = 'probabilidad >= 0.55';

    // Cuenta las señales de los partidos que faltan (o de todos, con $desdeCero). Si se cortó (por ejemplo, se apagó
    // la laptop), sigue donde quedó: un partido con menos filas que opciones se vuelve a contar.
    // $avance(hechos, total) cada bloque. Devuelve [opciones contadas ahora, de ellas cuántas coinciden].
    public function recontar(bool $desdeCero = false, ?Closure $avance = null): array
    {
        if ($desdeCero) {
            DB::table('examen_senales')->delete();
        }

        $escala = new EscalaDeConfianza(['senales_bajan' => true] + config('confianza'));
        $partidos = $this->faltan();
        $opciones = $coinciden = 0;

        foreach ($partidos->chunk(500) as $i => $bloque) {
            // Un historial nuevo por bloque, para no juntar memoria
            $historial = app(HistorialDePatrones::class);
            $filas = [];
            $porPartido = DB::table('examen_opciones')->where('variante', 'oficial')->whereRaw(self::CON_NIVEL)
                ->whereIn('fixture_id', $bloque)->get()->groupBy('fixture_id');

            foreach (Fixture::whereIn('id', $bloque)->get() as $fixture) {
                $corte = intdiv($fixture->kickoff_at->getTimestamp(), self::DIA) * self::DIA;
                $detector = DetectorDePatrones::desdeConfig($historial->muestra($fixture, $corte));

                foreach ($porPartido[$fixture->id] as $o) {
                    $fila = $this->leer($escala, $detector, $o);
                    $filas[] = $fila;
                    $coinciden += $fila['coincide'] ? 1 : 0;
                }
            }

            // Cada bloque entero o nada: un corte no deja partidos a medias
            DB::transaction(function () use ($bloque, $filas) {
                DB::table('examen_senales')->whereIn('fixture_id', $bloque)->delete();

                foreach (array_chunk($filas, 1000) as $parte) {
                    DB::table('examen_senales')->insert($parte);
                }
            });

            $opciones += count($filas);

            if ($avance) {
                $avance(min(($i + 1) * 500, $partidos->count()), $partidos->count());
            }
        }

        return [$opciones, $coinciden];
    }

    // Partidos con opciones de 55 % o más que no tienen todas sus señales contadas
    public function faltan()
    {
        $contadas = DB::table('examen_senales')->selectRaw('fixture_id, COUNT(*) AS n')->groupBy('fixture_id')->pluck('n', 'fixture_id');

        return DB::table('examen_opciones')->where('variante', 'oficial')->whereRaw(self::CON_NIVEL)
            ->selectRaw('fixture_id, COUNT(*) AS n')->groupBy('fixture_id')->orderBy('fixture_id')->get()
            ->filter(fn ($f) => (int) ($contadas[$f->fixture_id] ?? 0) !== (int) $f->n)->pluck('fixture_id')->values();
    }

    private function leer(EscalaDeConfianza $escala, DetectorDePatrones $detector, object $o): array
    {
        $leidas = $escala->evaluar((float) $o->probabilidad, $detector->senales($o->mercado, $o->opcion))['senales'] ?? [];
        $lecturas = array_column($leidas, 2);
        $senal = EscalaDeConfianza::porSenales($lecturas);
        $conSenales = Nivel::from($o->nivel)->menor($senal);
        $veces = array_count_values(array_filter($lecturas)) + ['favor' => 0, 'contra' => 0];

        return [
            'examen_opcion_id' => $o->id,
            'fixture_id' => $o->fixture_id,
            'lecturas' => implode('', array_map(fn ($c) => self::LETRAS[$leidas[$c][2] ?? ''] ?? '-', self::CLAVES)),
            'favor' => $veces['favor'],
            'contra' => $veces['contra'],
            'nivel_senal' => $senal->value,
            'coincide' => $conSenales->value === $o->nivel_senales,
        ];
    }

    // ¿Saber el nivel mejora el pronóstico? Como en la Fase 3 (confianza:control): cada probabilidad se corrige con lo
    // que se desvió su casilla (tipo de mercado, banda y nivel) en los datos de aprender, y se mide el Brier en los de
    // probar. Exámenes: se aprende con todo el estudio. Estudio: se aprende con la mitad de los partidos y se prueba con
    // la otra (y al revés). Solo opciones de 55 % o más (por debajo A y B son iguales).
    // Devuelve una fila por partido probado: [n, sin nivel, A, B] (sumas de errores al cuadrado).
    public function brierConNivel(string $periodo): array
    {
        $pliegues = $periodo === 'estudio'
            ? [['periodo = \'estudio\' AND fixture_id % 2 = 0', 'periodo = \'estudio\' AND fixture_id % 2 = 1'],
                ['periodo = \'estudio\' AND fixture_id % 2 = 1', 'periodo = \'estudio\' AND fixture_id % 2 = 0']]
            : [['periodo = \'estudio\'', 'periodo = '.DB::getPdo()->quote($periodo)]];
        $filas = [];

        foreach ($pliegues as [$aprender, $probar]) {
            foreach ($this->corregidas($aprender, $probar) as $f) {
                $filas[] = array_map('floatval', (array) $f);
            }
        }

        return $filas;
    }

    private function corregidas(string $aprender, string $probar): array
    {
        $tipo = MedidasDelExamen::TIPO;
        $banda = 'CASE WHEN probabilidad < 0.65 THEN 0 WHEN probabilidad < 0.75 THEN 1 WHEN probabilidad < 0.85 THEN 2 ELSE 3 END';
        $paso = 'CASE WHEN paso THEN 1.0 ELSE 0.0 END';
        $error = fn ($c) => "(CASE WHEN o.p + {$c} > 1 THEN 1.0 WHEN o.p + {$c} < 0 THEN 0.0 ELSE o.p + {$c} END - o.paso)";

        return DB::select("
            WITH o AS (
                SELECT fixture_id, {$tipo} AS tipo, {$banda} AS banda, nivel, nivel_senales, probabilidad AS p, {$paso} AS paso,
                    CASE WHEN {$aprender} THEN 1 ELSE 0 END AS aprende, CASE WHEN {$probar} THEN 1 ELSE 0 END AS prueba
                FROM examen_opciones
                WHERE variante = 'oficial' AND paso IS NOT NULL AND ".self::CON_NIVEL." AND (({$aprender}) OR ({$probar}))
            ),
            c0 AS (SELECT tipo, banda, AVG(paso - p) AS c FROM o WHERE aprende = 1 GROUP BY tipo, banda),
            ca AS (SELECT tipo, banda, nivel, AVG(paso - p) AS c FROM o WHERE aprende = 1 GROUP BY tipo, banda, nivel),
            cb AS (SELECT tipo, banda, nivel_senales, AVG(paso - p) AS c FROM o WHERE aprende = 1 GROUP BY tipo, banda, nivel_senales),
            e AS (
                SELECT o.fixture_id, o.p, o.paso,
                    COALESCE(c0.c, 0) AS k0,
                    COALESCE(ca.c, c0.c, 0) AS ka,
                    COALESCE(cb.c, c0.c, 0) AS kb
                FROM o
                LEFT JOIN c0 ON c0.tipo = o.tipo AND c0.banda = o.banda
                LEFT JOIN ca ON ca.tipo = o.tipo AND ca.banda = o.banda AND ca.nivel = o.nivel
                LEFT JOIN cb ON cb.tipo = o.tipo AND cb.banda = o.banda AND cb.nivel_senales = o.nivel_senales
                WHERE o.prueba = 1
            )
            SELECT fixture_id, COUNT(*) AS n,
                SUM({$error('o.k0')} * {$error('o.k0')}) AS s0,
                SUM({$error('o.ka')} * {$error('o.ka')}) AS sa,
                SUM({$error('o.kb')} * {$error('o.kb')}) AS sb
            FROM e AS o
            GROUP BY fixture_id");
    }

    // [media por opción, error estándar] de un valor sumado por partido: $filas con 'n' y la suma
    public static function porOpcion(array $filas, Closure $suma): array
    {
        $n = array_sum(array_column($filas, 'n'));
        $k = count($filas);

        if ($n == 0) {
            return [NAN, NAN];
        }

        $media = array_sum(array_map($suma, $filas)) / $n;
        $v = array_sum(array_map(fn ($f) => ($suma($f) - $media * $f['n']) ** 2, $filas));

        return [$media, $k > 1 ? sqrt($k / ($k - 1) * $v) / $n : NAN];
    }
}
