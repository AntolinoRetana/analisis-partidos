<?php

namespace App\Services\Presentacion;

class Porcentaje
{
    // Nunca muestra 0 % ni 100 %: ningún resultado es seguro
    public static function texto(float $x): string
    {
        if ($x < 0.005) {
            return '<1 %';
        }

        if ($x > 0.995) {
            return '>99 %';
        }

        return round($x * 100).' %';
    }
}
