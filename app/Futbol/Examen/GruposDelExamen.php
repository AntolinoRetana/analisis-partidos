<?php

namespace App\Futbol\Examen;

use App\Models\Competition;
use Illuminate\Support\Collection;

// Grupos de ligas del examen (config/examenes.php): ajuste, control, américa y otras europeas
final class GruposDelExamen
{
    // Todas las ligas con CSV, cada una con su grupo: [Competition, grupo]
    public static function ligas(): Collection
    {
        return Competition::where('type', 'liga')->whereNotNull('csv_code')->orderBy('id')->get()
            ->map(fn (Competition $c) => [$c, self::de($c)]);
    }

    public static function de(Competition $liga): string
    {
        foreach (config('examenes.grupos') as $clave => $grupo) {
            if (is_array($grupo['ligas']) && in_array([$liga->country, $liga->name], $grupo['ligas'], true)) {
                return $clave;
            }
        }

        return 'otras_europeas';
    }

    public static function nombre(string $grupo): string
    {
        return $grupo === 'copas' ? 'Copas (modelo cruzado)' : config("examenes.grupos.{$grupo}.nombre", $grupo);
    }
}
