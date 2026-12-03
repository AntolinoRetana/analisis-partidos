<?php

namespace App\Futbol\Cruzado;

// Resultado del ajuste entre ligas:
// goles del local = e^(media + localía + peso × (ataque local − defensa visita) + liga local − liga visita)
final readonly class FactoresCruzados
{
    public function __construct(
        // Promedio de goles (en logaritmo) y localía de todas las copas
        public float $media,
        public float $localia,
        // Cuánto se traslada a la copa la fuerza que el equipo muestra en su liga (1 = todo)
        public float $peso,
        // Ajuste de cada competición sobre la media y sobre la localía: [id => valor]
        public array $mediaCompeticion,
        public array $localiaCompeticion,
        // Fuerza de cada liga: [id de liga => valor]. La diferencia entre dos ligas es el "tipo de cambio".
        public array $liga,
        // Partidos entre ligas distintas que tuvo cada liga (para saber cuánto creerle)
        public array $partidosLiga,
    ) {}

    public function fuerzaDeLiga(int $liga): float
    {
        return $this->liga[$liga] ?? 0.0;
    }

    // [goles esperados del local, goles esperados de la visita]
    public function golesEsperados(PartidoDeCopa $x): array
    {
        $media = $this->media + ($this->mediaCompeticion[$x->competicion] ?? 0.0);
        $localia = $x->neutral ? 0.0 : $this->localia + ($this->localiaCompeticion[$x->competicion] ?? 0.0);
        $diferencia = $this->fuerzaDeLiga($x->ligaLocal) - $this->fuerzaDeLiga($x->ligaVisita);

        return [
            exp($media + $localia + $this->peso * ($x->ataqueLocal - $x->defensaVisita) + $diferencia),
            exp($media + $this->peso * ($x->ataqueVisita - $x->defensaLocal) - $diferencia),
        ];
    }
}
