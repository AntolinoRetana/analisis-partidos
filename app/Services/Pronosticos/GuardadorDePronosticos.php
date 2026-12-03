<?php

namespace App\Services\Pronosticos;

use App\Futbol\Pronostico\Pronostico;
use App\Futbol\Pronostico\VersionDelModelo;
use App\Models\Fixture;
use App\Models\Prediction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

// Guarda un pronóstico. Hasta el inicio del partido se reemplaza con cada cálculo nuevo;
// desde el inicio queda fijo: es el que se compara con el resultado.
class GuardadorDePronosticos
{
    public function guardar(Fixture $partido, Pronostico $p, Carbon $datosHasta): Prediction
    {
        if ($partido->kickoff_at->lessThanOrEqualTo(now())) {
            throw new RuntimeException('El partido ya empezó: su pronóstico no se cambia.');
        }

        return DB::transaction(function () use ($partido, $p, $datosHasta) {
            $guardado = Prediction::updateOrCreate(
                ['fixture_id' => $partido->id, 'model_version' => VersionDelModelo::version()],
                [
                    'fingerprint' => VersionDelModelo::huella(),
                    'model' => $p->modelo,
                    'data_until' => $datosHasta,
                    'expected_home' => round($p->golesLocal, 3),
                    'expected_away' => round($p->golesVisita, 3),
                    'missing' => $p->faltan,
                    'details' => $p->detalles,
                    'absences' => $p->detalles['bajas']['estado'] ?? 'sin_revisar',
                ],
            );

            $guardado->markets()->delete();
            $guardado->markets()->createMany(array_map(fn (array $m) => [
                'market' => $m['mercado'],
                'selection' => mb_substr($m['opcion'], 0, 120),
                'probability' => round($m['probabilidad'], 5),
                'confidence' => $m['confianza'] ?? null,
                'signals' => $m['senales'] ?? null,
                'reasons' => ($m['motivos'] ?? []) ?: null,
                'usual' => $m['normal'] ?? null,
                'probability_base' => isset($m['sin_bajas']) ? round($m['sin_bajas'], 5) : null,
            ], $p->mercados));

            return $guardado;
        });
    }
}
