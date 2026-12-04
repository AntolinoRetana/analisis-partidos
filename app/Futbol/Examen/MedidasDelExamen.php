<?php

namespace App\Futbol\Examen;

use Illuminate\Support\Facades\DB;

// Fase 4, paso 3: acierto, Brier y "dijo contra pasó" de lo guardado en examen_opciones (modelo oficial).
// El margen de error es de 2 errores estándar agrupando por partido: las opciones de un mismo partido se mueven
// juntas (si hay muchos goles, pasan a la vez "más de 1.5" y "ambos marcan").
// No lee cuotas.
final class MedidasDelExamen
{
    // Tipos de mercado, igual que TiposDeMercado de la presentación (lo revisa una prueba)
    public const TIPO = "CASE
        WHEN mercado = '1x2' THEN 'ganador'
        WHEN mercado = 'doble_oportunidad' THEN 'doble'
        WHEN mercado = 'goles' THEN 'goles'
        WHEN mercado = 'ambos_marcan' THEN 'ambos'
        WHEN mercado IN ('goles_local', 'goles_visita') THEN 'por_equipo'
        WHEN mercado LIKE 'remates%' THEN 'remates'
        WHEN mercado LIKE 'corners_%' THEN 'corners'
        WHEN mercado LIKE 'tarjetas_%' THEN 'tarjetas'
        ELSE 'otro' END";

    // Franjas de probabilidad de las opciones con nivel (55 % o más)
    public const FRANJA = "CASE
        WHEN probabilidad < 0.55 THEN 'menos de 55'
        WHEN probabilidad < 0.65 THEN '55-65'
        WHEN probabilidad < 0.75 THEN '65-75'
        WHEN probabilidad < 0.85 THEN '75-85'
        ELSE '85 o más' END";

    // Lado de cada opción dentro de su tipo (sí/no, más/menos, local/visita...), para que no se escondan sesgos de un
    // lado. Junta las líneas: "córners local más" reúne más de 3.5, 4.5 y 5.5.
    public const LADO = "CASE WHEN mercado LIKE 'remates_a_puerta%' THEN 'a puerta ' ELSE '' END ||
        CASE WHEN mercado LIKE '%quien_mas' THEN 'quién más ' || opcion
            WHEN mercado IN ('1x2', 'doble_oportunidad', 'ambos_marcan', 'tarjetas_ambos') THEN opcion
            ELSE CASE WHEN mercado LIKE '%_local' THEN 'local ' WHEN mercado LIKE '%_visita' THEN 'visita ' ELSE 'total ' END
                || CASE WHEN opcion LIKE 'mas_%' THEN 'más' WHEN opcion LIKE 'menos_%' THEN 'menos' ELSE opcion END
        END";

    private const PASO = 'CASE WHEN paso THEN 1.0 ELSE 0.0 END';

    // Medidas de un conjunto de opciones, separadas por $columnas (expresiones SQL con su nombre).
    // $condicion: SQL extra (por ejemplo, solo 55 % o más).
    // Devuelve filas con las columnas pedidas más: partidos, opciones, brier, brier_se, dijo, paso, diferencia
    // (pasó − dijo), diferencia_se.
    public function medir(array $columnas, string $condicion = '1 = 1', string $variante = 'oficial'): array
    {
        self::revisarNombres($columnas);
        $claves = array_keys($columnas);
        $seleccion = implode(', ', array_map(fn ($nombre, $sql) => "{$sql} AS {$nombre}", $claves, $columnas));
        $porClave = implode(', ', $claves);
        $unir = implode(' AND ', array_map(fn ($c) => "m.{$c} = t.{$c}", $claves));
        $paso = self::PASO;

        $filas = DB::select("
            WITH m AS (
                SELECT {$seleccion}, fixture_id, COUNT(*) AS n,
                    SUM((probabilidad - {$paso}) * (probabilidad - {$paso})) AS s,
                    SUM({$paso} - probabilidad) AS d,
                    SUM(probabilidad) AS p,
                    SUM({$paso}) AS k
                FROM examen_opciones
                WHERE variante = ? AND paso IS NOT NULL AND ({$condicion})
                GROUP BY {$porClave}, fixture_id
            ),
            t AS (
                SELECT {$porClave}, SUM(s) / SUM(n) AS b, SUM(d) / SUM(n) AS e
                FROM m GROUP BY {$porClave}
            )
            SELECT ".implode(', ', array_map(fn ($c) => "m.{$c}", $claves)).",
                COUNT(*) AS partidos, SUM(m.n) AS opciones,
                SUM(m.s) / SUM(m.n) AS brier, SUM(m.p) / SUM(m.n) AS dijo, SUM(m.k) / SUM(m.n) AS paso,
                SUM((m.s - t.b * m.n) * (m.s - t.b * m.n)) AS vb,
                SUM((m.d - t.e * m.n) * (m.d - t.e * m.n)) AS vd
            FROM m JOIN t ON {$unir}
            GROUP BY ".implode(', ', array_map(fn ($c) => "m.{$c}", $claves)).'
            ORDER BY '.implode(', ', array_map(fn ($c) => "m.{$c}", $claves)), [$variante]);

        return array_map(function ($f) {
            $f = (array) $f;
            $ajuste = $f['partidos'] > 1 ? $f['partidos'] / ($f['partidos'] - 1) : 0.0;

            return $f + [
                'brier_se' => sqrt($ajuste * $f['vb']) / $f['opciones'],
                'diferencia' => $f['paso'] - $f['dijo'],
                'diferencia_se' => sqrt($ajuste * $f['vd']) / $f['opciones'],
            ];
        }, $filas);
    }

    // Fase 4, paso 4: el modelo contra "lo normal" de la liga en las mismas opciones (las que tienen lo normal).
    // mejora = Brier de lo normal − Brier del modelo (positivo: el modelo le gana). Su margen se agrupa por partido.
    // Devuelve filas con las columnas pedidas más: partidos, opciones, brier, normal_brier, mejora, mejora_se,
    // dijo, normal (lo normal promedio), paso, diferencia (pasó − dijo), diferencia_se.
    public function contraLoNormal(array $columnas, string $condicion = '1 = 1', string $variante = 'oficial'): array
    {
        self::revisarNombres($columnas);
        $claves = array_keys($columnas);
        $seleccion = implode(', ', array_map(fn ($nombre, $sql) => "{$sql} AS {$nombre}", $claves, $columnas));
        $porClave = implode(', ', $claves);
        $deM = implode(', ', array_map(fn ($c) => "m.{$c}", $claves));
        $unir = implode(' AND ', array_map(fn ($c) => "m.{$c} = t.{$c}", $claves));
        $paso = self::PASO;

        $filas = DB::select("
            WITH m AS (
                SELECT {$seleccion}, fixture_id, COUNT(*) AS n,
                    SUM((probabilidad - {$paso}) * (probabilidad - {$paso})) AS s,
                    SUM((lo_normal - {$paso}) * (lo_normal - {$paso})) - SUM((probabilidad - {$paso}) * (probabilidad - {$paso})) AS g,
                    SUM({$paso} - probabilidad) AS d,
                    SUM(probabilidad) AS p, SUM(lo_normal) AS q, SUM({$paso}) AS k
                FROM examen_opciones
                WHERE variante = ? AND paso IS NOT NULL AND lo_normal IS NOT NULL AND ({$condicion})
                GROUP BY {$porClave}, fixture_id
            ),
            t AS (
                SELECT {$porClave}, SUM(g) / SUM(n) AS mg, SUM(d) / SUM(n) AS e
                FROM m GROUP BY {$porClave}
            )
            SELECT {$deM}, COUNT(*) AS partidos, SUM(m.n) AS opciones,
                SUM(m.s) / SUM(m.n) AS brier, SUM(m.g) / SUM(m.n) AS mejora,
                SUM(m.p) / SUM(m.n) AS dijo, SUM(m.q) / SUM(m.n) AS normal, SUM(m.k) / SUM(m.n) AS paso,
                SUM((m.g - t.mg * m.n) * (m.g - t.mg * m.n)) AS vg,
                SUM((m.d - t.e * m.n) * (m.d - t.e * m.n)) AS vd
            FROM m JOIN t ON {$unir}
            GROUP BY {$deM}
            ORDER BY {$deM}", [$variante]);

        return array_map(function ($f) {
            $f = (array) $f;
            // Con un solo partido no hay margen: no se puede decir que gane
            $ajuste = $f['partidos'] > 1 ? $f['partidos'] / ($f['partidos'] - 1) : INF;

            return $f + [
                'normal_brier' => $f['brier'] + $f['mejora'],
                'mejora_se' => sqrt($ajuste * $f['vg']) / $f['opciones'],
                'diferencia' => $f['paso'] - $f['dijo'],
                'diferencia_se' => sqrt($ajuste * $f['vd']) / $f['opciones'],
            ];
        }, $filas);
    }

    // Fase 4, paso 8: tarjetas con árbitro (oficial) contra las mismas tarjetas sin árbitro, en los partidos donde el
    // árbitro cambió algo (solo esos tienen la variante sin_arbitro). Se compara línea por línea: de cada línea se
    // guardó el lado de 50 % o más, que puede ser "más" en una variante y "menos" en la otra, pero el Brier de los
    // dos lados es el mismo. "Quién recibe más" queda fuera: es de tres opciones y solo se guardó la de 50 % o más.
    // mejora = Brier sin árbitro − Brier con árbitro (positivo: el árbitro ayuda). Margen agrupado por partido.
    // Devuelve filas con las columnas pedidas más: partidos, opciones, brier, sin_brier, mejora, mejora_se.
    public function contraSinArbitro(array $columnas): array
    {
        self::revisarNombres($columnas);
        $claves = array_keys($columnas);
        $seleccion = implode(', ', array_map(fn ($nombre, $sql) => "{$sql} AS {$nombre}", $claves, $columnas));
        $porClave = implode(', ', $claves);
        $deM = implode(', ', array_map(fn ($c) => "m.{$c}", $claves));
        $unir = implode(' AND ', array_map(fn ($c) => "m.{$c} = t.{$c}", $claves));
        $paso = self::PASO;

        $filas = DB::select("
            WITH lineas AS (
                SELECT examen_opciones.*,
                    mercado || '|' || CASE WHEN opcion LIKE 'mas%' THEN substr(opcion, 5)
                        WHEN opcion LIKE 'menos%' THEN substr(opcion, 7) ELSE '' END AS linea,
                    (probabilidad - {$paso}) * (probabilidad - {$paso}) AS b,
                    -- Una línea de 50 % justo guarda los dos lados: se toma uno
                    ROW_NUMBER() OVER (PARTITION BY variante, fixture_id, mercado,
                        CASE WHEN opcion LIKE 'mas%' THEN substr(opcion, 5)
                            WHEN opcion LIKE 'menos%' THEN substr(opcion, 7) ELSE '' END
                        ORDER BY opcion) AS orden
                FROM examen_opciones
                WHERE mercado LIKE 'tarjetas%' AND mercado <> 'tarjetas_quien_mas' AND paso IS NOT NULL
                    AND fixture_id IN (SELECT fixture_id FROM examen_opciones WHERE variante = 'sin_arbitro')
            ),
            pares AS (
                SELECT o.*, s.b AS bs
                FROM lineas o
                JOIN lineas s ON s.fixture_id = o.fixture_id AND s.linea = o.linea AND s.variante = 'sin_arbitro' AND s.orden = 1
                WHERE o.variante = 'oficial' AND o.orden = 1
            ),
            m AS (
                SELECT {$seleccion}, fixture_id, COUNT(*) AS n, SUM(b) AS so, SUM(bs) AS ss
                FROM pares GROUP BY {$porClave}, fixture_id
            ),
            t AS (
                SELECT {$porClave}, SUM(ss - so) / SUM(n) AS mg FROM m GROUP BY {$porClave}
            )
            SELECT {$deM}, COUNT(*) AS partidos, SUM(m.n) AS opciones,
                SUM(m.so) / SUM(m.n) AS brier, SUM(m.ss) / SUM(m.n) AS sin_brier, SUM(m.ss - m.so) / SUM(m.n) AS mejora,
                SUM((m.ss - m.so - t.mg * m.n) * (m.ss - m.so - t.mg * m.n)) AS vg
            FROM m JOIN t ON {$unir}
            GROUP BY {$deM}
            ORDER BY {$deM}");

        return array_map(function ($f) {
            $f = (array) $f;
            $ajuste = $f['partidos'] > 1 ? $f['partidos'] / ($f['partidos'] - 1) : INF;

            return $f + ['mejora_se' => sqrt($ajuste * $f['vg']) / $f['opciones']];
        }, $filas);
    }

    // Media agrupada por partido: $filas = [[suma del partido, cuántos], ...] → [media, error estándar].
    // Para medidas que se calculan fuera de SQL (pasos 9 y 10).
    public static function mediaAgrupada(array $filas): array
    {
        $filas = array_values($filas);
        $n = count($filas);
        $cuantos = array_sum(array_column($filas, 1));

        if ($n === 0 || $cuantos == 0) {
            return [NAN, NAN];
        }

        $media = array_sum(array_column($filas, 0)) / $cuantos;
        $varianza = array_sum(array_map(fn ($f) => ($f[0] - $media * $f[1]) ** 2, $filas));

        return [$media, $n > 1 ? sqrt($n / ($n - 1) * $varianza) / $cuantos : INF];
    }

    // Un nombre igual a una columna de examen_opciones con otra expresión: PostgreSQL agruparía por la columna real
    private const COLUMNAS = ['id', 'fixture_id', 'competition_id', 'periodo', 'grupo', 'modelo', 'variante', 'mercado', 'opcion',
        'probabilidad', 'nivel', 'nivel_senales', 'lo_normal', 'paso'];

    private static function revisarNombres(array $columnas): void
    {
        foreach ($columnas as $nombre => $sql) {
            if (in_array($nombre, self::COLUMNAS, true) && $sql !== $nombre) {
                throw new \InvalidArgumentException("El nombre {$nombre} es una columna de examen_opciones: usa otro para {$sql}.");
            }
        }
    }

    // Veredicto de una fila de contraLoNormal: 'gana', 'pierde', 'igual' (el margen cruza cero) o 'pocos' (pocas opciones)
    public static function veredicto(array $fila): string
    {
        $margen = config('examenes.errores_estandar') * $fila['mejora_se'];

        return match (true) {
            $fila['opciones'] < config('examenes.opciones_minimas') => 'pocos',
            is_nan($margen) || is_infinite($margen) => 'igual',
            $fila['mejora'] - $margen > 0 => 'gana',
            $fila['mejora'] + $margen < 0 => 'pierde',
            default => 'igual',
        };
    }

    // Acierto del favorito 1X2: la opción más probable de cada partido pasó. [clave => [partidos, acierto, se]]
    public function aciertoDelFavorito(string $columna = 'grupo'): array
    {
        $filas = DB::select("
            SELECT clave, periodo, COUNT(*) AS partidos, AVG(acierto) AS acierto
            FROM (
                SELECT {$columna} AS clave, periodo, ".self::PASO.' AS acierto,
                    ROW_NUMBER() OVER (PARTITION BY fixture_id ORDER BY probabilidad DESC) AS orden
                FROM examen_opciones
                WHERE variante = ? AND mercado = ? AND paso IS NOT NULL
            ) x
            WHERE orden = 1
            GROUP BY clave, periodo', ['oficial', '1x2']);

        $salida = [];

        foreach ($filas as $f) {
            $salida["{$f->clave}|{$f->periodo}"] = [(int) $f->partidos, (float) $f->acierto,
                sqrt($f->acierto * (1 - $f->acierto) / max(1, $f->partidos))];
        }

        return $salida;
    }

    // Brier de "lo normal" de la liga en las opciones de un tipo que lo tienen: [periodo => brier]
    public function brierDeLoNormal(string $tipo): array
    {
        $paso = self::PASO;

        return collect(DB::select("
            SELECT periodo, AVG((lo_normal - {$paso}) * (lo_normal - {$paso})) AS brier
            FROM examen_opciones
            WHERE variante = 'oficial' AND paso IS NOT NULL AND lo_normal IS NOT NULL AND ".self::TIPO.' = ?
            GROUP BY periodo', [$tipo]))->pluck('brier', 'periodo')->map(fn ($b) => (float) $b)->all();
    }

    // Alertas de memorización (config/examenes.php, 'memoriza'), con todos los grupos juntos:
    //  - Brier de un tipo de mercado en un examen peor que en el estudio por más del margen de la diferencia;
    //  - "dijo contra pasó" a más de 3 puntos en una franja (tipo de mercado y franja) con 200 opciones o más.
    // Cada alerta: [examen, tipo, franja o null, texto]
    public function alertas(): array
    {
        $regla = config('examenes.reglas.memoriza');
        $z = config('examenes.errores_estandar');
        $alertas = [];

        $porTipo = collect($this->medir(['periodo' => 'periodo', 'tipo' => self::TIPO]))->keyBy(fn ($f) => "{$f['periodo']}|{$f['tipo']}");

        foreach ($porTipo as $f) {
            $estudio = $porTipo["estudio|{$f['tipo']}"] ?? null;

            if ($f['periodo'] === 'estudio' || ! $estudio) {
                continue;
            }

            $margen = $z * sqrt($f['brier_se'] ** 2 + $estudio['brier_se'] ** 2);

            if ($margen < $f['brier'] - $estudio['brier']) {
                // Para leerla: si "lo normal" empeoró lo mismo, la temporada fue más difícil para todos
                $normal = $this->brierDeLoNormal($f['tipo']);
                $alertas[] = [$f['periodo'], $f['tipo'], null, sprintf('Brier %.4f contra %.4f del estudio (margen %.4f). Lo normal, en las mismas opciones: %.4f contra %.4f',
                    $f['brier'], $estudio['brier'], $margen, $normal[$f['periodo']] ?? NAN, $normal['estudio'] ?? NAN)];
            }
        }

        $franjas = collect($this->medir(['periodo' => 'periodo', 'tipo' => self::TIPO, 'franja' => self::FRANJA], 'probabilidad >= 0.55'))
            ->keyBy(fn ($f) => "{$f['periodo']}|{$f['tipo']}|{$f['franja']}");

        foreach ($franjas as $f) {
            if ($f['periodo'] !== 'estudio' && $f['opciones'] >= $regla['opciones_minimas'] && abs($f['diferencia']) > $regla['puntos']) {
                // Para leerla: si el estudio ya se alejaba igual, es un sesgo del modelo, no memoria
                $e = $franjas["estudio|{$f['tipo']}|{$f['franja']}"] ?? null;
                $alertas[] = [$f['periodo'], $f['tipo'], $f['franja'], sprintf('dijo %.1f %%, pasó %.1f %% (%d opciones). Estudio: dijo %.1f %%, pasó %.1f %%',
                    100 * $f['dijo'], 100 * $f['paso'], $f['opciones'], 100 * ($e['dijo'] ?? NAN), 100 * ($e['paso'] ?? NAN))];
            }
        }

        return $alertas;
    }
}
