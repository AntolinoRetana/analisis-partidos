<?php

namespace App\Futbol\Conteos;

use InvalidArgumentException;

// Córners, tarjetas o remates: cada equipo por separado y el total del partido
final class MercadosDeConteo
{
    private array $local;

    private array $visita;

    private array $total = [];

    public function __construct(
        public readonly float $mediaLocal,
        public readonly float $mediaVisita,
        public readonly ?float $dispersion,
    ) {
        $this->local = BinomialNegativa::distribucion($mediaLocal, $dispersion);
        $this->visita = BinomialNegativa::distribucion($mediaVisita, $dispersion);

        // Total = suma de los dos (se suponen independientes)
        foreach ($this->local as $i => $pl) {
            foreach ($this->visita as $j => $pv) {
                $this->total[$i + $j] = ($this->total[$i + $j] ?? 0.0) + $pl * $pv;
            }
        }
    }

    public function totalMasDe(float $linea): float
    {
        return $this->masDe($this->total, $linea);
    }

    public function localMasDe(float $linea): float
    {
        return $this->masDe($this->local, $linea);
    }

    public function visitaMasDe(float $linea): float
    {
        return $this->masDe($this->visita, $linea);
    }

    // Por ejemplo, "tarjeta para cada equipo"
    public function ambosAlMenosUno(): float
    {
        return (1 - $this->local[0]) * (1 - $this->visita[0]);
    }

    // [local tiene más, iguales, visita tiene más]
    public function quienMas(): array
    {
        $resultado = [0.0, 0.0, 0.0];

        foreach ($this->local as $i => $pl) {
            foreach ($this->visita as $j => $pv) {
                $resultado[$i > $j ? 0 : ($i === $j ? 1 : 2)] += $pl * $pv;
            }
        }

        return $resultado;
    }

    // $lineas: ['total' => [...], 'equipo' => [...]]
    public function todos(array $lineas): array
    {
        $mas = fn (callable $f, array $ls) => array_combine(array_map('strval', $ls), array_map($f, $ls));

        return [
            'media' => ['local' => $this->mediaLocal, 'visita' => $this->mediaVisita],
            'total_mas' => $mas(fn ($l) => $this->totalMasDe($l), $lineas['total']),
            'local_mas' => $mas(fn ($l) => $this->localMasDe($l), $lineas['equipo']),
            'visita_mas' => $mas(fn ($l) => $this->visitaMasDe($l), $lineas['equipo']),
            'ambos_al_menos_uno' => $this->ambosAlMenosUno(),
            'quien_mas' => array_combine(['local', 'iguales', 'visita'], $this->quienMas()),
        ];
    }

    private function masDe(array $distribucion, float $linea): float
    {
        if ($linea < 0 || fmod($linea, 1.0) !== 0.5) {
            throw new InvalidArgumentException("La línea debe terminar en .5: {$linea}");
        }

        $suma = 0.0;

        foreach ($distribucion as $k => $p) {
            if ($k > $linea) {
                $suma += $p;
            }
        }

        return $suma;
    }
}
