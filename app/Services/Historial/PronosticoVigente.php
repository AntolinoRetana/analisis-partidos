<?php

namespace App\Services\Historial;

use App\Models\Fixture;
use App\Models\Prediction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

// Qué pronóstico de un partido se muestra y se mide (puede haber uno por versión del modelo; los viejos no se borran):
// - Por jugar: solo el de la versión vigente (modelo.version). Si no hay, ninguno: "Pronóstico en camino".
// - Ya empezado: el último guardado antes del inicio, de la versión más alta (lo mismo usa PronosticosEnVivo).
final class PronosticoVigente
{
    public static function de(Fixture $partido, ?Collection $pronosticos = null, ?Carbon $ahora = null): ?Prediction
    {
        $pronosticos ??= $partido->predictions;
        $ahora ??= now();

        if ($partido->kickoff_at->gt($ahora)) {
            return self::elegir($pronosticos->where('model_version', (string) config('modelo.version')));
        }

        return self::elegir($pronosticos->filter(fn ($p) => $p->updated_at->lt($partido->kickoff_at)));
    }

    // Entre varios pronósticos (modelos o filas de la base con model_version, updated_at e id): la versión más alta
    // ("2.10" va después de "2.9") y, en la misma versión, el último guardado
    public static function elegir(iterable $pronosticos): mixed
    {
        $mejor = null;

        foreach ($pronosticos as $p) {
            if ($mejor === null || self::comparar($p, $mejor) > 0) {
                $mejor = $p;
            }
        }

        return $mejor;
    }

    private static function comparar(object $a, object $b): int
    {
        return version_compare($a->model_version, $b->model_version)
            ?: [(string) $a->updated_at, $a->id] <=> [(string) $b->updated_at, $b->id];
    }
}
