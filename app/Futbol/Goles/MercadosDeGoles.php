<?php

namespace App\Futbol\Goles;

use InvalidArgumentException;

// Convierte la matriz de marcadores en probabilidades por mercado (de 0 a 1)
final class MercadosDeGoles
{
    public function __construct(private readonly MatrizDeMarcadores $matriz) {}

    public function local(): float
    {
        return $this->matriz->sumar(fn ($l, $v) => $l > $v);
    }

    public function empate(): float
    {
        return $this->matriz->sumar(fn ($l, $v) => $l === $v);
    }

    public function visita(): float
    {
        return $this->matriz->sumar(fn ($l, $v) => $l < $v);
    }

    // Doble oportunidad
    public function localOEmpate(): float
    {
        return $this->local() + $this->empate();
    }

    public function empateOVisita(): float
    {
        return $this->empate() + $this->visita();
    }

    public function localOVisita(): float
    {
        return $this->local() + $this->visita();
    }

    // Goles totales. La línea debe terminar en .5 para que no haya empate con la línea.
    public function masDe(float $linea): float
    {
        $this->validarLinea($linea);

        return $this->matriz->sumar(fn ($l, $v) => $l + $v > $linea);
    }

    public function menosDe(float $linea): float
    {
        return 1 - $this->masDe($linea);
    }

    public function ambosMarcan(): float
    {
        return $this->matriz->sumar(fn ($l, $v) => $l > 0 && $v > 0);
    }

    // Goles de un solo equipo
    public function localMasDe(float $linea): float
    {
        $this->validarLinea($linea);

        return $this->matriz->sumar(fn ($l) => $l > $linea);
    }

    public function visitaMasDe(float $linea): float
    {
        $this->validarLinea($linea);

        return $this->matriz->sumar(fn ($l, $v) => $v > $linea);
    }

    public function localMarca(): float
    {
        return $this->localMasDe(0.5);
    }

    public function visitaMarca(): float
    {
        return $this->visitaMasDe(0.5);
    }

    // Lista de ['local' => goles, 'visita' => goles, 'probabilidad' => p], de mayor a menor
    public function marcadoresMasProbables(int $cantidad = 5): array
    {
        $lista = [];

        foreach ($this->matriz->celdas() as $l => $fila) {
            foreach ($fila as $v => $p) {
                $lista[] = ['local' => $l, 'visita' => $v, 'probabilidad' => $p];
            }
        }

        usort($lista, fn ($a, $b) => $b['probabilidad'] <=> $a['probabilidad']);

        return array_slice($lista, 0, $cantidad);
    }

    // Todo junto, para el reporte y para guardar el pronóstico
    public function todos(): array
    {
        $lineas = [];

        foreach ([1.5, 2.5, 3.5] as $linea) {
            $lineas[(string) $linea] = ['mas' => $this->masDe($linea), 'menos' => $this->menosDe($linea)];
        }

        return [
            'goles_esperados' => ['local' => $this->matriz->golesLocal, 'visita' => $this->matriz->golesVisita],
            '1x2' => ['local' => $this->local(), 'empate' => $this->empate(), 'visita' => $this->visita()],
            'doble_oportunidad' => [
                '1x' => $this->localOEmpate(), 'x2' => $this->empateOVisita(), '12' => $this->localOVisita(),
            ],
            'goles_totales' => $lineas,
            'ambos_marcan' => ['si' => $this->ambosMarcan(), 'no' => 1 - $this->ambosMarcan()],
            'goles_local' => [
                'marca' => $this->localMarca(), 'no_marca' => 1 - $this->localMarca(),
                'mas_1.5' => $this->localMasDe(1.5), 'menos_1.5' => 1 - $this->localMasDe(1.5),
                'mas_2.5' => $this->localMasDe(2.5), 'menos_2.5' => 1 - $this->localMasDe(2.5),
            ],
            'goles_visita' => [
                'marca' => $this->visitaMarca(), 'no_marca' => 1 - $this->visitaMarca(),
                'mas_1.5' => $this->visitaMasDe(1.5), 'menos_1.5' => 1 - $this->visitaMasDe(1.5),
                'mas_2.5' => $this->visitaMasDe(2.5), 'menos_2.5' => 1 - $this->visitaMasDe(2.5),
            ],
            'marcadores' => $this->marcadoresMasProbables(),
        ];
    }

    private function validarLinea(float $linea): void
    {
        if ($linea < 0 || fmod($linea, 1.0) !== 0.5) {
            throw new InvalidArgumentException("La línea debe terminar en .5: {$linea}");
        }
    }
}
