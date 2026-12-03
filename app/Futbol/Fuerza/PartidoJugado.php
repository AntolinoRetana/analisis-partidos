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
        // Otros conteos: ['corners' => [local, visita], ...]; un valor null si la fuente no lo trae
        public array $estadisticas = [],
        public ?string $arbitro = null,
    ) {}

    public function tieneXg(): bool
    {
        return $this->xgLocal !== null && $this->xgVisita !== null;
    }

    // [local, visita] del dato pedido ('goles', 'xg', 'corners'...), o null si falta
    public function valor(string $dato): ?array
    {
        $par = match ($dato) {
            'goles' => [$this->golesLocal, $this->golesVisita],
            'xg' => [$this->xgLocal, $this->xgVisita],
            default => $this->estadisticas[$dato] ?? [null, null],
        };

        return in_array(null, $par, true) ? null : $par;
    }
}
