<?php

namespace App\Futbol\Fuerza;

use InvalidArgumentException;

final readonly class Parametros
{
    public function __construct(
        public float $vidaMedia,
        public float $refuerzo,
        public int $recientes,
        public float $acercar,
        public float $ascendido,
        public float $rho,
    ) {
        if ($vidaMedia <= 0 || $refuerzo < 1 || $recientes < 0 || $acercar <= 0 || $ascendido < 0) {
            throw new InvalidArgumentException('Parámetros del modelo fuera de rango.');
        }
    }

    public static function desdeConfig(): self
    {
        $p = config('modelo.parametros');

        return new self($p['vida_media'], $p['refuerzo'], $p['recientes'], $p['acercar'], $p['ascendido'], $p['rho']);
    }

    public function con(array $cambios): self
    {
        $actual = get_object_vars($this);

        return new self(...array_merge($actual, $cambios));
    }
}
