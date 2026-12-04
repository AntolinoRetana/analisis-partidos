<?php

namespace App\Console\Commands;

use App\Futbol\Examen\MedidasDelExamen;
use App\Futbol\Examen\ModeloCongelado;
use App\Futbol\Examen\SenalesDelExamen;
use App\Services\Presentacion\TiposDeMercado;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// Fase 4, paso 7: el nivel oficial (A, sin señales) contra el nivel con señales (B) en estudio y exámenes, y la regla
// de config/examenes.php ('senales'). Solo mide: no cambia el modelo ni la escala.
class ExamenDeSenales extends Command
{
    protected $signature = 'examen:senales {--recontar : Volver a contar desde cero las señales de cada opción (~30 minutos)}';

    protected $description = 'Señales de patrones: nivel sin señales contra nivel con señales (Fase 4; no cambia nada)';

    private const PERIODOS = ['estudio' => 'Estudio', 'examen_1' => 'Examen 1 (2024/25)', 'examen_2' => 'Examen 2 (2025/26)'];

    private const NIVELES = ['alta' => 'Alta', 'media_alta' => 'Media-alta', 'media' => 'Media', 'baja' => 'Baja'];

    private const NOMBRES_DE_SENAL = ['temporada_local' => 'Temporada del local', 'temporada_visita' => 'Temporada de la visita',
        'ultimos_local' => 'Últimos 5 del local', 'ultimos_visita' => 'Últimos 5 de la visita', 'h2h' => 'H2H'];

    private const BANDAS = ['55-65', '65-75', '75-85', '85 o más'];

    private float $z;

    public function handle(SenalesDelExamen $senales, MedidasDelExamen $medidas): int
    {
        if (! DB::table('examen_opciones')->exists()) {
            $this->error('No hay exámenes guardados. Corre primero: php artisan examen:correr');

            return self::FAILURE;
        }

        // Cuenta lo que falte (todo la primera vez; si se cortó, sigue donde quedó)
        $faltan = $this->option('recontar') ? null : $senales->faltan()->count();

        // Contar usa la escala de confianza actual: solo con el modelo congelado. Consultar lo contado, sí.
        if ($faltan !== 0 && $rechazo = ModeloCongelado::rechazo()) {
            $this->error($rechazo);

            return self::FAILURE;
        }

        if ($faltan === 0 && $aviso = ModeloCongelado::aviso()) {
            $this->warn($aviso);
        }

        if ($faltan !== 0) {
            $this->line(($faltan === null ? 'Contando desde cero' : "Faltan {$faltan} partidos").': señales de cada opción de 55 % o más '
                .'(~43 ms por partido, sin consultas)…');
            [$opciones] = $senales->recontar((bool) $this->option('recontar'), fn ($hechos, $total) => $hechos % 5000 === 0 || $hechos === $total
                ? $this->line("  {$hechos} de {$total} partidos") : null);
            $this->line("{$opciones} opciones contadas.");
        }

        $this->z = config('examenes.errores_estandar');
        $this->comprobacion();
        $this->cambios();
        $this->porTipo();
        $this->porMotivo($medidas);
        $this->porSenal($medidas);
        $this->bajanYQuedan($medidas);
        $this->calibracion($medidas);
        $brier = $this->brier($senales);
        $this->regla($brier);

        return self::SUCCESS;
    }

    private const COMPARA = 'variante = \'oficial\' AND '.SenalesDelExamen::CON_NIVEL;

    // El nivel con señales guardado por el motor debe ser el menor entre el oficial y el de las señales recontadas
    private function comprobacion(): void
    {
        $total = DB::table('examen_senales')->count();
        $bien = DB::table('examen_senales')->where('coincide', true)->count();
        $opciones = DB::table('examen_opciones')->whereRaw(self::COMPARA)->count();

        $this->newLine();
        $this->line("Comprobación: {$total} de {$opciones} opciones de 55 % o más recontadas; en {$bien} el nivel con señales guardado "
            .'es el menor entre el oficial y el de las señales'.($bien === $total ? ' (todas).' : ' — REVISAR '.($total - $bien).'.'));
        $this->line("Las señales solo pueden bajar el nivel (B = el menor entre el nivel por probabilidad y el nivel por señales): ninguna opción sube. Margen: ± {$this->z} errores estándar, agrupando por partido.");
    }

    private function cambios(): void
    {
        $filas = DB::table('examen_opciones')->whereRaw(self::COMPARA)
            ->selectRaw('periodo, nivel, nivel_senales, COUNT(*) AS n')->groupBy('periodo', 'nivel', 'nivel_senales')->get();
        $totales = $filas->groupBy('periodo')->map->sum('n');
        $pasos = $filas->map(fn ($f) => $f->nivel === $f->nivel_senales ? 'Sin cambio' : self::NIVELES[$f->nivel].' → '.self::NIVELES[$f->nivel_senales])
            ->unique()->sort(fn ($a, $b) => $a === 'Sin cambio' ? -1 : ($b === 'Sin cambio' ? 1 : strcmp($a, $b)))->values();
        $tabla = [];

        foreach ($pasos as $paso) {
            $fila = [$paso];

            foreach (array_keys(self::PERIODOS) as $p) {
                $n = $filas->where('periodo', $p)->filter(fn ($f) => ($f->nivel === $f->nivel_senales ? 'Sin cambio'
                    : self::NIVELES[$f->nivel].' → '.self::NIVELES[$f->nivel_senales]) === $paso)->sum('n');
                $fila[] = sprintf('%s (%.1f %%)', number_format($n), 100 * $n / max(1, $totales[$p] ?? 0));
            }

            $tabla[] = $fila;
        }

        $tabla[] = ['Total de opciones de 55 %+', ...array_map(fn ($p) => number_format($totales[$p] ?? 0), array_keys(self::PERIODOS))];

        $this->newLine();
        $this->info('=== Cuántas opciones cambian de nivel por las señales (oficial → con señales) ===');
        $this->table(['Cambio', ...array_values(self::PERIODOS)], $tabla);
    }

    private function porTipo(): void
    {
        $filas = DB::table('examen_opciones')->whereRaw(self::COMPARA)
            ->selectRaw(MedidasDelExamen::TIPO.' AS tipo, periodo, COUNT(*) AS n, SUM(CASE WHEN nivel_senales <> nivel THEN 1 ELSE 0 END) AS bajan')
            ->groupByRaw(MedidasDelExamen::TIPO.', periodo')->get()->keyBy(fn ($f) => "{$f->tipo}|{$f->periodo}");
        $tabla = [];

        foreach (TiposDeMercado::TIPOS as $tipo => $nombre) {
            if (! isset($filas["{$tipo}|estudio"])) {
                continue;
            }

            $tabla[] = [$nombre, ...array_map(function ($p) use ($filas, $tipo) {
                $f = $filas["{$tipo}|{$p}"] ?? null;

                return $f ? sprintf('%s de %s (%.1f %%)', number_format($f->bajan), number_format($f->n), 100 * $f->bajan / $f->n) : '-';
            }, array_keys(self::PERIODOS))];
        }

        $this->newLine();
        $this->info('=== Opciones que bajan de nivel por las señales, por tipo de mercado ===');
        $this->table(['Tipo', ...array_values(self::PERIODOS)], $tabla);
    }

    // Por qué bajan: qué nivel dieron las señales
    private function porMotivo(MedidasDelExamen $medidas): void
    {
        $s = '(SELECT s.%s FROM examen_senales s WHERE s.examen_opcion_id = examen_opciones.id)';
        $motivo = 'CASE WHEN nivel_senales = nivel THEN \'0\''
            .' WHEN '.sprintf($s, 'lecturas').' = \'-----\' THEN \'1\''
            .' WHEN nivel_senales = \'media_alta\' THEN \'2\''
            .' WHEN nivel_senales = \'media\' THEN \'3\' ELSE \'4\' END';
        $nombres = ['0' => 'No bajan', '1' => 'Sin señales con muestra: impiden Alta', '2' => 'Mayoría a favor, alguna en contra: impiden Alta',
            '3' => 'Mezcladas: bajan a Media', '4' => 'Más en contra que a favor: bajan a Baja'];
        $filas = collect($medidas->medir(['motivo' => $motivo, 'periodo' => 'periodo'], SenalesDelExamen::CON_NIVEL))
            ->keyBy(fn ($f) => "{$f['motivo']}|{$f['periodo']}");

        $this->newLine();
        $this->info('=== Por qué bajan (qué dicen las señales): dijo / pasó en %, pasó − dijo ± margen, opciones ===');
        $this->table(['Motivo', ...array_values(self::PERIODOS)], array_map(fn ($m, $nombre) => [$nombre,
            ...array_map(fn ($p) => $this->dijoPaso($filas["{$m}|{$p}"] ?? null), array_keys(self::PERIODOS))], array_keys($nombres), $nombres));
    }

    // Cada señal por separado: las opciones con esa señal en contra y a favor, ¿pasan lo que dijo el modelo?
    private function porSenal(MedidasDelExamen $medidas): void
    {
        $tabla = [];

        foreach (SenalesDelExamen::CLAVES as $i => $clave) {
            $letra = 'SUBSTR((SELECT s.lecturas FROM examen_senales s WHERE s.examen_opcion_id = examen_opciones.id), '.($i + 1).', 1)';
            $filas = collect($medidas->medir(['lectura' => $letra, 'periodo' => 'periodo'], SenalesDelExamen::CON_NIVEL))
                ->keyBy(fn ($f) => "{$f['lectura']}|{$f['periodo']}");

            foreach (['C' => 'en contra', 'F' => 'a favor', 'N' => 'neutral'] as $l => $nombre) {
                $tabla[] = [self::NOMBRES_DE_SENAL[$clave], $nombre,
                    ...array_map(fn ($p) => $this->dijoPaso($filas["{$l}|{$p}"] ?? null), array_keys(self::PERIODOS))];
            }
        }

        $this->newLine();
        $this->info('=== Cada señal: opciones con la señal en contra, a favor o neutral (dijo / pasó, pasó − dijo ± margen) ===');
        $this->line('En contra: la frecuencia de la señal está 15 puntos o más por debajo de la probabilidad del modelo. Si la señal avisa, '
            .'"en contra" debería pasar menos de lo que dijo y "a favor" más.');
        $this->table(['Señal', 'Lectura', ...array_values(self::PERIODOS)], $tabla);
    }

    // Las que bajarían contra las que no, a probabilidad parecida (por banda)
    private function bajanYQuedan(MedidasDelExamen $medidas): void
    {
        $baja = "CASE WHEN nivel_senales <> nivel THEN 'bajan' ELSE 'quedan' END";
        $banda = "CASE WHEN probabilidad < 0.65 THEN '55-65' WHEN probabilidad < 0.75 THEN '65-75' WHEN probabilidad < 0.85 THEN '75-85' ELSE '85 o más' END";
        $total = collect($medidas->medir(['cambia' => $baja, 'periodo' => 'periodo'], SenalesDelExamen::CON_NIVEL))->keyBy(fn ($f) => "{$f['cambia']}|{$f['periodo']}");
        $porBanda = collect($medidas->medir(['cambia' => $baja, 'banda' => $banda, 'periodo' => 'periodo'], SenalesDelExamen::CON_NIVEL))
            ->keyBy(fn ($f) => "{$f['cambia']}|{$f['banda']}|{$f['periodo']}");
        $favor = "CASE WHEN (SELECT s.contra FROM examen_senales s WHERE s.examen_opcion_id = examen_opciones.id) > 0 THEN 'alguna en contra'"
            ." WHEN (SELECT s.favor FROM examen_senales s WHERE s.examen_opcion_id = examen_opciones.id) > 0 THEN 'a favor' ELSE 'ni a favor ni en contra' END";
        $aFavor = collect($medidas->medir(['lectura' => $favor, 'periodo' => 'periodo'], SenalesDelExamen::CON_NIVEL))->keyBy(fn ($f) => "{$f['lectura']}|{$f['periodo']}");
        $tabla = [];

        foreach (['todas', ...self::BANDAS] as $b) {
            foreach (['bajan' => 'Bajarían', 'quedan' => 'Quedan igual'] as $g => $nombre) {
                $fila = [$b === 'todas' ? 'Todas' : "{$b} %", $nombre];

                foreach (array_keys(self::PERIODOS) as $p) {
                    $fila[] = $this->dijoPaso($b === 'todas' ? ($total["{$g}|{$p}"] ?? null) : ($porBanda["{$g}|{$b}|{$p}"] ?? null));
                }

                $tabla[] = $fila;
            }

            // Diferencia de "pasó − dijo" entre las que bajarían y las que quedan
            $fila = ['', 'Bajarían − quedan'];

            foreach (array_keys(self::PERIODOS) as $p) {
                $x = $b === 'todas' ? ($total["bajan|{$p}"] ?? null) : ($porBanda["bajan|{$b}|{$p}"] ?? null);
                $y = $b === 'todas' ? ($total["quedan|{$p}"] ?? null) : ($porBanda["quedan|{$b}|{$p}"] ?? null);
                $fila[] = $x && $y ? $this->diferencia($x['diferencia'] - $y['diferencia'], sqrt($x['diferencia_se'] ** 2 + $y['diferencia_se'] ** 2)) : '-';
            }

            $tabla[] = $fila;
        }

        $this->newLine();
        $this->info('=== Las que las señales bajarían: ¿pasan menos de lo que dice su probabilidad? ===');
        $this->line('Si las señales avisan bien, "Bajarían − quedan" es negativo (las bajadas fallan más a probabilidad parecida).');
        $this->table(['Probabilidad', 'Opciones', ...array_values(self::PERIODOS)], $tabla);

        $this->newLine();
        $this->info('=== Las que subirían: con esta regla ninguna sube. Las que tienen señales a favor y ninguna en contra, ¿pasan más? ===');
        $this->table(['Señales', ...array_values(self::PERIODOS)], array_map(fn ($g) => [ucfirst($g),
            ...array_map(fn ($p) => $this->dijoPaso($aFavor["{$g}|{$p}"] ?? null), array_keys(self::PERIODOS))], ['a favor', 'ni a favor ni en contra', 'alguna en contra']));
    }

    // Calibración por nivel de las dos versiones
    private function calibracion(MedidasDelExamen $medidas): void
    {
        $a = collect($medidas->medir(['nivel' => 'nivel', 'periodo' => 'periodo'], SenalesDelExamen::CON_NIVEL))->keyBy(fn ($f) => "{$f['nivel']}|{$f['periodo']}");
        $b = collect($medidas->medir(['nivel_b' => 'nivel_senales', 'periodo' => 'periodo'], SenalesDelExamen::CON_NIVEL))->keyBy(fn ($f) => "{$f['nivel_b']}|{$f['periodo']}");
        $tabla = [];

        foreach (self::NIVELES as $nivel => $nombre) {
            foreach (['A (oficial)' => $a, 'B (con señales)' => $b] as $version => $filas) {
                $tabla[] = [$nombre, $version, ...array_map(fn ($p) => $this->dijoPaso($filas["{$nivel}|{$p}"] ?? null, true), array_keys(self::PERIODOS))];
            }
        }

        $this->newLine();
        $this->info('=== Calibración por nivel de las dos versiones (opciones de 55 % o más): dijo / pasó, pasó − dijo, opciones, Brier ===');
        $this->table(['Nivel', 'Versión', ...array_values(self::PERIODOS)], $tabla);
    }

    // Brier con nivel (como confianza:control de la Fase 3): la regla compara B contra A
    private function brier(SenalesDelExamen $senales): array
    {
        $resultado = [];
        $tabla = [];

        foreach (self::PERIODOS as $p => $nombre) {
            $filas = $senales->brierConNivel($p);

            if ($filas === []) {
                continue;
            }

            [$sin] = SenalesDelExamen::porOpcion($filas, fn ($f) => $f['s0']);
            [$a] = SenalesDelExamen::porOpcion($filas, fn ($f) => $f['sa']);
            [$b] = SenalesDelExamen::porOpcion($filas, fn ($f) => $f['sb']);
            // A favor de B: Brier de A − Brier de B (positivo: las señales mejoran)
            [$dif, $se] = SenalesDelExamen::porOpcion($filas, fn ($f) => $f['sa'] - $f['sb']);
            [$difA, $seA] = SenalesDelExamen::porOpcion($filas, fn ($f) => $f['s0'] - $f['sa']);
            $resultado[$p] = [$dif, $se];

            $tabla[] = [$nombre.($p === 'estudio' ? ' (mitades)' : ''), number_format(array_sum(array_column($filas, 'n'))), sprintf('%.5f', $sin),
                sprintf('%.5f (%s)', $a, $this->diferencia($difA, $seA, 5)), sprintf('%.5f', $b), $this->diferencia($dif, $se, 5).' '.$this->quien($dif, $se)];
        }

        $this->newLine();
        $this->info('=== ¿Saber el nivel mejora el pronóstico? Brier con la probabilidad corregida por tipo, banda y nivel ===');
        $this->line('Como en confianza:control: la corrección de cada casilla se aprende con el estudio (en el estudio, con la otra mitad de '
            .'los partidos) y se prueba en el periodo. Más bajo es mejor.');
        $this->table(['Periodo', 'Opciones', 'Sin nivel', 'A (oficial) y su mejora sobre "sin nivel"', 'B (con señales)', 'B contra A (positivo: B mejor)'], $tabla);

        return $resultado;
    }

    private function regla(array $brier): void
    {
        $examenes = config('examenes.reglas.senales.examenes');
        $ganan = array_filter($examenes, fn ($e) => isset($brier[$e]) && $brier[$e][0] - $this->z * $brier[$e][1] > 0);

        $this->newLine();
        $this->info('=== Regla (config/examenes.php, "senales") ===');
        $this->line('Las señales se encienden solo si B le gana a A en el Brier en los dos exámenes, con un margen que no cruce cero.');

        foreach ($examenes as $e) {
            $this->line(sprintf('  %s: B contra A %s → %s.', self::PERIODOS[$e], isset($brier[$e]) ? $this->diferencia(...$brier[$e], decimales: 5) : 'sin datos',
                in_array($e, $ganan, true) ? 'B GANA' : 'B no gana'));
        }

        count($ganan) === count($examenes)
            ? $this->info('Veredicto: las señales SE ENCIENDEN (confianza.senales_bajan = true en la próxima versión del modelo).')
            : $this->warn('Veredicto: las señales NO se encienden. Quedan solo como información (confianza.senales_bajan = false).');
    }

    private function dijoPaso(?array $f, bool $conBrier = false): string
    {
        return $f ? sprintf('%.1f / %.1f (%+.1f ± %.1f) · %s', 100 * $f['dijo'], 100 * $f['paso'], 100 * $f['diferencia'],
            100 * $this->z * $f['diferencia_se'], number_format($f['opciones'])).($conBrier ? sprintf(' · %.4f', $f['brier']) : '') : '-';
    }

    private function diferencia(float $valor, float $se, int $decimales = 1): string
    {
        $escala = $decimales === 1 ? 100 : 1;

        return sprintf("%+.{$decimales}f ± %.{$decimales}f", $escala * $valor, $escala * $this->z * $se);
    }

    private function quien(float $aFavor, float $se): string
    {
        $margen = $this->z * $se;

        return match (true) {
            is_nan($margen) => 'igual',
            $aFavor - $margen > 0 => 'B MEJOR',
            $aFavor + $margen < 0 => 'A MEJOR',
            default => 'igual',
        };
    }
}
