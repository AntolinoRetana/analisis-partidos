<?php

namespace App\Futbol\Patrones;

use InvalidArgumentException;

// Los partidos anteriores que miran los patrones. Todas las listas van del más reciente al más antiguo.
final class MuestraDePatrones
{
    private array $filtrados = [];

    public function __construct(
        // Historia del local y del visitante, cada uno visto desde sí mismo
        public readonly array $local,
        public readonly array $visita,
        // Partidos entre los dos, vistos desde el local del partido que se pronostica
        public readonly array $h2h,
        // Desde cuándo cuenta "esta temporada" para cada equipo (inicio de su liga); null si no se sabe
        public readonly ?int $inicioLocal = null,
        public readonly ?int $inicioVisita = null,
    ) {}

    // $sujeto: 'local', 'visita' o 'h2h'. $condicion: 'casa', 'fuera', 'todos' o 'temporada'
    // ('temporada' = desde el inicio de su liga, en la condición en que juega este partido).
    public function partidos(string $sujeto, string $condicion): array
    {
        return $this->filtrados["{$sujeto}|{$condicion}"] ??= $this->filtrar($sujeto, $condicion);
    }

    public function aArreglo(): array
    {
        $lista = fn (array $xs) => array_map(fn (PartidoDelEquipo $x) => $x->aArreglo(), $xs);

        return [
            'local' => $lista($this->local), 'visita' => $lista($this->visita), 'h2h' => $lista($this->h2h),
            'inicio' => ['local' => $this->inicioLocal, 'visita' => $this->inicioVisita],
        ];
    }

    public static function desdeArreglo(array $x): self
    {
        $lista = fn (array $xs) => array_map(fn (array $p) => PartidoDelEquipo::desdeArreglo($p), $xs);

        return new self($lista($x['local']), $lista($x['visita']), $lista($x['h2h']), $x['inicio']['local'] ?? null, $x['inicio']['visita'] ?? null);
    }

    private function filtrar(string $sujeto, string $condicion): array
    {
        $lista = match ($sujeto) {
            'local' => $this->local,
            'visita' => $this->visita,
            'h2h' => $this->h2h,
            default => throw new InvalidArgumentException("Sujeto desconocido: {$sujeto}"),
        };

        if ($condicion === 'temporada') {
            $inicio = match ($sujeto) {
                'local' => $this->inicioLocal,
                'visita' => $this->inicioVisita,
                default => throw new InvalidArgumentException('El H2H no tiene temporada'),
            };

            if ($inicio === null) {
                return [];
            }

            return array_values(array_filter($lista, fn (PartidoDelEquipo $x) => $x->fecha >= $inicio && $x->casa === ($sujeto === 'local')));
        }

        return match ($condicion) {
            'todos' => $lista,
            'casa' => array_values(array_filter($lista, fn (PartidoDelEquipo $x) => $x->casa)),
            'fuera' => array_values(array_filter($lista, fn (PartidoDelEquipo $x) => ! $x->casa)),
            default => throw new InvalidArgumentException("Condición desconocida: {$condicion}"),
        };
    }
}
