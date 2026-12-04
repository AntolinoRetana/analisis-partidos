<?php

namespace App\Console\Commands;

use App\Futbol\Examen\GruposDelExamen;
use App\Futbol\Examen\MedidasDelExamen;
use App\Futbol\Examen\ModeloCongelado;
use App\Services\Presentacion\TiposDeMercado;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// Fase 4, paso 4: el modelo contra "lo normal" de la liga (lo que pasa normalmente en la liga), en las mismas
// opciones. Solo lee examen_opciones (sin cuotas); no cambia nada.
class ExamenContraLoNormal extends Command
{
    protected $signature = 'examen:contra-normal';

    protected $description = 'El modelo contra "lo normal" de la liga en estudio y exámenes (Fase 4; no cambia nada)';

    private const PERIODOS = ['estudio' => 'Estudio', 'examen_1' => 'Examen 1 (2024/25)', 'examen_2' => 'Examen 2 (2025/26)'];

    private const NIVELES = ['alta' => 'Alta', 'media_alta' => 'Media-alta', 'media' => 'Media', 'baja' => 'Baja (50-55 %)'];

    private const LINEAS_DE_GOLES = ['mas_1.5', 'menos_1.5', 'mas_2.5', 'menos_2.5', 'mas_3.5', 'menos_3.5'];

    private const VEREDICTOS = ['gana' => 'GANA', 'igual' => 'igual', 'pierde' => 'PIERDE', 'pocos' => 'pocos datos'];

    private float $z;

    public function handle(MedidasDelExamen $medidas): int
    {
        // Solo lee lo guardado: con otro modelo avisa y sigue
        if ($aviso = ModeloCongelado::aviso()) {
            $this->warn($aviso);
        }

        if (! DB::table('examen_opciones')->exists()) {
            $this->error('No hay exámenes guardados. Corre primero: php artisan examen:correr');

            return self::FAILURE;
        }

        $this->z = config('examenes.errores_estandar');
        $this->line('Mejora = Brier de lo normal − Brier del modelo, en las mismas opciones (positivo: el modelo le gana). '
            ."Margen: ± {$this->z} errores estándar, agrupando por partido. GANA / PIERDE: el margen no cruza cero; igual: sí lo cruza; "
            .'pocos datos: menos de '.config('examenes.opciones_minimas').' opciones.');

        $porGrupo = $this->porGrupo($medidas);
        $porLado = $this->porLado($medidas);
        $this->porNivel($medidas);
        $this->franjas($medidas);
        $this->golesPorLinea($medidas);
        $this->dondeNoLeGana($porGrupo, $porLado);

        return self::SUCCESS;
    }

    // Por grupo de ligas y tipo de mercado
    private function porGrupo(MedidasDelExamen $medidas): array
    {
        $filas = collect($medidas->contraLoNormal(['grupo' => 'grupo', 'tipo' => MedidasDelExamen::TIPO, 'periodo' => 'periodo']))
            ->keyBy(fn ($f) => "{$f['grupo']}|{$f['tipo']}|{$f['periodo']}");

        foreach ([...array_keys(config('examenes.grupos')), 'copas'] as $grupo) {
            $tabla = [];

            foreach (TiposDeMercado::TIPOS as $tipo => $nombre) {
                $celdas = array_map(fn ($p) => $this->celda($filas["{$grupo}|{$tipo}|{$p}"] ?? null), array_keys(self::PERIODOS));

                if (array_filter($celdas, fn ($c) => $c !== '-')) {
                    $tabla[] = [$nombre, ...$celdas];
                }
            }

            if ($tabla) {
                $this->newLine();
                $this->info('=== '.GruposDelExamen::nombre($grupo).': mejora sobre lo normal ± margen (mejora en %) ===');
                $this->table(['Tipo', ...array_values(self::PERIODOS)], $tabla);
            }
        }

        return $filas->all();
    }

    // Cada tipo separado por lado, todas las ligas y copas juntas
    private function porLado(MedidasDelExamen $medidas): array
    {
        $filas = collect($medidas->contraLoNormal(['tipo' => MedidasDelExamen::TIPO, 'lado' => MedidasDelExamen::LADO, 'periodo' => 'periodo']))
            ->keyBy(fn ($f) => "{$f['tipo']}|{$f['lado']}|{$f['periodo']}");
        $tabla = [];

        foreach ($this->lados($filas) as [$tipo, $lado]) {
            $fila = [TiposDeMercado::TIPOS[$tipo] ?? $tipo, self::nombreDelLado($lado)];

            foreach (array_keys(self::PERIODOS) as $p) {
                $f = $filas["{$tipo}|{$lado}|{$p}"] ?? null;
                $fila[] = $f ? $this->celda($f)."\n".sprintf('dijo %.1f · normal %.1f · pasó %.1f · %s', 100 * $f['dijo'], 100 * $f['normal'],
                    100 * $f['paso'], number_format($f['opciones'])) : '-';
            }

            $tabla[] = $fila;
        }

        $this->newLine();
        $this->info('=== Por lado (todas las ligas y copas): mejora ± margen; dijo, lo normal y pasó en %; opciones ===');
        $this->table(['Tipo', 'Lado', ...array_values(self::PERIODOS)], $tabla);

        return $filas->all();
    }

    private function porNivel(MedidasDelExamen $medidas): void
    {
        $filas = collect($medidas->contraLoNormal(['nivel' => 'nivel', 'periodo' => 'periodo'], "nivel IN ('alta', 'media_alta', 'media')"))
            ->keyBy(fn ($f) => "{$f['nivel']}|{$f['periodo']}");
        $tabla = [];

        foreach (array_slice(self::NIVELES, 0, 3) as $nivel => $nombre) {
            $fila = [$nombre];

            foreach (array_keys(self::PERIODOS) as $p) {
                $f = $filas["{$nivel}|{$p}"] ?? null;
                $fila[] = $f ? sprintf("Brier %.4f contra %.4f\n%s\ndijo %.1f · normal %.1f · pasó %.1f · %s", $f['brier'], $f['normal_brier'], $this->celda($f),
                    100 * $f['dijo'], 100 * $f['normal'], 100 * $f['paso'], number_format($f['opciones'])) : '-';
            }

            $tabla[] = $fila;
        }

        $this->newLine();
        $this->info('=== Por nivel (todas las ligas y copas): Brier del modelo contra lo normal, mejora, y dijo / normal / pasó ===');
        $this->table(['Nivel', ...array_values(self::PERIODOS)], $tabla);
    }

    // Franjas de "sobre lo normal" (probabilidad del modelo − lo normal), con las opciones de 55 % o más
    private function franjas(MedidasDelExamen $medidas): void
    {
        $bandas = config('historial.bandas_sobre');
        $casos = ["WHEN probabilidad - lo_normal < {$bandas[0]} THEN '0 menos de ".(100 * $bandas[0])."'"];

        foreach ($bandas as $i => $desde) {
            $hasta = $bandas[$i + 1] ?? null;
            $nombre = ($i + 1).' '.(100 * $desde).($hasta === null ? ' o más' : ' a '.(100 * $hasta));
            $casos[] = $hasta === null ? "ELSE '{$nombre}'" : "WHEN probabilidad - lo_normal < {$hasta} THEN '{$nombre}'";
        }

        $filas = collect($medidas->contraLoNormal(['banda' => 'CASE '.implode(' ', $casos).' END', 'periodo' => 'periodo'], 'probabilidad >= 0.55'))
            ->keyBy(fn ($f) => "{$f['banda']}|{$f['periodo']}");
        $tabla = [];

        foreach ($filas->pluck('banda')->unique()->sort() as $banda) {
            $fila = [substr($banda, 2).' puntos'];

            foreach (array_keys(self::PERIODOS) as $p) {
                $f = $filas["{$banda}|{$p}"] ?? null;
                $fila[] = $f ? sprintf('dijo %.1f · normal %.1f · pasó %.1f (%+.1f ± %.1f) · %s', 100 * $f['dijo'], 100 * $f['normal'], 100 * $f['paso'],
                    100 * $f['diferencia'], 100 * $this->z * $f['diferencia_se'], number_format($f['opciones'])) : '-';
            }

            $tabla[] = $fila;
        }

        $this->newLine();
        $this->info('=== Sobre lo normal (opciones de 55 % o más): dijo, lo normal y pasó en %, pasó − dijo ± margen, opciones ===');
        $this->table(['Sobre lo normal', ...array_values(self::PERIODOS)], $tabla);
    }

    // Goles totales: opciones y acierto por línea y nivel (la línea 0.5 no es un mercado del modelo)
    private function golesPorLinea(MedidasDelExamen $medidas): void
    {
        $niveles = collect($medidas->contraLoNormal(['opcion' => 'opcion', 'nivel' => 'nivel', 'periodo' => 'periodo'], "mercado = 'goles'"))
            ->keyBy(fn ($f) => "{$f['opcion']}|{$f['nivel']}|{$f['periodo']}");
        $total = collect($medidas->contraLoNormal(['opcion' => 'opcion', 'periodo' => 'periodo'], "mercado = 'goles'"))
            ->keyBy(fn ($f) => "{$f['opcion']}|{$f['periodo']}");

        foreach (self::PERIODOS as $p => $nombreDelPeriodo) {
            $tabla = [];

            foreach (self::LINEAS_DE_GOLES as $linea) {
                $fila = [self::nombreDeLinea($linea)];

                foreach (array_keys(self::NIVELES) as $nivel) {
                    $f = $niveles["{$linea}|{$nivel}|{$p}"] ?? null;
                    $fila[] = $f ? sprintf('%s · %.1f / %.1f', number_format($f['opciones']), 100 * $f['dijo'], 100 * $f['paso']) : '-';
                }

                $fila[] = $this->celda($total["{$linea}|{$p}"] ?? null);
                $tabla[] = $fila;
            }

            $this->newLine();
            $this->info("=== Goles totales, {$nombreDelPeriodo}: opciones · dijo / pasó en % por nivel, y mejora sobre lo normal ===");
            $this->table(['Línea', ...array_values(self::NIVELES), 'Contra lo normal'], $tabla);
        }

        $this->line('Solo se guarda el lado de 50 % o más de cada línea: "menos de 1.5" y "más de 3.5" casi nunca lo son. '
            .'Más de 0.5 no es un mercado del modelo.');
    }

    // Resumen claro: dónde el modelo no le gana a lo normal (igual o pierde) en algún periodo
    private function dondeNoLeGana(array $porGrupo, array $porLado): void
    {
        $this->newLine();
        $this->info('=== Dónde el modelo NO le gana a lo normal (igual o pierde en algún periodo) ===');

        $porTipo = [];

        foreach ($porGrupo as $f) {
            if (MedidasDelExamen::veredicto($f) !== 'gana') {
                $porTipo[] = [GruposDelExamen::nombre($f['grupo']), TiposDeMercado::TIPOS[$f['tipo']] ?? $f['tipo'],
                    self::PERIODOS[$f['periodo']], $this->celda($f), number_format($f['opciones'])];
            }
        }

        $this->line('Por grupo de ligas y tipo de mercado:');
        $porTipo ? $this->table(['Grupo', 'Tipo', 'Periodo', 'Mejora', 'Opciones'], $porTipo) : $this->line('  ninguno: gana en todos.');

        $lados = [];
        $pocos = [];

        foreach ($porLado as $f) {
            if (MedidasDelExamen::veredicto($f) === 'pocos') {
                $pocos[] = (TiposDeMercado::TIPOS[$f['tipo']] ?? $f['tipo']).': '.self::nombreDelLado($f['lado']);
            } elseif (MedidasDelExamen::veredicto($f) !== 'gana') {
                $lados[] = [TiposDeMercado::TIPOS[$f['tipo']] ?? $f['tipo'], self::nombreDelLado($f['lado']), self::PERIODOS[$f['periodo']],
                    $this->celda($f), number_format($f['opciones'])];
            }
        }

        $this->line('Por lado (todas las ligas y copas):');
        $lados ? $this->table(['Tipo', 'Lado', 'Periodo', 'Mejora', 'Opciones'], $lados) : $this->line('  ninguno: gana en todos.');

        if ($pocos) {
            $this->line('Sin veredicto por pocos datos: '.implode(', ', array_unique($pocos)).'.');
        }
    }

    // "+0.0123 ± 0.0040 (+5.1 %) GANA"
    private function celda(?array $f): string
    {
        if (! $f) {
            return '-';
        }

        $margen = $this->z * $f['mejora_se'];

        return sprintf('%+.4f ± %s (%+.1f %%) %s', $f['mejora'], is_finite($margen) ? sprintf('%.4f', $margen) : '?',
            $f['normal_brier'] > 0 ? 100 * $f['mejora'] / $f['normal_brier'] : 0, self::VEREDICTOS[MedidasDelExamen::veredicto($f)]);
    }

    // Lados en el orden de los tipos de la lista
    private function lados($filas): array
    {
        $orden = array_flip(array_keys(TiposDeMercado::TIPOS));

        return $filas->map(fn ($f) => [$f['tipo'], $f['lado']])->unique(fn ($x) => implode('|', $x))
            ->sortBy(fn ($x) => sprintf('%02d|%s', $orden[$x[0]] ?? 99, $x[1]))->values()->all();
    }

    private static function nombreDelLado(string $lado): string
    {
        $palabras = ['si' => 'sí', 'no_marca' => 'no marca', '1x' => '1X', 'x2' => 'X2', 'más' => 'más', 'empate' => 'empate'];

        return implode(' ', array_map(fn ($p) => $palabras[$p] ?? $p, explode(' ', $lado)));
    }

    private static function nombreDeLinea(string $linea): string
    {
        [$lado, $numero] = explode('_', $linea);

        return ($lado === 'mas' ? 'Más de ' : 'Menos de ').$numero;
    }
}
