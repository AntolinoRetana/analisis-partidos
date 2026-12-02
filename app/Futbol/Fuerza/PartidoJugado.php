<?php

namespace App\Futbol\Fuerza;

// Un partido terminado, con lo justo para calcular fuerzas
final readonly class PartidoJugado
{
    public function __construct(
        public int $fecha,
        public int $temporada,
        public int $local,
        public int $visita,
        public int $golesLocal,
        public int $golesVisita,
    ) {}
}
