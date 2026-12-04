<?php

namespace App\Evaluacion;

use App\Futbol\Examen\MedidasDelExamen;
use Illuminate\Support\Facades\DB;

// Resumen de la práctica automática: apuestas, aciertos, ganancia en unidades y ROI, en total, por mercado y por
// nivel. Margen = 2 errores estándar agrupando por partido, como en la Fase 4. Solo lee su tabla.
final class ResumenDePracticaAutomatica
{
    public const MERCADOS = ['1x2' => 'Ganador (1X2)', 'goles' => 'Goles: más/menos 2.5'];

    public const NIVELES = ['alta' => 'Alta', 'media_alta' => 'Media-alta', 'media' => 'Media'];

    // ['total' => fila, 'mercados' => [clave => fila], 'niveles' => [clave => fila], 'sin_cuota' => n, 'cierre' => n,
    //  'versiones' => [...], 'minimo' => n]. Cada fila: apuestas, aciertos, anuladas, ganancia, roi, margen, pocos.
    public function resumen(): array
    {
        $filas = DB::table('practica_automatica')->get(['fixture_id', 'market', 'confidence', 'outcome', 'odd_moment', 'profit']);
        $conCuota = $filas->whereNotNull('odd_moment');

        return [
            'total' => $this->fila($conCuota),
            'mercados' => array_map(fn ($m) => $this->fila($conCuota->where('market', $m)), array_combine(array_keys(self::MERCADOS), array_keys(self::MERCADOS))),
            'niveles' => array_map(fn ($n) => $this->fila($conCuota->where('confidence', $n)), array_combine(array_keys(self::NIVELES), array_keys(self::NIVELES))),
            'sin_cuota' => $filas->whereNull('odd_moment')->count(),
            'cierre' => $conCuota->where('odd_moment', 'cierre')->count(),
            'versiones' => DB::table('practica_automatica')->distinct()->orderBy('model_version')->pluck('model_version')->all(),
            'minimo' => (int) config('apuestas.practica_automatica.minimo'),
        ];
    }

    // Con pocas apuestas no se concluye nada; con suficientes, si el margen cruza cero tampoco
    public static function lectura(array $f, int $minimo): string
    {
        if (! $f['apuestas']) {
            return 'Sin apuestas todavía';
        }

        if ($f['pocos'] || $f['margen'] === null) {
            return "Todavía pocos datos para concluir ({$f['apuestas']} de {$minimo} apuestas)";
        }

        if ($f['roi'] - $f['margen'] > 0) {
            return 'Gana, con margen';
        }

        return $f['roi'] + $f['margen'] < 0 ? 'Pierde, con margen' : 'No se distingue de cero';
    }

    // Las anuladas devuelven la unidad: no cuentan como apuesta ni en el ROI
    private function fila($filas): array
    {
        $jugadas = $filas->where('outcome', '!=', 'anulada');
        $n = $jugadas->count();
        $porPartido = [];

        foreach ($jugadas as $f) {
            $porPartido[$f->fixture_id][0] = ($porPartido[$f->fixture_id][0] ?? 0.0) + (float) $f->profit;
            $porPartido[$f->fixture_id][1] = ($porPartido[$f->fixture_id][1] ?? 0) + 1;
        }

        [$roi, $error] = MedidasDelExamen::mediaAgrupada($porPartido);

        return [
            'apuestas' => $n,
            'aciertos' => $jugadas->where('outcome', 'acierto')->count(),
            'anuladas' => $filas->count() - $n,
            'ganancia' => round($jugadas->sum(fn ($f) => (float) $f->profit), 2),
            'roi' => $n ? $roi : null,
            // Con un solo partido no hay margen que medir
            'margen' => $n && is_finite($error) ? config('examenes.errores_estandar') * $error : null,
            'pocos' => $n < (int) config('apuestas.practica_automatica.minimo'),
        ];
    }
}
