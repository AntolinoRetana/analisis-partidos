<?php

namespace App\Futbol\Goles;

use InvalidArgumentException;

// Probabilidad de cada marcador posible: [goles del local][goles de la visita]
final class MatrizDeMarcadores
{
    private array $celdas = [];

    // $rho: corrección Dixon-Coles para 0-0, 1-0, 0-1 y 1-1 (0 = sin corrección)
    public function __construct(
        public readonly float $golesLocal,
        public readonly float $golesVisita,
        public readonly float $rho = 0.0,
    ) {
        $local = Poisson::distribucion($golesLocal);
        $visita = Poisson::distribucion($golesVisita);
        $this->validarRho();

        // Marcador = probabilidad del local × probabilidad de la visita × corrección
        foreach ($local as $i => $pLocal) {
            foreach ($visita as $j => $pVisita) {
                $this->celdas[$i][$j] = $pLocal * $pVisita * $this->correccion($i, $j);
            }
        }

        $this->normalizar();
    }

    public function probabilidad(int $local, int $visita): float
    {
        return $this->celdas[$local][$visita] ?? 0.0;
    }

    // Suma los marcadores que cumplen la condición: fn (int $local, int $visita): bool
    public function sumar(callable $condicion): float
    {
        $total = 0.0;

        foreach ($this->celdas as $i => $fila) {
            foreach ($fila as $j => $p) {
                if ($condicion($i, $j)) {
                    $total += $p;
                }
            }
        }

        return $total;
    }

    public function celdas(): array
    {
        return $this->celdas;
    }

    // Dixon-Coles: en el fútbol real, los marcadores bajos no se comportan igual que en Poisson puro
    private function correccion(int $i, int $j): float
    {
        $l = $this->golesLocal;
        $v = $this->golesVisita;

        return match (true) {
            $i === 0 && $j === 0 => 1 - $l * $v * $this->rho,
            $i === 0 && $j === 1 => 1 + $l * $this->rho,
            $i === 1 && $j === 0 => 1 + $v * $this->rho,
            $i === 1 && $j === 1 => 1 - $this->rho,
            default => 1.0,
        };
    }

    // Con un rho muy grande alguna probabilidad saldría negativa
    private function validarRho(): void
    {
        $minimo = max(-1 / $this->golesLocal, -1 / $this->golesVisita);
        $maximo = min(1 / ($this->golesLocal * $this->golesVisita), 1);

        if (! is_finite($this->rho) || $this->rho < $minimo || $this->rho > $maximo) {
            throw new InvalidArgumentException("Corrección Dixon-Coles fuera de rango: {$this->rho}");
        }
    }

    // La lista se corta en algún número de goles: se reparte lo poquísimo que falta
    private function normalizar(): void
    {
        $total = $this->sumar(fn () => true);

        foreach ($this->celdas as $i => $fila) {
            foreach ($fila as $j => $p) {
                $this->celdas[$i][$j] = $p / $total;
            }
        }
    }
}
