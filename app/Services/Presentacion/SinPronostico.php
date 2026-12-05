<?php

namespace App\Services\Presentacion;

use App\Futbol\Cruzado\FuerzaEnSuLiga;
use App\Models\Fixture;

// Por qué un partido por jugar no tiene pronóstico. Hace la misma comprobación que el modelo de copas
// (HistorialDeCopas::armar): cada equipo necesita partidos de su liga antes del día del partido. Solo lee: no
// calcula fuerzas ni cambia nada del modelo.
final class SinPronostico
{
    private const SEGUNDOS_POR_DIA = 86400;

    public function __construct(private FuerzaEnSuLiga $fuerza) {}

    // "Sin pronóstico: X no tiene datos de su liga", o null si el modelo sí lo puede calcular (pronóstico en camino)
    public function motivo(Fixture $partido): ?string
    {
        $competicion = $partido->season->competition;

        // Las ligas con CSV usan el modelo de liga: ahí siempre se puede calcular
        if ($competicion->type === 'liga' && $competicion->csv_code) {
            return null;
        }

        // Mismo corte que el modelo: el inicio del día del partido (UTC)
        $corte = intdiv($partido->kickoff_at->getTimestamp(), self::SEGUNDOS_POR_DIA) * self::SEGUNDOS_POR_DIA;
        $sin = array_values(array_filter(
            [$partido->homeTeam, $partido->awayTeam],
            fn ($equipo) => $this->fuerza->ligaDe($equipo->id, $corte) === null,
        ));

        return match (count($sin)) {
            0 => null,
            1 => "Sin pronóstico: {$sin[0]->name} no tiene datos de su liga",
            default => "Sin pronóstico: {$sin[0]->name} y {$sin[1]->name} no tienen datos de su liga",
        };
    }
}
