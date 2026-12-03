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

    // $dato: 'goles' o un conteo ('corners', 'tarjetas'...), que usa sus propios valores
    public static function desdeConfig(string $dato = 'goles'): self
    {
        $p = config('modelo.parametros');

        if ($dato !== 'goles') {
            $c = config("modelo.conteos.{$dato}");
            $p = ['vida_media' => $c['vida_media'], 'refuerzo' => 1.0, 'recientes' => $p['recientes'],
                'acercar' => $c['acercar'], 'ascendido' => $c['ascendido'], 'rho' => 0.0];
        }

        return new self($p['vida_media'], $p['refuerzo'], $p['recientes'], $p['acercar'], $p['ascendido'], $p['rho']);
    }

    public function con(array $cambios): self
    {
        $actual = get_object_vars($this);

        return new self(...array_merge($actual, $cambios));
    }
}
