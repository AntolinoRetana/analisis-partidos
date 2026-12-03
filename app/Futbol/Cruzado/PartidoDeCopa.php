<?php

namespace App\Futbol\Cruzado;

// Un partido entre equipos que pueden ser de ligas distintas, con la fuerza de cada uno en su liga
// (medida justo antes del partido, en la "moneda" de su propia liga).
final readonly class PartidoDeCopa
{
    public function __construct(
        public int $fecha,
        public int $competicion,
        public bool $neutral,
        public int $local,
        public int $visita,
        public int $ligaLocal,
        public int $ligaVisita,
        // Ataque y defensa de cada equipo en su liga (0 = promedio de su liga)
        public float $ataqueLocal,
        public float $defensaLocal,
        public float $ataqueVisita,
        public float $defensaVisita,
        // Marcador de los 90 minutos (null si aún no se juega)
        public ?int $golesLocal = null,
        public ?int $golesVisita = null,
    ) {}
}
