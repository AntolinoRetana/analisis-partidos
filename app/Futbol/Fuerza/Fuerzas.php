<?php

namespace App\Futbol\Fuerza;

// Resultado del ajuste: ataque y defensa de cada equipo en una fecha
final readonly class Fuerzas
{
    // ataque y defensa: [id de equipo => valor]. 0 es un equipo promedio.
    // Defensa alta = recibe pocos goles.
    public function __construct(
        public float $base,
        public float $localia,
        public array $ataque,
        public array $defensa,
        public array $previas,
        public array $partidos,
    ) {}

    // [goles esperados del local, goles esperados de la visita]
    public function golesEsperados(int $local, int $visita): array
    {
        return [
            exp($this->base + $this->localia + $this->ataque($local) - $this->defensa($visita)),
            exp($this->base + $this->ataque($visita) - $this->defensa($local)),
        ];
    }

    public function ataque(int $equipo): float
    {
        return $this->ataque[$equipo] ?? $this->previas[$equipo] ?? 0.0;
    }

    public function defensa(int $equipo): float
    {
        return $this->defensa[$equipo] ?? $this->previas[$equipo] ?? 0.0;
    }

    // Equipos de más fuerte a más débil (ataque + defensa). $soloEstos: por ejemplo, los de la temporada actual.
    public function ranking(?array $soloEstos = null): array
    {
        $total = [];

        foreach ($soloEstos ?? array_keys($this->ataque) as $equipo) {
            $total[$equipo] = $this->ataque($equipo) + $this->defensa($equipo);
        }

        arsort($total);

        return array_keys($total);
    }
}
