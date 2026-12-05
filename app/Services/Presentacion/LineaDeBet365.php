<?php

namespace App\Services\Presentacion;

// Solo en pantalla. En tiros de esquina y tarjetas TOTALES del partido, Bet365 tiene una línea principal con .5
// ("Tiros de esquina - 2 opciones", "Número de tarjetas en el partido"), igual que el modelo, y alternativos con
// líneas enteras y "Exactamente" aparte. En los alternativos:
//   Más de 9.5 = 10 o más = "Más de 9";  Menos de 4.5 = 4 o menos = "Menos de 5".
// Goles y remates no se traducen (Bet365 usa .5). Córners y tarjetas por equipo tampoco (Bet365 usa .5).
final class LineaDeBet365
{
    private const MERCADOS = ['corners_total', 'tarjetas_total'];

    // ['principal' => '9.5', 'alternativo' => 'Más de 9', 'rango' => '10 o más',
    //  'texto' => '9.5 si es la línea principal; en alternativos: Más de 9'] o null si esa opción no se traduce
    public static function traducir(string $mercado, string $opcion): ?array
    {
        if (! in_array($mercado, self::MERCADOS, true) || ! preg_match('/^(mas|menos)_(\d+)\.5$/', $opcion, $m)) {
            return null;
        }

        $entero = (int) $m[2];
        $principal = "{$entero}.5";
        [$alternativo, $rango] = $m[1] === 'mas'
            ? ["Más de {$entero}", ($entero + 1).' o más']
            : ['Menos de '.($entero + 1), "{$entero} o menos"];

        return [
            'principal' => $principal,
            'alternativo' => $alternativo,
            'rango' => $rango,
            'texto' => "{$principal} si es la línea principal; en alternativos: {$alternativo}",
        ];
    }
}
