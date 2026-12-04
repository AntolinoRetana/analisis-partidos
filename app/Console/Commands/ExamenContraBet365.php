<?php

namespace App\Console\Commands;

use App\Evaluacion\ComparacionConBet365;
use App\Futbol\Examen\GruposDelExamen;
use App\Futbol\Examen\ModeloCongelado;
use Illuminate\Console\Command;

// Fase 4, paso 5: el modelo contra Bet365 en los mismos partidos, solo como vara de medir.
// Las cuotas no cambian el modelo ni los niveles; no se guarda nada.
class ExamenContraBet365 extends Command
{
    protected $signature = 'examen:bet365';

    protected $description = 'El modelo contra Bet365 (sin margen) en estudio y exámenes: solo informa, no cambia nada';

    private const PERIODOS = ['estudio' => 'Estudio', 'examen_1' => 'Examen 1 (2024/25)', 'examen_2' => 'Examen 2 (2025/26)'];

    private const MERCADOS = ['1x2' => 'Ganador (1X2)', 'goles_2.5' => 'Más/menos 2.5 goles'];

    private const NIVELES = ['alta' => 'Alta', 'media_alta' => 'Media-alta'];

    private float $z;

    public function handle(ComparacionConBet365 $comparacion): int
    {
        // Solo lee lo guardado: con otro modelo avisa y sigue
        if ($aviso = ModeloCongelado::aviso()) {
            $this->warn($aviso);
        }

        $this->z = config('examenes.errores_estandar');
        $partidos = collect($comparacion->porPartido());

        if ($partidos->isEmpty()) {
            $this->error('No hay partidos con pronóstico del examen y cuota Bet365. Corre primero: php artisan examen:correr');

            return self::FAILURE;
        }

        $this->line('Bet365 sin margen (1 / cuota repartido para que sume 1), solo como vara de medir. Solo partidos con las dos cosas. '
            ."A favor del modelo: acierto del modelo − Bet365 y Brier de Bet365 − modelo (positivo: el modelo es mejor). Margen ± {$this->z} errores estándar.");

        foreach (self::MERCADOS as $mercado => $nombre) {
            $this->porGrupo($partidos->where('mercado', $mercado), $nombre, $mercado === '1x2');
        }

        $this->porNivel(collect($comparacion->porNivel(array_keys(self::NIVELES))));

        return self::SUCCESS;
    }

    private function porGrupo($filas, string $nombre, bool $tresOpciones): void
    {
        $tabla = [];
        $grupos = [...array_keys(config('examenes.grupos')), 'copas', null];

        foreach ($grupos as $grupo) {
            foreach (self::PERIODOS as $periodo => $nombreDelPeriodo) {
                $f = $filas->where('periodo', $periodo)->when($grupo, fn ($c) => $c->where('grupo', $grupo));

                if ($f->isEmpty()) {
                    continue;
                }

                $aciertoModelo = $f->avg('acierto_modelo');
                $aciertoCasa = $f->avg('acierto_casa');
                [$aFavorAcierto, $seAcierto] = ComparacionConBet365::promedio($f->map(fn ($x) => $x['acierto_modelo'] - $x['acierto_casa'])->all());
                [$aFavorBrier, $seBrier] = ComparacionConBet365::promedio($f->map(fn ($x) => $x['brier_casa'] - $x['brier_modelo'])->all());

                $tabla[] = [$grupo ? GruposDelExamen::nombre($grupo) : 'TODAS', $nombreDelPeriodo, number_format($f->count()),
                    sprintf('%.1f / %.1f (%+.1f ± %.1f)', 100 * $aciertoModelo, 100 * $aciertoCasa, 100 * $aFavorAcierto, 100 * $this->z * $seAcierto),
                    sprintf('%.4f / %.4f (%+.4f ± %.4f) %s', $f->avg('brier_modelo'), $f->avg('brier_casa'), $aFavorBrier, $this->z * $seBrier,
                        $this->quien($aFavorBrier, $seBrier)),
                    sprintf('%.1f %%', 100 * $f->avg('mismo_favorito')),
                ];
            }
        }

        $this->newLine();
        $this->info("=== {$nombre}: modelo contra Bet365 en los mismos partidos ===");
        $this->table(['Grupo', 'Periodo', 'Partidos', 'Acierto del favorito: modelo / Bet365 (a favor)',
            ($tresOpciones ? 'Brier 1X2 (3 opciones)' : 'Brier').': modelo / Bet365 (a favor)', 'Mismo favorito'], $tabla);
    }

    // Opciones con nivel Alta y Media-alta: lo que dijo cada uno en las mismas opciones, lo que pasó y su Brier
    private function porNivel($filas): void
    {
        $tabla = [];

        foreach (self::MERCADOS as $mercado => $nombre) {
            foreach (self::NIVELES as $nivel => $nombreDelNivel) {
                $fila = [$nombre, $nombreDelNivel];

                foreach (array_keys(self::PERIODOS) as $periodo) {
                    $f = $filas->where('periodo', $periodo)->where('mercado', $mercado)->where('nivel', $nivel);
                    $n = $f->sum('n');

                    if ($n === 0) {
                        $fila[] = '-';

                        continue;
                    }

                    // A favor del modelo, agrupando por partido
                    $media = $f->sum(fn ($x) => $x['brier_casa'] - $x['brier_modelo']) / $n;
                    $k = $f->count();
                    $se = $k > 1 ? sqrt($k / ($k - 1) * $f->sum(fn ($x) => ($x['brier_casa'] - $x['brier_modelo'] - $media * $x['n']) ** 2)) / $n : NAN;

                    $fila[] = sprintf("%s · dijo %.1f / Bet365 %.1f / pasó %.1f\nBrier %.4f / %.4f (%+.4f ± %.4f) %s", number_format($n),
                        100 * $f->sum('dijo_modelo') / $n, 100 * $f->sum('dijo_casa') / $n, 100 * $f->sum('paso') / $n,
                        $f->sum('brier_modelo') / $n, $f->sum('brier_casa') / $n, $media, $this->z * $se, $this->quien($media, $se));
                }

                $tabla[] = $fila;
            }
        }

        $this->newLine();
        $this->info('=== Opciones Alta y Media-alta (todas las ligas y copas): opciones · lo que dijo el modelo, Bet365 y lo que pasó; Brier modelo / Bet365 ===');
        $this->table(['Mercado', 'Nivel', ...array_values(self::PERIODOS)], $tabla);
    }

    private function quien(float $aFavor, float $se): string
    {
        $margen = $this->z * $se;

        return match (true) {
            is_nan($margen) => 'igual',
            $aFavor - $margen > 0 => 'MODELO MEJOR',
            $aFavor + $margen < 0 => 'BET365 MEJOR',
            default => 'igual',
        };
    }
}
