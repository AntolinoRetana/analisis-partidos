<?php

namespace App\Futbol\Cruzado;

final readonly class ParametrosCruzados
{
    public function __construct(
        // Partidos imaginarios que acercan cada liga a la fuerza media (con pocos partidos entre ligas)
        public float $acercarLiga,
        // Partidos imaginarios que acercan cada competición a la media de todas las copas
        public float $acercarCompeticion,
        // Días para que un partido entre ligas pese la mitad (null = todos pesan igual)
        public ?float $vidaMedia,
    ) {}

    public static function desdeConfig(): self
    {
        $c = config('modelo.cruzado');

        return new self($c['acercar_liga'], $c['acercar_competicion'], $c['vida_media']);
    }

    public function con(array $cambios): self
    {
        return new self(...array_merge(get_object_vars($this), $cambios));
    }
}
