<?php

namespace App\Futbol\Goles;

use InvalidArgumentException;

// Probabilidad de marcar 0, 1, 2... goles cuando el promedio esperado es $lambda
final class Poisson
{
    // Lo que queda fuera de la lista debe ser menor que esto
    private const COLA = 1e-12;

    // Mínimo de goles a considerar, aunque el promedio sea bajo
    private const MINIMO = 10;

    public static function probabilidad(float $lambda, int $goles): float
    {
        self::validar($lambda);

        if ($goles < 0) {
            return 0.0;
        }

        return self::distribucion($lambda, max($goles, self::MINIMO))[$goles];
    }

    // Lista [0 => P(0 goles), 1 => P(1 gol), ...] hasta que lo restante sea despreciable
    public static function distribucion(float $lambda, ?int $hasta = null): array
    {
        self::validar($lambda);

        // Cada valor sale del anterior: P(k) = P(k-1) × lambda / k
        $lista = [exp(-$lambda)];
        $acumulado = $lista[0];

        for ($k = 1; $hasta === null ? ($k <= self::MINIMO || 1 - $acumulado > self::COLA) : $k <= $hasta; $k++) {
            $lista[$k] = $lista[$k - 1] * $lambda / $k;
            $acumulado += $lista[$k];
        }

        return $lista;
    }

    public static function validar(float $lambda): void
    {
        if (! is_finite($lambda) || $lambda <= 0 || $lambda > 15) {
            throw new InvalidArgumentException("Goles esperados fuera de rango: {$lambda}");
        }
    }
}
