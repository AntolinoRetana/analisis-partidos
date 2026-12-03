<?php

namespace App\Futbol\Conteos;

use InvalidArgumentException;

// Como Poisson, pero admite más variación: varianza = media + media² / dispersion.
// Con dispersion = null es Poisson puro (sin variación extra).
final class BinomialNegativa
{
    private const COLA = 1e-12;

    private const MINIMO = 30;

    // Lista [0 => P(0), 1 => P(1), ...] hasta que lo restante sea despreciable
    public static function distribucion(float $media, ?float $dispersion): array
    {
        self::validar($media, $dispersion);

        if ($dispersion === null) {
            $lista = [exp(-$media)];
            $siguiente = fn (int $k) => $media / $k;
        } else {
            $q = $media / ($dispersion + $media);
            $lista = [($dispersion / ($dispersion + $media)) ** $dispersion];
            // P(k) = P(k-1) × (k - 1 + dispersion) / k × q
            $siguiente = fn (int $k) => ($k - 1 + $dispersion) / $k * $q;
        }

        $acumulado = $lista[0];

        for ($k = 1; $k <= self::MINIMO || 1 - $acumulado > self::COLA; $k++) {
            $lista[$k] = $lista[$k - 1] * $siguiente($k);
            $acumulado += $lista[$k];
        }

        return $lista;
    }

    public static function logProbabilidad(float $media, ?float $dispersion, int $k): float
    {
        self::validar($media, $dispersion);

        if ($dispersion === null) {
            $log = -$media + $k * log($media);
        } else {
            $log = $dispersion * log($dispersion / ($dispersion + $media)) + $k * log($media / ($dispersion + $media));

            for ($i = 0; $i < $k; $i++) {
                $log += log($i + $dispersion);
            }
        }

        for ($i = 2; $i <= $k; $i++) {
            $log -= log($i);
        }

        return $log;
    }

    private static function validar(float $media, ?float $dispersion): void
    {
        if (! is_finite($media) || $media <= 0 || $media > 60) {
            throw new InvalidArgumentException("Media fuera de rango: {$media}");
        }

        if ($dispersion !== null && (! is_finite($dispersion) || $dispersion <= 0)) {
            throw new InvalidArgumentException("Dispersión fuera de rango: {$dispersion}");
        }
    }
}
