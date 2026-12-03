<?php

namespace App\Futbol\Patrones;

// Un partido terminado visto desde un equipo: lo suyo ("propio") y lo de su rival
final readonly class PartidoDelEquipo
{
    public function __construct(
        public int $fecha,
        // Jugó en su casa
        public bool $casa,
        public int $golesPropios,
        public int $golesRival,
        // ['corners' => [propios, rival], ...]; solo los datos que trae la fuente
        public array $estadisticas = [],
    ) {}

    // ['goles' => , 'corners' => , ...] del equipo; un dato que falta queda en null
    public function propio(): array
    {
        return $this->lado(0, $this->golesPropios);
    }

    public function rival(): array
    {
        return $this->lado(1, $this->golesRival);
    }

    // Para guardarlo en el pronóstico con nombres cortos
    public function aArreglo(): array
    {
        return array_filter(['f' => $this->fecha, 'c' => $this->casa ? 1 : 0, 'p' => $this->golesPropios,
            'r' => $this->golesRival, 'e' => $this->estadisticas], fn ($v) => $v !== []);
    }

    public static function desdeArreglo(array $x): self
    {
        return new self($x['f'], (bool) $x['c'], $x['p'], $x['r'], $x['e'] ?? []);
    }

    private function lado(int $i, int $goles): array
    {
        $datos = ['goles' => $goles];

        foreach (Eventos::CONTEOS as $dato => $_) {
            $datos[$dato] = $this->estadisticas[$dato][$i] ?? null;
        }

        return $datos;
    }
}
