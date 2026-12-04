<?php

namespace App\Console\Commands;

use App\Futbol\Calibracion\Acumulador;
use App\Futbol\Calibracion\ControlDeCalibracion;
use App\Models\Competition;
use Illuminate\Console\Command;

class ControlarCalibracion extends Command
{
    protected $signature = 'modelo:control-calibracion';

    protected $description = 'Compara lo que dice el modelo con lo que pasó en las temporadas de estudio (no cambia nada ni gasta consultas)';

    public function handle(ControlDeCalibracion $control): int
    {
        $this->line('Solo temporadas de estudio ('.implode(' y ', array_map(fn ($a) => "{$a}/".($a + 1 - 2000), config('modelo.estudio')))
            .'). Cada partido se pronostica con los anteriores.');

        // Las de calibración son las que se usaron para ajustar; las otras grandes (aunque estén activas) sirven de control
        $conCsv = collect(config('ligas.nucleo'))->pluck('csv')->filter()->reject(fn ($c) => str_starts_with($c, 'new/'))->all();
        $ligas = Competition::where('type', 'liga')->whereIn('csv_code', $conCsv)->orderBy('id')->get();

        $secciones = [
            'Ligas con las que se ajustó el modelo' => $ligas->where('calibration', true),
            'Ligas de control (no se usaron para ajustar)' => $ligas->where('calibration', false),
        ];

        foreach ($secciones as $titulo => $suyas) {
            if ($suyas->isEmpty()) {
                continue;
            }

            $acumulador = new Acumulador;
            $partidos = 0;

            foreach ($suyas as $liga) {
                $partidos += $control->liga($liga, $acumulador);
            }

            $this->mostrar("{$titulo}: ".$suyas->pluck('name')->join(', ')." · {$partidos} partidos", $acumulador);
        }

        $acumulador = new Acumulador;
        $partidos = $control->copas($acumulador);
        $this->mostrar("Copas con el modelo cruzado (solo goles) · {$partidos} partidos", $acumulador);

        $this->newLine();
        $this->line('"Dijo" es la probabilidad media del modelo; "pasó", cuántas veces ocurrió. INFLADO: pasó menos de lo que dijo,');
        $this->line('más allá del azar y de 3 puntos. El goleador no entra: no hay goleadores de temporadas pasadas.');

        return self::SUCCESS;
    }

    private function mostrar(string $titulo, Acumulador $acumulador): void
    {
        $pct = fn (float $x) => sprintf('%.1f%%', $x * 100);

        $this->newLine();
        $this->info($titulo);
        $this->table(['Mercado', 'Nivel', 'Casos', 'Partidos', 'Dijo', 'Pasó', 'Diferencia', 'Veredicto'], array_map(fn (array $f) => [
            $f['grupo'], $f['nivel'], $f['casos'], $f['partidos'], $pct($f['dijo']), $pct($f['paso']),
            sprintf('%+.1f', $f['diferencia'] * 100), $f['veredicto'],
        ], $acumulador->filas()));
    }
}
