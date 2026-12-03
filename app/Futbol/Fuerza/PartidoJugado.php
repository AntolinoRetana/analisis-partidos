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
        // Goles esperados según la calidad de las ocasiones; null si la fuente no los trae
        public ?float $xgLocal = null,
        public ?float $xgVisita = null,
    ) {}

    public function tieneXg(): bool
    {
        return $this->xgLocal !== null && $this->xgVisita !== null;
    }
}
