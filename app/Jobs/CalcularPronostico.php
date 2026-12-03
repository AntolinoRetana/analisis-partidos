<?php

namespace App\Jobs;

use App\Futbol\Pronostico\Pronosticador;
use App\Futbol\Pronostico\SinDatosParaPronosticar;
use App\Models\Fixture;
use App\Services\Pronosticos\GuardadorDePronosticos;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

// Recalcula el pronóstico de un partido en segundo plano (tras un cambio hecho a mano)
class CalcularPronostico implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    // El modelo cruzado puede tardar un minuto la primera vez
    public int $timeout = 300;

    public function __construct(public int $partidoId) {}

    public function handle(Pronosticador $pronosticador, GuardadorDePronosticos $guardador): void
    {
        $partido = Fixture::with('season.competition')->find($this->partidoId);

        // Un partido empezado ya no cambia su pronóstico
        if (! $partido || $partido->status !== 'NS' || $partido->kickoff_at->lessThanOrEqualTo(now())) {
            return;
        }

        $ahora = now()->startOfMinute();

        try {
            $guardador->guardar($partido, $pronosticador->pronosticar($partido, $ahora->getTimestamp()), $ahora);
        } catch (SinDatosParaPronosticar) {
            // Sin datos no se guarda nada: el reporte lo explica
        }
    }
}
