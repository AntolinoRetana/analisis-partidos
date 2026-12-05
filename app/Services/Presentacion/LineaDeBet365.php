<?php

namespace App\Services\Presentacion;

// Solo en pantalla. En tiros de esquina y tarjetas TOTALES del partido, Bet365 usa líneas enteras con "Exactamente"
// aparte. El modelo usa líneas .5, así que se traducen:
//   Más de 9.5 = 10 o más = "Más de 9" en Bet365;  Menos de 4.5 = 4 o menos = "Menos de 5" en Bet365.
// Goles y remates no se traducen (Bet365 también usa .5). Córners y tarjetas por equipo tampoco, hasta confirmar cómo
// los muestra Bet365.
final class LineaDeBet365
{
    private const MERCADOS = ['corners_total', 'tarjetas_total'];

    // ['bet365' => 'Más de 9', 'rango' => '10 o más'] o null si esa opción no se traduce
    public static function traducir(string $mercado, string $opcion): ?array
    {
        if (! in_array($mercado, self::MERCADOS, true) || ! preg_match('/^(mas|menos)_(\d+)\.5$/', $opcion, $m)) {
            return null;
        }

        $entero = (int) $m[2];

        return $m[1] === 'mas'
            ? ['bet365' => "Más de {$entero}", 'rango' => ($entero + 1).' o más']
            : ['bet365' => 'Menos de '.($entero + 1), 'rango' => "{$entero} o menos"];
    }
}
