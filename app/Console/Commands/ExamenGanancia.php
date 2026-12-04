<?php

namespace App\Console\Commands;

use App\Evaluacion\SimulacionDeGanancia;
use App\Futbol\Cruzado\FactoresDelEstudio;
use App\Futbol\Examen\GruposDelExamen;
use App\Futbol\Examen\MedidasDelExamen;
use App\Futbol\Examen\ModeloCongelado;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Random\Engine\Mt19937;
use Random\Randomizer;

// Fase 4, paso 10: simulación de ganancia y regla "dinero_real" de config/examenes.php.
// Las cuotas solo las lee App\Evaluacion\SimulacionDeGanancia (fuera del modelo). Solo informa: no cambia nada.
class ExamenGanancia extends Command
{
    protected $signature = 'examen:ganancia {--repeticiones=1000 : veces que se arman las combinadas al azar}';

    protected $description = 'Simulación de ganancia con las cuotas Bet365 y regla del dinero real (Fase 4, paso 10; no cambia nada)';

    private const PERIODOS = ['estudio' => 'Estudio', 'examen_1' => 'Examen 1 (2024/25)', 'examen_2' => 'Examen 2 (2025/26)'];

    private const MERCADOS = ['1x2' => 'Ganador 1X2', 'mas_2.5' => 'Más de 2.5', 'menos_2.5' => 'Menos de 2.5'];

    private const NIVELES = ['alta' => 'Alta', 'media_alta' => 'Media-alta'];

    private const TAMANOS = [3, 5, 10];

    // Para la caída en %: banca inicial de 100 unidades (1 unidad = 1 % de la banca inicial)
    private const BANCA = 100.0;

    // Semilla fija de las combinadas: misma semilla, mismo resultado
    private const SEMILLA = 20261204;

    private float $z;

    public function handle(SimulacionDeGanancia $simulacion, MedidasDelExamen $medidas): int
    {
        // Solo lee lo guardado: con otro modelo avisa y sigue
        if ($aviso = ModeloCongelado::aviso()) {
            $this->warn($aviso);
        }

        // Los favoritos de Bet365 de todos los partidos no caben en los 128 MB de PHP
        FactoresDelEstudio::masMemoria();
        $this->z = config('examenes.errores_estandar');
        $niveles = config('examenes.simulacion.niveles');
        $unidad = (float) config('examenes.simulacion.unidad');

        $apuestas = array_map(fn ($a) => $a + [
            'ganancia' => $a['paso'] ? $unidad * ((float) $a['cuota'] - 1) : -$unidad,
            'fecha' => Carbon::parse($a['kickoff_at'], 'UTC'),
        ], array_map(fn ($a) => ['cuota' => (float) $a['cuota'], 'paso' => (int) $a['paso'], 'probabilidad' => (float) $a['probabilidad']] + $a,
            $simulacion->apuestas($niveles)));

        if ($apuestas === []) {
            $this->error('No hay opciones Alta o Media-alta con cuota Bet365. Corre primero: php artisan examen:correr');

            return self::FAILURE;
        }

        $this->line(sprintf('Apuestas sencillas: %s unidad a cada opción %s con cuota Bet365 (solo 1X2 y más/menos 2.5; las copas no tienen cuota). '
            .'ROI = ganancia / apostado, ± %d errores estándar agrupando por partido. La cuota es la guardada (en las ligas grandes, la de antes '
            .'del cierre; en las de los archivos new/, la de cierre).', $unidad, implode(' y ', array_map(fn ($n) => self::NIVELES[$n], $niveles)), $this->z));

        $this->sencillas($apuestas);
        $this->porGrupo($apuestas);
        $this->base($apuestas, $simulacion->favoritosDeBet365(), $unidad);
        $this->rachasDeSencillas($apuestas);
        $this->combinadas($apuestas, $unidad, (int) $this->option('repeticiones'));
        $this->regla($apuestas, $medidas);

        return self::SUCCESS;
    }

    // Por periodo, mercado y nivel
    private function sencillas(array $apuestas): void
    {
        $tabla = [];

        foreach ([...array_keys(self::MERCADOS), 'todos'] as $mercado) {
            foreach ([...array_keys(self::NIVELES), 'juntos'] as $nivel) {
                $fila = [$mercado === 'todos' ? 'TODOS' : self::MERCADOS[$mercado], self::NIVELES[$nivel] ?? 'Alta + Media-alta'];

                foreach (array_keys(self::PERIODOS) as $periodo) {
                    $fila[] = $this->celda(array_filter($apuestas, fn ($a) => $a['periodo'] === $periodo
                        && ($mercado === 'todos' || $a['mercado'] === $mercado) && ($nivel === 'juntos' || $a['nivel'] === $nivel)));
                }

                $tabla[] = $fila;
            }
        }

        $this->newLine();
        $this->info('=== Apuestas sencillas por mercado y nivel: ROI ± margen; apuestas · acierto (dijo el modelo) · cuota media; ganancia ===');
        $this->table(['Mercado', 'Nivel', ...array_values(self::PERIODOS)], $tabla);
    }

    private function porGrupo(array $apuestas): void
    {
        $tabla = [];

        foreach (array_keys(config('examenes.grupos')) as $grupo) {
            foreach ([...array_keys(self::MERCADOS), 'todos'] as $mercado) {
                $celdas = array_map(fn ($periodo) => $this->celda(array_filter($apuestas, fn ($a) => $a['periodo'] === $periodo
                    && $a['grupo'] === $grupo && ($mercado === 'todos' || $a['mercado'] === $mercado))), array_keys(self::PERIODOS));

                if (array_filter($celdas, fn ($c) => $c !== '-')) {
                    $tabla[] = [GruposDelExamen::nombre($grupo), self::MERCADOS[$mercado] ?? 'TODOS', ...$celdas];
                }
            }
        }

        $this->newLine();
        $this->info('=== Por grupo de ligas (Alta + Media-alta) ===');
        $this->table(['Grupo', 'Mercado', ...array_values(self::PERIODOS)], $tabla);
    }

    // Comparación base: los N favoritos más claros de Bet365 (N = apuestas del modelo en ese periodo y mercado)
    private function base(array $apuestas, array $favoritos, float $unidad): void
    {
        $favoritos = array_map(fn ($f) => ['ganancia' => $f['paso'] ? $unidad * ((float) $f['cuota'] - 1) : -$unidad,
            'probabilidad' => (float) $f['casa'], 'cuota' => (float) $f['cuota'], 'paso' => (int) $f['paso'],
            'fixture_id' => $f['fixture_id'], 'periodo' => $f['periodo'], 'mercado' => $f['mercado']], $favoritos);
        $tabla = [];

        foreach (['1x2' => ['1x2'], 'goles_2.5' => ['mas_2.5', 'menos_2.5']] as $mercado => $suyos) {
            foreach (array_keys(self::PERIODOS) as $periodo) {
                $modelo = array_filter($apuestas, fn ($a) => $a['periodo'] === $periodo && in_array($a['mercado'], $suyos, true));
                $todos = array_values(array_filter($favoritos, fn ($f) => $f['periodo'] === $periodo && $f['mercado'] === $mercado));
                usort($todos, fn ($a, $b) => $b['probabilidad'] <=> $a['probabilidad']);
                $mismos = array_slice($todos, 0, count($modelo));

                $tabla[] = [$mercado === '1x2' ? 'Ganador 1X2' : 'Más/menos 2.5', self::PERIODOS[$periodo],
                    $this->celda($modelo), $this->celda($mismos), $this->celda($todos)];
            }
        }

        $this->newLine();
        $this->info('=== Comparación base: el modelo contra apostar al favorito de Bet365 ===');
        $this->line('"Favoritos de Bet365 (mismas apuestas)": los N favoritos más claros de Bet365 en ese periodo, con N = apuestas del modelo. '
            .'"Todos": el favorito de Bet365 en cada partido con cuota. En la columna de Bet365, "dijo" es la probabilidad de Bet365 sin margen.');
        $this->table(['Mercado', 'Periodo', 'Modelo (Alta + Media-alta)', 'Favoritos de Bet365 (mismas apuestas)', 'Todos los favoritos de Bet365'], $tabla);
    }

    // Racha perdedora, peor caída y rachas de 5 o más, en orden de fecha
    private function rachasDeSencillas(array $apuestas): void
    {
        $tabla = [];

        foreach (['todos' => null, '1x2' => ['1x2'], 'goles_2.5' => ['mas_2.5', 'menos_2.5']] as $mercado => $suyos) {
            $fila = [match ($mercado) {
                'todos' => 'TODAS', '1x2' => 'Ganador 1X2', default => 'Más/menos 2.5'
            }];

            foreach (array_keys(self::PERIODOS) as $periodo) {
                $delPeriodo = array_values(array_filter($apuestas, fn ($a) => $a['periodo'] === $periodo && (! $suyos || in_array($a['mercado'], $suyos, true))));
                $r = self::rachas(array_column($delPeriodo, 'ganancia'));
                $fila[] = $delPeriodo ? sprintf("racha perdedora %d · %d rachas de 5+\npeor caída %.1f u (%.1f %%)", $r['racha'], $r['rachas5'], $r['caida'], 100 * $r['caida_pct']) : '-';
            }

            $tabla[] = $fila;
        }

        $this->newLine();
        $this->info('=== Sencillas: racha perdedora más larga, rachas de 5 o más perdidas seguidas y peor caída desde el punto más alto ===');
        $this->line(sprintf('Caída en %% sobre la banca en el punto más alto, empezando con %d unidades.', self::BANCA));
        $this->table(['Mercado', ...array_values(self::PERIODOS)], $tabla);
    }

    // Combinadas de 3, 5 y 10 selecciones de partidos distintos del mismo fin de semana (viernes a lunes, hora de
    // El Salvador), armadas al azar con semilla fija: una por fin de semana con suficientes partidos, repetido
    // $repeticiones veces. Se muestra el rango (percentiles 5, 50 y 95) de todas las repeticiones.
    private function combinadas(array $apuestas, float $unidad, int $repeticiones): void
    {
        $tabla = [];

        foreach (array_keys(self::PERIODOS) as $periodo) {
            // [fin de semana => [partido => [apuestas]]]
            $finesDeSemana = [];

            foreach ($apuestas as $a) {
                $finde = self::finDeSemana($a['fecha']);

                if ($a['periodo'] === $periodo && $finde !== null) {
                    $finesDeSemana[$finde][$a['fixture_id']][] = $a;
                }
            }

            ksort($finesDeSemana);

            foreach (self::TAMANOS as $k) {
                $validos = array_filter($finesDeSemana, fn ($partidos) => count($partidos) >= $k);

                if (! $validos) {
                    $tabla[] = [self::PERIODOS[$periodo], $k, 'menos de '.$k.' partidos por fin de semana', '', '', ''];

                    continue;
                }

                $azar = new Randomizer(new Mt19937(self::SEMILLA + $k));
                $corridas = [];

                for ($i = 0; $i < $repeticiones; $i++) {
                    $ganancias = $dijo = [];
                    $ganadas = 0;

                    foreach ($validos as $partidos) {
                        $elegidos = array_slice($azar->shuffleArray(array_keys($partidos)), 0, $k);
                        $cuota = $probabilidad = 1.0;
                        $gana = true;

                        foreach ($elegidos as $partido) {
                            $a = $partidos[$partido][$azar->getInt(0, count($partidos[$partido]) - 1)];
                            $cuota *= $a['cuota'];
                            $probabilidad *= $a['probabilidad'];
                            $gana = $gana && $a['paso'] === 1;
                        }

                        $ganancias[] = $gana ? $unidad * ($cuota - 1) : -$unidad;
                        $dijo[] = $probabilidad;
                        $ganadas += (int) $gana;
                    }

                    $n = count($ganancias);
                    $corridas[] = ['ganadas' => $ganadas / $n, 'dijo' => array_sum($dijo) / $n, 'roi' => array_sum($ganancias) / ($n * $unidad)]
                        + self::rachas($ganancias);
                }

                $p = fn (string $campo, float $q) => self::percentil(array_column($corridas, $campo), $q);
                $rango = fn (string $campo, string $formato, float $por = 1) => sprintf($formato, $por * $p($campo, 0.05), $por * $p($campo, 0.5), $por * $p($campo, 0.95));
                $tabla[] = [self::PERIODOS[$periodo], $k, count($validos),
                    $rango('ganadas', '%.1f / %.1f / %.1f %%', 100)."\n".sprintf('dijo el modelo %.1f %%', 100 * $p('dijo', 0.5)),
                    $rango('roi', '%+.1f / %+.1f / %+.1f %%', 100),
                    $rango('racha', 'racha %.0f / %.0f / %.0f')."\n".$rango('rachas5', 'de 5+: %.0f / %.0f / %.0f')."\n"
                        .$rango('caida', 'caída %.1f / %.1f / %.1f u')."\n".$rango('caida_pct', '(%.1f / %.1f / %.1f %%)', 100)];
            }
        }

        $this->newLine();
        $this->info("=== Combinadas al azar (una por fin de semana; {$repeticiones} repeticiones con semilla fija): percentiles 5 / 50 / 95 ===");
        $this->line('Cada selección es una opción Alta o Media-alta con cuota de un partido distinto del mismo fin de semana (viernes a lunes). '
            .'"Dijo el modelo": producto de sus probabilidades, en promedio. Racha y caída: de las combinadas en orden de fecha.');
        $this->table(['Periodo', 'Selecciones', 'Combinadas', 'Ganadas', 'ROI', 'Racha perdedora, rachas de 5+ y peor caída'], $tabla);
    }

    // Regla dinero_real: en los dos exámenes, Ganador y Goles totales por separado, con Alta y Media-alta
    private function regla(array $apuestas, MedidasDelExamen $medidas): void
    {
        $regla = config('examenes.reglas.dinero_real');
        $lista = implode(', ', array_map(fn ($n) => "'{$n}'", $regla['niveles']));
        $condicion = "nivel IN ({$lista})";
        $columnas = ['periodo' => 'periodo', 'tipo' => MedidasDelExamen::TIPO];
        $llave = fn ($f) => "{$f['periodo']}|{$f['tipo']}";
        $normal = collect($medidas->contraLoNormal($columnas, $condicion))->keyBy($llave);
        $calibracion = collect($medidas->medir($columnas, $condicion))->keyBy($llave);
        $mercadosDelTipo = ['ganador' => ['1x2'], 'goles' => ['mas_2.5', 'menos_2.5']];
        $nombres = ['ganador' => 'Ganador', 'goles' => 'Goles totales'];
        $tabla = [];
        $sirve = [];

        foreach ($regla['tipos'] as $tipo) {
            $cumple = true;

            foreach ($regla['examenes'] as $examen) {
                $n = $normal["{$examen}|{$tipo}"] ?? null;
                $c = $calibracion["{$examen}|{$tipo}"] ?? null;
                $suyas = array_filter($apuestas, fn ($a) => $a['periodo'] === $examen && in_array($a['mercado'], $mercadosDelTipo[$tipo], true));
                $roi = MedidasDelExamen::mediaAgrupada(self::porPartido($suyas));
                $ganancia = array_sum(array_column($suyas, 'ganancia'));

                $leGana = $n && $n['mejora'] > 0;
                $calibrado = $c && abs($c['diferencia']) <= $regla['puntos'];
                $noPierde = $suyas && $ganancia >= $regla['ganancia_minima'];
                $bastantes = count($suyas) >= $regla['apuestas_minimas'];
                $cumple = $cumple && $leGana && $calibrado && $noPierde && $bastantes;

                $tabla[] = [$nombres[$tipo], self::PERIODOS[$examen],
                    $n ? sprintf("%s %+.4f ± %.4f\n(%s con margen)", $leGana ? 'SÍ' : 'NO', $n['mejora'], $this->z * $n['mejora_se'], MedidasDelExamen::veredicto($n)) : 'sin datos',
                    $c ? sprintf("%s dijo %.1f, pasó %.1f\n(%+.1f, %s opciones)", $calibrado ? 'SÍ' : 'NO', 100 * $c['dijo'], 100 * $c['paso'], 100 * $c['diferencia'], number_format($c['opciones'])) : 'sin datos',
                    sprintf("%s %+.1f u\n(ROI %+.1f %% ± %.1f)", $noPierde ? 'SÍ' : 'NO', $ganancia, 100 * $roi[0], 100 * $this->z * $roi[1]),
                    sprintf('%s %d', $bastantes ? 'SÍ' : 'NO', count($suyas))];
            }

            if ($cumple) {
                $sirve[] = $nombres[$tipo];
            }
        }

        $this->newLine();
        $this->info('=== Regla "dinero_real" (Alta y Media-alta juntas, todas las ligas) ===');
        $this->line('Sirve solo si en los dos exámenes, en cada tipo por separado: le gana a lo normal (Brier más bajo), está calibrado '
            .sprintf('(±%d puntos), la ganancia simulada es %d o más y hay %d apuestas o más. Lo normal y la calibración con todas las opciones ',
                100 * $regla['puntos'], $regla['ganancia_minima'], $regla['apuestas_minimas'])
            .'Alta y Media-alta del tipo (en goles, todas las líneas); la ganancia y las apuestas, solo con cuota (en goles, solo 2.5).');
        $this->table(['Tipo', 'Examen', 'Le gana a lo normal', 'Calibrado', 'Ganancia no negativa', '200 apuestas o más'], $tabla);

        $sirve
            ? $this->info('Según la regla: SIRVE para apostar con dinero real en: '.implode(' y ', $sirve).'.')
            : $this->warn('Según la regla: NO SIRVE para apostar con dinero real en ningún mercado. En 2026/27, solo de práctica (sin dinero).');

        $this->porNivelYLado($apuestas);
    }

    // Solo para leer: dónde la ganancia no fue negativa en los dos exámenes (por mercado y nivel)
    private function porNivelYLado(array $apuestas): void
    {
        $regla = config('examenes.reglas.dinero_real');
        $tabla = [];

        foreach (array_keys(self::MERCADOS) as $mercado) {
            foreach (array_keys(self::NIVELES) as $nivel) {
                $fila = [self::MERCADOS[$mercado], self::NIVELES[$nivel]];
                $bien = true;

                foreach ($regla['examenes'] as $examen) {
                    $suyas = array_filter($apuestas, fn ($a) => $a['periodo'] === $examen && $a['mercado'] === $mercado && $a['nivel'] === $nivel);
                    $ganancia = array_sum(array_column($suyas, 'ganancia'));
                    $bien = $bien && $suyas && $ganancia >= 0 && count($suyas) >= $regla['apuestas_minimas'];
                    $fila[] = $this->celda($suyas);
                }

                $fila[] = $bien ? 'gana y 200+ en los dos' : 'no';
                $tabla[] = $fila;
            }
        }

        $this->newLine();
        $this->info('--- Por mercado y nivel (solo para leer; la regla va por tipo con los dos niveles juntos) ---');
        $this->table(['Mercado', 'Nivel', self::PERIODOS['examen_1'], self::PERIODOS['examen_2'], 'Los dos exámenes'], $tabla);
    }

    // "+3.2 % ± 4.1 · 512 · 71.0 % (70.2) · 1.45 · +16.4 u"
    private function celda(array $apuestas): string
    {
        if (! $apuestas) {
            return '-';
        }

        $roi = MedidasDelExamen::mediaAgrupada(self::porPartido($apuestas));
        $n = count($apuestas);

        return sprintf("ROI %+.1f %% ± %.1f\n%s · %.1f %% (%.1f) · %.2f\n%+.1f u", 100 * $roi[0], 100 * $this->z * $roi[1], number_format($n),
            100 * array_sum(array_column($apuestas, 'paso')) / $n, 100 * array_sum(array_column($apuestas, 'probabilidad')) / $n,
            array_sum(array_column($apuestas, 'cuota')) / $n, array_sum(array_column($apuestas, 'ganancia')));
    }

    // [[ganancia del partido, apuestas], ...] para el margen agrupado por partido
    private static function porPartido(array $apuestas): array
    {
        $porPartido = [];

        foreach ($apuestas as $a) {
            $porPartido[$a['fixture_id']][0] = ($porPartido[$a['fixture_id']][0] ?? 0.0) + $a['ganancia'];
            $porPartido[$a['fixture_id']][1] = ($porPartido[$a['fixture_id']][1] ?? 0) + 1;
        }

        return array_values($porPartido);
    }

    // Racha perdedora más larga, cuántas rachas de 5 o más, y peor caída desde el punto más alto (unidades y % de la
    // banca en ese punto, empezando con BANCA unidades o con $banca). También la usan las estadísticas de la Fase 5.
    public static function rachas(array $ganancias, ?float $banca = null): array
    {
        $banca ??= self::BANCA;
        $racha = $actual = $rachas5 = 0;
        $acumulado = $maximo = $caida = $caidaPct = 0.0;

        foreach ($ganancias as $g) {
            if ($g < 0) {
                $actual++;
                $racha = max($racha, $actual);
                $rachas5 += (int) ($actual === 5);
            } else {
                $actual = 0;
            }

            $acumulado += $g;
            $maximo = max($maximo, $acumulado);
            $caida = max($caida, $maximo - $acumulado);
            $caidaPct = max($caidaPct, ($maximo - $acumulado) / ($banca + $maximo));
        }

        return ['racha' => $racha, 'rachas5' => $rachas5, 'caida' => $caida, 'caida_pct' => $caidaPct];
    }

    // Viernes (Y-m-d) del fin de semana del partido, de viernes a lunes en hora de El Salvador; null entre semana
    public static function finDeSemana(Carbon $fecha): ?string
    {
        $local = $fecha->copy()->setTimezone(config('app.display_timezone'));
        $dia = $local->dayOfWeekIso;

        return match (true) {
            $dia >= 5 => $local->subDays($dia - 5)->toDateString(),
            $dia === 1 => $local->subDays(3)->toDateString(),
            default => null,
        };
    }

    private static function percentil(array $valores, float $q): float
    {
        sort($valores);
        $posicion = $q * (count($valores) - 1);
        $abajo = (int) floor($posicion);
        $arriba = (int) ceil($posicion);

        return $valores[$abajo] + ($valores[$arriba] - $valores[$abajo]) * ($posicion - $abajo);
    }
}
