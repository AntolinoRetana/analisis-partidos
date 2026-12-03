<?php

namespace App\Futbol\Conteos;

use App\Futbol\Fuerza\PartidoJugado;

// Cuántas tarjetas más (o menos) que el promedio saca un árbitro
final class FactorDeArbitro
{
    // $acercar: partidos imaginarios de nivel promedio que se suman al árbitro.
    // Devuelve ['factor' => multiplicador, 'partidos' => cuántos dirigió].
    public static function calcular(array $partidos, string $arbitro, int $corte, float $acercar): array
    {
        $suyas = $todas = 0.0;
        $suyos = $total = 0;

        foreach ($partidos as $x) {
            /** @var PartidoJugado $x */
            $tarjetas = $x->valor('tarjetas');

            if ($x->fecha >= $corte || $tarjetas === null) {
                continue;
            }

            $todas += array_sum($tarjetas);
            $total++;

            if ($x->arbitro !== null && self::mismo($x->arbitro, $arbitro)) {
                $suyas += array_sum($tarjetas);
                $suyos++;
            }
        }

        if ($total === 0) {
            return ['factor' => 1.0, 'partidos' => 0];
        }

        $promedio = $todas / $total;

        return [
            'factor' => ($suyas + $acercar * $promedio) / (($suyos + $acercar) * $promedio),
            'partidos' => $suyos,
        ];
    }

    public static function mismo(string $a, string $b): bool
    {
        $limpiar = fn (string $x) => mb_strtolower(trim(preg_replace('/\s+/', ' ', $x)));

        return $limpiar($a) === $limpiar($b);
    }
}
