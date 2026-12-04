<?php

namespace App\Evaluacion;

use App\Services\Historial\LectorDelHistorial;
use App\Services\Historial\PronosticosEnVivo;
use App\Services\Historial\TablasDelHistorial;
use App\Services\Presentacion\TiposDeMercado;
use Illuminate\Support\Carbon;

// Fase 5, paso 7: avance hacia la regla dinero_real de la Fase 4 (config/examenes.php), con lo jugado en vivo desde
// la versión mínima. Por tipo (Ganador y Goles totales), con Alta y Media-alta juntas:
// - le gana a lo normal (Brier más bajo) y está calibrado (±3 puntos): con todas las opciones del tipo (en goles, todas
//   las líneas), del historial;
// - ganancia de 0 o más y 200 apuestas o más: con las apuestas del fantasma que tienen cuota (en goles, solo 2.5).
// Hasta tener las 200 apuestas, cada condición dice "faltan datos" (con su lectura de ahora). Solo lee.
final class AvanceHaciaDineroReal
{
    public const NOMBRES = ['ganador' => 'Ganador', 'goles' => 'Goles totales'];

    // Mercado del fantasma de cada tipo
    private const DEL_FANTASMA = ['ganador' => '1x2', 'goles' => 'goles'];

    public function __construct(
        private PronosticosEnVivo $enVivo,
        private LectorDelHistorial $lector,
        private ResumenDePracticaAutomatica $fantasma,
    ) {}

    // [tipo => ['nombre', 'apuestas', 'minimo', 'cumple', 'condiciones' => [clave => ['nombre', 'estado' ('si', 'no' o
    // 'faltan'), 'texto']]]]
    public function avance(Carbon $ahora): array
    {
        $regla = config('examenes.reglas.dinero_real');
        $tablas = TablasDelHistorial::desdeConfig();
        $filas = $this->lector->filasDe($this->enVivo->ultimos($ahora)->pluck('id')->all());
        $salida = [];

        foreach ($regla['tipos'] as $tipo) {
            $suyas = array_values(array_filter($filas, fn ($f) => TiposDeMercado::de($f['mercado']) === $tipo
                && in_array($f['nivel'], $regla['niveles'], true)));
            $brier = $suyas ? ($tablas->brierContraLoNormal($suyas)['Total'] ?? null) : null;
            $calibracion = $tablas->grupo($suyas);
            $fantasma = $this->fantasma->mercado(self::DEL_FANTASMA[$tipo], $regla['niveles']);
            $bastantes = $fantasma['apuestas'] >= $regla['apuestas_minimas'];
            $estado = fn (?bool $bien) => ! $bastantes || $bien === null ? 'faltan' : ($bien ? 'si' : 'no');

            $condiciones = [
                'normal' => ['Le gana a lo normal (Brier más bajo)', $estado($brier ? $brier['diferencia'] < 0 : null),
                    $brier ? sprintf('Brier %.4f contra %.4f de lo normal (%s opciones)', $brier['modelo'], $brier['normal'], number_format($brier['opciones'])) : 'Sin opciones corregidas todavía'],
                'calibrado' => [sprintf('Calibrado (±%d puntos)', 100 * $regla['puntos']),
                    $estado($calibracion ? abs($calibracion['diferencia']) <= $regla['puntos'] : null),
                    $calibracion ? sprintf('Dijo %.1f %%, pasó %.1f %% (%+.1f puntos, %s opciones)', 100 * $calibracion['dijo'], 100 * $calibracion['paso'],
                        100 * $calibracion['diferencia'], number_format($calibracion['opciones'])) : 'Sin opciones corregidas todavía'],
                'ganancia' => ['Ganancia del fantasma de 0 o más', $estado($fantasma['apuestas'] ? $fantasma['ganancia'] >= $regla['ganancia_minima'] : null),
                    $fantasma['apuestas'] ? sprintf('%+.2f u', $fantasma['ganancia']) : 'Sin apuestas todavía'],
                'apuestas' => [sprintf('%d apuestas o más', $regla['apuestas_minimas']), $bastantes ? 'si' : 'faltan',
                    sprintf('%s de %d', number_format($fantasma['apuestas']), $regla['apuestas_minimas'])],
            ];

            $salida[$tipo] = [
                'nombre' => self::NOMBRES[$tipo],
                'apuestas' => $fantasma['apuestas'],
                'minimo' => $regla['apuestas_minimas'],
                'cumple' => collect($condiciones)->every(fn ($c) => $c[1] === 'si'),
                'condiciones' => array_map(fn ($c) => ['nombre' => $c[0], 'estado' => $c[1], 'texto' => $c[2]], $condiciones),
            ];
        }

        return $salida;
    }
}
