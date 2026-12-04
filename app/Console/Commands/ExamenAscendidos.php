<?php

namespace App\Console\Commands;

use App\Futbol\Cruzado\FactoresDelEstudio;
use App\Futbol\Examen\AscendidosDelExamen;
use App\Futbol\Examen\ModeloCongelado;
use App\Futbol\Goles\MatrizDeMarcadores;
use App\Futbol\Goles\MercadosDeGoles;
use App\Models\Competition;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// Fase 4, paso 9: regla "ascendidos" de config/examenes.php. Compara el método oficial para los recién ascendidos
// (arrancan 0.2 por debajo del promedio) con una variante (arrancan con su fuerza en la división de abajo convertida
// con el tipo de cambio del modelo cruzado). Solo mide: el modelo oficial no cambia. Sin consultas ni cuotas.
class ExamenAscendidos extends Command
{
    protected $signature = 'examen:ascendidos {--rehacer : volver a calcular los goles esperados}';

    protected $description = 'Ascendidos con tipo de cambio contra el método actual (Fase 4, paso 9; no cambia nada)';

    private const PERIODOS = ['estudio' => 'Estudio', 'examen_1' => 'Examen 1 (2024/25)', 'examen_2' => 'Examen 2 (2025/26)'];

    private const TRAMOS = ['1-5' => [1, 5], '6-10' => [6, 10], '11-19' => [11, 19], '20 o más' => [20, 99]];

    private const LINEAS = [1.5, 2.5, 3.5];

    private float $z;

    public function handle(AscendidosDelExamen $ascendidos): int
    {
        if ($diferencias = ModeloCongelado::diferencias()) {
            $this->error('El modelo no es el congelado para los exámenes: '.implode('; ', $diferencias).'.');

            return self::FAILURE;
        }

        $this->z = config('examenes.errores_estandar');
        $ligas = AscendidosDelExamen::ligas();

        if ($this->option('rehacer') || ! DB::table('examen_ascendidos')->exists()) {
            $this->calcular($ligas);
        }

        $partidos = $this->partidos();

        if ($partidos === []) {
            $this->error('No hay partidos de ligas con la división de abajo.');

            return self::FAILURE;
        }

        $this->cuantos($ligas);
        $this->comprobar($partidos);
        $conAscendido = array_filter($partidos, fn ($x) => $x['ascendidos'] !== []);
        $this->brier($conAscendido);
        $this->dijoContraPaso($conAscendido);
        $this->porLiga($conAscendido);
        $this->resto(array_filter($partidos, fn ($x) => $x['ascendidos'] === []));
        $this->regla($conAscendido);

        return self::SUCCESS;
    }

    private function calcular($ligas): void
    {
        FactoresDelEstudio::masMemoria();
        DB::table('examen_ascendidos')->delete();
        DB::table('examen_ascendidos_equipos')->delete();
        $anios = array_merge(...array_values(config('examenes.periodos')));

        foreach ($ligas as [$liga, $abajo]) {
            $inicio = microtime(true);
            $filas = [];
            // Un motor nuevo por liga: así se suelta la memoria de la anterior
            $hechos = app(AscendidosDelExamen::class)->liga($liga, $abajo, $anios,
                fn (array $e) => DB::table('examen_ascendidos_equipos')->insert($e),
                function (array $f) use (&$filas) {
                    $filas[] = $f;

                    if (count($filas) >= 500) {
                        DB::table('examen_ascendidos')->insert($filas);
                        $filas = [];
                    }
                });

            if ($filas) {
                DB::table('examen_ascendidos')->insert($filas);
            }

            $this->line(sprintf('%s (división de abajo: %s): %d partidos en %d s', $liga->name, $abajo->name, $hechos, microtime(true) - $inicio));
        }
    }

    // Cada partido con los mercados de los dos métodos y qué equipos vienen de la división de abajo
    private function partidos(): array
    {
        $rho = (float) config('modelo.parametros.rho');
        $mercados = function (float $l, float $v) use ($rho) {
            $m = new MercadosDeGoles(new MatrizDeMarcadores($l, $v, $rho));

            return ['1x2' => [$m->local(), $m->empate(), $m->visita()], 'mas' => array_map(fn ($linea) => $m->masDe($linea), self::LINEAS),
                'goles' => [$l, $v]];
        };

        return DB::table('examen_ascendidos')->orderBy('id')->get()->map(function ($f) use ($mercados) {
            $ascendidos = array_keys(array_filter([0 => $f->origen_local, 1 => $f->origen_visita], fn ($o) => $o === 'abajo'));
            $jornadas = [$f->jornada_local, $f->jornada_visita];

            return [
                'fixture_id' => $f->fixture_id, 'competition_id' => $f->competition_id, 'periodo' => $f->periodo,
                'ascendidos' => $ascendidos,
                // Con dos ascendidos (pasa poco), cuenta la jornada más baja
                'jornada' => $ascendidos ? min(array_map(fn ($i) => $jornadas[$i], $ascendidos)) : null,
                'goles' => [$f->goles_local, $f->goles_visita],
                'oficial' => $mercados($f->oficial_local, $f->oficial_visita),
                'variante' => $mercados($f->variante_local, $f->variante_visita),
            ];
        })->all();
    }

    private function cuantos($ligas): void
    {
        $equipos = DB::table('examen_ascendidos_equipos')->get();
        $anios = array_merge(...array_values(config('examenes.periodos')));
        $tabla = [];

        foreach ($ligas as [$liga, $abajo]) {
            $fila = ["{$liga->name}\n(abajo: {$abajo->name})"];

            foreach ($anios as $anio) {
                $delAnio = $equipos->where('competition_id', $liga->id)->where('temporada', $anio);
                $deAbajo = $delAnio->where('origen', 'abajo');
                $otros = $delAnio->where('origen', '!=', 'abajo')->countBy('origen')->map(fn ($n, $o) => "{$o} {$n}")->implode(', ');
                $fila[] = sprintf("%d de abajo%s\npunto de partida %s", $deAbajo->count(), $otros ? " ({$otros})" : '',
                    $deAbajo->isEmpty() ? '-' : sprintf('%+.2f / %+.2f', $deAbajo->avg('centro_ataque'), $deAbajo->avg('centro_defensa')));
            }

            $tabla[] = $fila;
        }

        $this->info('=== Equipos nuevos por liga y temporada ===');
        $this->line('"de abajo": ascendidos de la división de abajo (los únicos que cambia la variante). "arriba": descendidos de la '
            .'división de arriba (el modelo también los trata como ascendidos: arrancan en −0.20). Punto de partida medio de la '
            .'variante, ataque / defensa (el oficial es −0.20 / −0.20).');
        $this->table(['Liga', ...array_map(fn ($a) => $a.'/'.substr((string) ($a + 1), 2), $anios)], $tabla);
    }

    // El método oficial recalculado aquí debe dar lo mismo que el examen guardado (examen_opciones)
    private function comprobar(array $partidos): void
    {
        $guardado = DB::table('examen_opciones')->where(['variante' => 'oficial', 'mercado' => '1x2'])
            ->whereIn('competition_id', array_unique(array_column($partidos, 'competition_id')))
            ->get(['fixture_id', 'opcion', 'probabilidad'])->groupBy('fixture_id');
        $maxima = 0.0;
        $comparados = 0;

        foreach ($partidos as $x) {
            if ($g = $guardado[$x['fixture_id']] ?? null) {
                $p = $g->pluck('probabilidad', 'opcion');
                $maxima = max($maxima, abs($p['local'] - $x['oficial']['1x2'][0]), abs($p['empate'] - $x['oficial']['1x2'][1]), abs($p['visita'] - $x['oficial']['1x2'][2]));
                $comparados++;
            }
        }

        $this->newLine();
        $this->line(sprintf('Comprobación: el método oficial recalculado contra el examen guardado, %s partidos: diferencia máxima en el 1X2 %.6f.',
            number_format($comparados), $maxima));
    }

    // Brier 1X2 y de goles (más de 1.5, 2.5 y 3.5) y acierto del favorito, por periodo y tramo
    private function brier(array $partidos): void
    {
        $tabla = [];

        foreach (self::PERIODOS as $periodo => $nombre) {
            foreach (['todo' => null, ...self::TRAMOS] as $tramo => $limites) {
                $grupo = array_filter($partidos, fn ($x) => $x['periodo'] === $periodo
                    && (! $limites || ($x['jornada'] >= $limites[0] && $x['jornada'] <= $limites[1])));

                if (! $grupo) {
                    continue;
                }

                $fila = [$tramo === 'todo' ? "{$nombre}\nTODA LA TEMPORADA" : "  jornadas {$tramo}", count($grupo)];

                foreach (['1x2' => [self::class, 'brier1x2'], 'goles' => [self::class, 'brierGoles']] as $medida) {
                    [$o, $v, $mejora] = $this->comparar($grupo, $medida);
                    $fila[] = sprintf("%.4f → %.4f\n%s", $o[0], $v[0], $this->mejora($mejora));
                }

                $favorito = fn ($cual) => self::media(array_map(fn ($x) => [self::favoritoAcierta($x, $cual), 1], $grupo));
                [$fo, $fv] = [$favorito('oficial'), $favorito('variante')];
                $fila[] = sprintf('%.1f → %.1f %%', 100 * $fo[0], 100 * $fv[0]);
                $tabla[] = $fila;
            }
        }

        $this->newLine();
        $this->info('=== Partidos con un ascendido de la división de abajo: oficial → variante ===');
        $this->line('Mejora = Brier oficial − Brier variante (positivo: la variante es mejor), ± '.$this->z.' errores estándar por partido. '
            .'Jornada = partido número N del ascendido en la temporada.');
        $this->table(['Periodo / tramo', 'Partidos', 'Brier 1X2', 'Brier goles (más de 1.5, 2.5, 3.5)', 'Acierta el favorito'], $tabla);
    }

    // ¿Rinden los ascendidos más o menos de lo que dice cada método?
    private function dijoContraPaso(array $partidos): void
    {
        $tabla = [];

        foreach (self::PERIODOS as $periodo => $nombre) {
            foreach (['todo' => null, ...self::TRAMOS] as $tramo => $limites) {
                $grupo = array_filter($partidos, fn ($x) => $x['periodo'] === $periodo
                    && (! $limites || ($x['jornada'] >= $limites[0] && $x['jornada'] <= $limites[1])));

                if (! $grupo) {
                    continue;
                }

                $fila = [$tramo === 'todo' ? "{$nombre}\nTODA LA TEMPORADA" : "  jornadas {$tramo}", array_sum(array_map(fn ($x) => count($x['ascendidos']), $grupo))];

                foreach (['gana' => fn ($x, $i, $c) => $x[$c]['1x2'][$i === 0 ? 0 : 2], 'pierde' => fn ($x, $i, $c) => $x[$c]['1x2'][$i === 0 ? 2 : 0],
                    'a favor' => fn ($x, $i, $c) => $x[$c]['goles'][$i], 'en contra' => fn ($x, $i, $c) => $x[$c]['goles'][1 - $i]] as $que => $dijo) {
                    $paso = match ($que) {
                        'gana' => fn ($x, $i) => (float) ($x['goles'][$i] > $x['goles'][1 - $i]),
                        'pierde' => fn ($x, $i) => (float) ($x['goles'][$i] < $x['goles'][1 - $i]),
                        'a favor' => fn ($x, $i) => (float) $x['goles'][$i],
                        'en contra' => fn ($x, $i) => (float) $x['goles'][1 - $i],
                    };
                    $suma = fn ($f) => self::media(array_map(fn ($x) => [array_sum(array_map(fn ($i) => $f($x, $i), $x['ascendidos'])), count($x['ascendidos'])], $grupo));
                    [$o, $v, $p] = [$suma(fn ($x, $i) => $dijo($x, $i, 'oficial')), $suma(fn ($x, $i) => $dijo($x, $i, 'variante')), $suma($paso)];
                    // Pasó − dijo la variante, con su margen
                    $dif = self::media(array_map(fn ($x) => [array_sum(array_map(fn ($i) => $paso($x, $i) - $dijo($x, $i, 'variante'), $x['ascendidos'])),
                        count($x['ascendidos'])], $grupo));
                    $fila[] = in_array($que, ['gana', 'pierde'], true)
                        ? sprintf("%.1f / %.1f / %.1f\n(%+.1f ± %.1f)", 100 * $o[0], 100 * $v[0], 100 * $p[0], 100 * $dif[0], 100 * $this->z * $dif[1])
                        : sprintf("%.2f / %.2f / %.2f\n(%+.2f ± %.2f)", $o[0], $v[0], $p[0], $dif[0], $this->z * $dif[1]);
                }

                $tabla[] = $fila;
            }
        }

        $this->newLine();
        $this->info('=== Dijo contra pasó, visto desde el ascendido: oficial / variante / pasó (pasó − variante ± margen) ===');
        $this->line('Positivo: el ascendido rinde mejor de lo que dice la variante. Gana y pierde en %; goles por partido.');
        $this->table(['Periodo / tramo', 'Ascendidos·partidos', 'Gana', 'Pierde', 'Goles a favor', 'Goles en contra'], $tabla);
    }

    private function porLiga(array $partidos): void
    {
        $nombres = Competition::whereIn('id', array_unique(array_column($partidos, 'competition_id')))->pluck('name', 'id');
        $tabla = [];

        foreach ($nombres as $id => $nombre) {
            $fila = [$nombre];

            foreach (array_keys(self::PERIODOS) as $periodo) {
                $grupo = array_filter($partidos, fn ($x) => $x['competition_id'] === $id && $x['periodo'] === $periodo);
                $fila[] = $grupo ? sprintf('%s · %d', $this->mejora($this->comparar($grupo, [self::class, 'brier1x2'])[2]), count($grupo)) : '-';
            }

            $tabla[] = $fila;
        }

        $this->newLine();
        $this->info('=== Por liga (solo para leer): mejora del Brier 1X2 · partidos con ascendido ===');
        $this->table(['Liga', ...array_values(self::PERIODOS)], $tabla);
    }

    // La variante cambia un poco a todos los equipos (se ajustan juntos): los partidos sin ascendido de abajo
    private function resto(array $partidos): void
    {
        $tabla = [];

        foreach (self::PERIODOS as $periodo => $nombre) {
            $grupo = array_filter($partidos, fn ($x) => $x['periodo'] === $periodo);

            if ($grupo) {
                $tabla[] = [$nombre, count($grupo), $this->mejora($this->comparar($grupo, [self::class, 'brier1x2'])[2]),
                    $this->mejora($this->comparar($grupo, [self::class, 'brierGoles'])[2])];
            }
        }

        $this->newLine();
        $this->info('=== Partidos sin ascendido de abajo (la variante casi no los toca) ===');
        $this->table(['Periodo', 'Partidos', 'Mejora Brier 1X2', 'Mejora Brier goles'], $tabla);
    }

    // Regla: se adopta si mejora el Brier en el estudio y no empeora más allá del margen en ningún examen.
    // Se aplica al 1X2 y a los goles, en los partidos con ascendido de abajo, todas las ligas juntas.
    private function regla(array $partidos): void
    {
        $examenes = config('examenes.reglas.ascendidos.examenes');
        $adopta = true;
        $lineas = [];

        foreach (['1X2' => [self::class, 'brier1x2'], 'goles' => [self::class, 'brierGoles']] as $nombre => $medida) {
            $mejora = [];

            foreach (array_keys(self::PERIODOS) as $periodo) {
                $grupo = array_filter($partidos, fn ($x) => $x['periodo'] === $periodo);
                $mejora[$periodo] = $grupo ? $this->comparar($grupo, $medida)[2] : null;
            }

            $estudio = $mejora['estudio'] && $mejora['estudio'][0] > 0;
            $empeora = array_filter($examenes, fn ($e) => ! $mejora[$e] || $mejora[$e][0] + $this->z * $mejora[$e][1] < 0);
            $adopta = $adopta && $estudio && ! $empeora;
            $lineas[] = sprintf('%s: estudio %s; %s.', $nombre, $estudio ? 'mejora' : 'NO mejora',
                $empeora ? 'empeora más allá del margen en '.implode(' y ', array_map(fn ($e) => self::PERIODOS[$e], $empeora)) : 'ningún examen empeora más allá del margen');
        }

        $this->newLine();
        $this->info('=== Regla "ascendidos" ===');
        $this->line('Se adopta si mejora el Brier en el estudio y no empeora (más allá del margen) en ningún examen; 1X2 y goles.');

        foreach ($lineas as $linea) {
            $this->line('  '.$linea);
        }

        $adopta
            ? $this->info('Según la regla: SE ADOPTA (para una versión nueva del modelo; ahora no se cambia nada).')
            : $this->warn('Según la regla: NO SE ADOPTA.');
    }

    // [[Brier oficial, se], [Brier variante, se], [mejora, se]] con $medida(partido, 'oficial' | 'variante')
    private function comparar(array $grupo, callable $medida): array
    {
        $uno = fn ($cual) => self::media(array_map(fn ($x) => [$medida($x, $cual), 1], $grupo));

        return [$uno('oficial'), $uno('variante'), self::media(array_map(fn ($x) => [$medida($x, 'oficial') - $medida($x, 'variante'), 1], $grupo))];
    }

    private function mejora(array $m): string
    {
        $margen = $this->z * $m[1];
        $veredicto = match (true) {
            $m[0] - $margen > 0 => 'MEJOR',
            $m[0] + $margen < 0 => 'PEOR',
            default => 'igual',
        };

        return sprintf('%+.4f ± %.4f %s', $m[0], $margen, $veredicto);
    }

    // Brier 1X2 de un partido (suma de las tres opciones)
    public static function brier1x2(array $x, string $cual): float
    {
        $resultado = $x['goles'][0] <=> $x['goles'][1];
        $pasa = [$resultado > 0, $resultado === 0, $resultado < 0];

        return array_sum(array_map(fn ($p, $y) => ($p - (int) $y) ** 2, $x[$cual]['1x2'], $pasa));
    }

    // Brier medio de más de 1.5, 2.5 y 3.5 (el de "menos" es el mismo)
    public static function brierGoles(array $x, string $cual): float
    {
        $total = array_sum($x['goles']);

        return array_sum(array_map(fn ($p, $linea) => ($p - (int) ($total > $linea)) ** 2, $x[$cual]['mas'], self::LINEAS)) / count(self::LINEAS);
    }

    private static function favoritoAcierta(array $x, string $cual): float
    {
        $p = $x[$cual]['1x2'];
        $favorito = array_keys($p, max($p))[0];
        $resultado = $x['goles'][0] <=> $x['goles'][1];

        return (float) ($favorito === [1 => 0, 0 => 1, -1 => 2][$resultado]);
    }

    // Media agrupada por partido: $filas = [[suma del partido, cuántos], ...] → [media, error estándar]
    public static function media(array $filas): array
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
}
