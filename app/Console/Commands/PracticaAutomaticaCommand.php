<?php

namespace App\Console\Commands;

use App\Evaluacion\PracticaAutomatica;
use App\Evaluacion\ResumenDePracticaAutomatica;
use Illuminate\Console\Command;

// Fase 5, paso 6: corre la práctica automática (el "apostador fantasma") y muestra su resultado.
// Cada semana con ponerse-al-dia, después de csv:importar. Sin consultas a la API.
class PracticaAutomaticaCommand extends Command
{
    protected $signature = 'practica:automatica {--ver : Solo mostrar el resultado, sin registrar nada}';

    protected $description = 'Apuesta 1 unidad (sin dinero) a cada opción Media o más de 1X2 y más/menos 2.5 ya jugada, y mide la ganancia';

    public function handle(PracticaAutomatica $practica, ResumenDePracticaAutomatica $resumen): int
    {
        if (! $this->option('ver')) {
            $r = $practica->registrar();
            $this->info("Práctica automática: {$r['opciones']} opciones ({$r['nuevas']} nuevas, {$r['cambios']} cambios), {$r['sin_cuota']} sin cuota.");
        }

        $datos = $resumen->resumen();
        $this->line('Elige solo el sistema (nivel Media o más). La cuota Bet365 del CSV solo mide la ganancia: 1 unidad por opción.');
        $this->line(sprintf('ROI = ganancia / apostado, ± %d errores estándar agrupando por partido. Las anuladas no cuentan.',
            config('examenes.errores_estandar')));

        $filas = [['Total', ...self::celdas($datos['total'], $datos['minimo'])]];

        foreach (ResumenDePracticaAutomatica::MERCADOS as $clave => $nombre) {
            $filas[] = [$nombre, ...self::celdas($datos['mercados'][$clave], $datos['minimo'])];
        }

        foreach (ResumenDePracticaAutomatica::NIVELES as $clave => $nombre) {
            $filas[] = ["Nivel {$nombre}", ...self::celdas($datos['niveles'][$clave], $datos['minimo'])];
        }

        $this->table(['', 'Apuestas', 'Aciertos', 'Ganancia', 'ROI', 'Lectura'], $filas);
        $this->line("Sin cuota (no cuentan): {$datos['sin_cuota']}. Con la cuota de cierre (faltaba la de antes): {$datos['cierre']}.");
        $this->line("Lo apostado queda fijo. Cambios de resultado o de cuota anotados: {$datos['cambios']}.");

        if ($datos['versiones']) {
            $this->line('Versiones del modelo: '.implode(', ', $datos['versiones']).'.');
        }

        return self::SUCCESS;
    }

    public static function celdas(array $f, int $minimo): array
    {
        if (! $f['apuestas']) {
            return ['0', '-', '-', '-', ResumenDePracticaAutomatica::lectura($f, $minimo)];
        }

        return [
            number_format($f['apuestas']),
            sprintf('%d (%.1f %%)', $f['aciertos'], 100 * $f['aciertos'] / $f['apuestas']),
            sprintf('%+.2f u', $f['ganancia']),
            $f['margen'] === null ? sprintf('%+.1f %%', 100 * $f['roi']) : sprintf('%+.1f %% ± %.1f', 100 * $f['roi'], 100 * $f['margen']),
            ResumenDePracticaAutomatica::lectura($f, $minimo),
        ];
    }
}
