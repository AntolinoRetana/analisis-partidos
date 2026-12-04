<?php

namespace App\Console\Commands;

use App\Futbol\Examen\GruposDelExamen;
use App\Futbol\Examen\MedidasDelExamen;
use App\Futbol\Examen\ModeloCongelado;
use App\Services\Presentacion\TiposDeMercado;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// Fase 4, paso 3: estudio contra exámenes, por grupo de ligas, por nivel y por tipo de mercado, y las alertas de
// memorización. Solo lee examen_opciones (sin cuotas); no cambia nada.
class ResultadosDelExamen extends Command
{
    protected $signature = 'examen:resultados';

    protected $description = 'Acierto, Brier y "dijo contra pasó" del estudio y los exámenes (Fase 4; no cambia nada)';

    private const PERIODOS = ['estudio' => 'Estudio', 'examen_1' => 'Examen 1 (2024/25)', 'examen_2' => 'Examen 2 (2025/26)'];

    private const NIVELES = ['alta' => 'Alta', 'media_alta' => 'Media-alta', 'media' => 'Media'];

    public function handle(MedidasDelExamen $medidas): int
    {
        $modelos = DB::table('examen_corridas')->selectRaw("version || ' / ' || huella AS modelo")->distinct()->pluck('modelo');

        if ($modelos->isEmpty()) {
            $this->error('No hay exámenes guardados. Corre primero: php artisan examen:correr');

            return self::FAILURE;
        }

        if ($diferencias = ModeloCongelado::diferencias()) {
            $this->warn('Ojo: el modelo actual no es el congelado ('.implode('; ', $diferencias).'). Los resultados son del congelado.');
        }

        $z = config('examenes.errores_estandar');
        $this->line('Modelo examinado: '.$modelos->join(', ').". Margen: ± {$z} errores estándar, agrupando por partido.");

        $this->porGrupo($medidas, $z);
        $this->porNivel($medidas, $z);
        $this->porTipo($medidas, $z);
        $this->alertas($medidas);

        return self::SUCCESS;
    }

    private function porGrupo(MedidasDelExamen $medidas, float $z): void
    {
        $acierto = $medidas->aciertoDelFavorito();
        $brier = collect($medidas->medir(['grupo' => 'grupo', 'periodo' => 'periodo'], "mercado = '1x2'"))->keyBy(fn ($f) => "{$f['grupo']}|{$f['periodo']}");
        $calibracion = collect($medidas->medir(['grupo' => 'grupo', 'periodo' => 'periodo'], 'probabilidad >= 0.55'))->keyBy(fn ($f) => "{$f['grupo']}|{$f['periodo']}");

        foreach ([...array_keys(config('examenes.grupos')), 'copas'] as $grupo) {
            $filas = [];

            foreach (self::PERIODOS as $periodo => $nombre) {
                $c = "{$grupo}|{$periodo}";

                if (! isset($acierto[$c])) {
                    continue;
                }

                [$partidos, $a, $se] = $acierto[$c];
                $b = $brier[$c];
                $k = $calibracion[$c] ?? null;
                $filas[] = [$nombre, $partidos,
                    sprintf('%.1f %% ± %.1f', 100 * $a, 100 * $z * $se),
                    // Brier del 1X2 con las tres opciones (0 es perfecto; decir 33 % a todo da 0.667)
                    sprintf('%.4f ± %.4f', 3 * $b['brier'], 3 * $z * $b['brier_se']),
                    $k ? sprintf('%.1f %% / %.1f %% (%+.1f ± %.1f)', 100 * $k['dijo'], 100 * $k['paso'], 100 * $k['diferencia'], 100 * $z * $k['diferencia_se']) : '-',
                ];
            }

            $this->newLine();
            $this->info('=== '.GruposDelExamen::nombre($grupo).' ===');
            $this->table(['Periodo', 'Partidos', 'Acierto del favorito 1X2', 'Brier 1X2', 'Opciones de 55 %+: dijo / pasó'], $filas);
        }
    }

    private function porNivel(MedidasDelExamen $medidas, float $z): void
    {
        $filas = collect($medidas->medir(['nivel' => 'nivel', 'periodo' => 'periodo'], "nivel IN ('alta', 'media_alta', 'media')"))
            ->keyBy(fn ($f) => "{$f['nivel']}|{$f['periodo']}");
        $tabla = [];

        foreach (self::NIVELES as $nivel => $nombre) {
            $fila = [$nombre];

            foreach (array_keys(self::PERIODOS) as $periodo) {
                $f = $filas["{$nivel}|{$periodo}"] ?? null;
                $fila[] = $f ? sprintf('%.1f / %.1f (%+.1f ± %.1f) · %s', 100 * $f['dijo'], 100 * $f['paso'], 100 * $f['diferencia'],
                    100 * $z * $f['diferencia_se'], number_format($f['opciones'])) : '-';
            }

            $tabla[] = $fila;
        }

        $this->newLine();
        $this->info('=== Por nivel (todas las ligas y copas): dijo / pasó en %, diferencia y opciones ===');
        $this->table(['Nivel', ...array_values(self::PERIODOS)], $tabla);
    }

    private function porTipo(MedidasDelExamen $medidas, float $z): void
    {
        $brier = collect($medidas->medir(['tipo' => MedidasDelExamen::TIPO, 'periodo' => 'periodo']))->keyBy(fn ($f) => "{$f['tipo']}|{$f['periodo']}");
        $calibracion = collect($medidas->medir(['tipo' => MedidasDelExamen::TIPO, 'periodo' => 'periodo'], 'probabilidad >= 0.55'))
            ->keyBy(fn ($f) => "{$f['tipo']}|{$f['periodo']}");
        $tabla = [];

        foreach (TiposDeMercado::TIPOS as $tipo => $nombre) {
            if (! isset($brier["{$tipo}|estudio"])) {
                continue;
            }

            $fila = [$nombre];

            foreach (array_keys(self::PERIODOS) as $periodo) {
                $b = $brier["{$tipo}|{$periodo}"] ?? null;
                $k = $calibracion["{$tipo}|{$periodo}"] ?? null;
                $fila[] = $b ? sprintf('%.4f ± %.4f · %.1f / %.1f', $b['brier'], $z * $b['brier_se'], 100 * ($k['dijo'] ?? NAN), 100 * ($k['paso'] ?? NAN)) : '-';
            }

            $tabla[] = $fila;
        }

        $this->newLine();
        $this->info('=== Por tipo de mercado: Brier por opción ± margen · dijo / pasó (55 %+) ===');
        $this->table(['Tipo', ...array_values(self::PERIODOS)], $tabla);
    }

    private function alertas(MedidasDelExamen $medidas): void
    {
        $alertas = $medidas->alertas();
        $this->newLine();

        if ($alertas === []) {
            $this->info('Memorización: SIN ALERTAS. Ningún tipo de mercado empeora en los exámenes más allá del margen y ninguna franja '
                .'con 200 opciones o más se aleja más de 3 puntos.');

            return;
        }

        $this->warn('Memorización: '.count($alertas).' ALERTA(S).');
        $this->table(['Examen', 'Tipo', 'Franja', 'Detalle'],
            array_map(fn ($a) => [$a[0], TiposDeMercado::TIPOS[$a[1]] ?? $a[1], $a[2] ?? 'todas', $a[3]], $alertas));
    }
}
