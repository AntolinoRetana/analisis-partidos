<?php

namespace App\Console\Commands;

use App\Models\Team;
use App\Models\TeamAlias;
use App\Services\Equipos\Equivalencias;
use App\Services\Sincronizacion\ReaplicarGuardados;
use Illuminate\Console\Command;

// Aplica config/equipos.php a los nombres ya guardados (no gasta consultas)
class AplicarEquivalencias extends Command
{
    protected $signature = 'equipos:equivalencias';

    protected $description = 'Une a su equipo del CSV los nombres de otras fuentes que figuran en config/equipos.php';

    public function handle(Equivalencias $equivalencias, ReaplicarGuardados $guardados): int
    {
        $cambios = 0;

        foreach (config('equipos.equivalencias') as $base => $variantes) {
            $equipos = Team::where('csv_name', $base)->get();

            // El mismo nombre corto en dos países: no se adivina
            if ($equipos->count() !== 1) {
                continue;
            }

            $claves = array_map(fn ($v) => $equivalencias->normalizar($v), [$base, ...$variantes]);

            // Solo nombres que hoy apuntan a un equipo sin CSV; lo corregido a mano por el admin se respeta.
            // Tampoco se une un equipo de otro país ("Athletic Club" de Brasil no es el de Bilbao).
            $pais = $equipos->first()->country;
            $alias = TeamAlias::where('source', '!=', 'csv')->where('status', '!=', 'manual')
                ->whereHas('team', fn ($q) => $q->whereNull('csv_name'))
                ->with('team')
                ->get()
                ->filter(fn (TeamAlias $a) => in_array($equivalencias->normalizar($a->name), $claves, true)
                    && (! $pais || ! $a->team->country || $a->team->country === $pais));

            foreach ($alias as $a) {
                $equivalencias->asignar($a, $equipos->first());
                $a->update(['status' => 'auto']);
                $this->line("{$a->name} → {$base}");
                $cambios++;
            }
        }

        if ($cambios > 0) {
            $guardados->todo();
        }

        $this->info("Nombres unidos: {$cambios}.");

        return self::SUCCESS;
    }
}
