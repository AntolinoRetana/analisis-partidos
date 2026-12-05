<?php

namespace App\Services\Historial;

use App\Evaluacion\ReglasDelFantasma;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// Los pronósticos en vivo que cuentan para medir el sistema en 2026/27 (práctica automática y avance hacia
// dinero_real): de cada partido ya empezado desde la primera regla del fantasma, el que elige PronosticoVigente (el
// último guardado antes del inicio, de la versión más alta: sin mirar el futuro), solo de la versión mínima de la
// regla de su fecha en adelante (config/apuestas.php, 'practica_automatica.reglas'). Solo pronósticos.
final class PronosticosEnVivo
{
    // [fixture_id => objeto con id, fixture_id, model_version, updated_at, kickoff_at]
    public function ultimos(Carbon $ahora): Collection
    {
        return DB::table('predictions as p')
            ->join('fixtures as f', 'f.id', '=', 'p.fixture_id')
            ->whereColumn('p.updated_at', '<', 'f.kickoff_at')
            ->where('f.kickoff_at', '>=', ReglasDelFantasma::inicio())
            ->where('f.kickoff_at', '<', $ahora)
            ->orderBy('p.fixture_id')
            ->get(['p.id', 'p.fixture_id', 'p.model_version', 'p.updated_at', 'f.kickoff_at'])
            ->groupBy('fixture_id')
            ->map(fn (Collection $deUnPartido) => PronosticoVigente::elegir($deUnPartido))
            // Las versiones se comparan como versiones ("2.10" va después de "2.9")
            ->filter(fn ($p) => version_compare($p->model_version, ReglasDelFantasma::para($p->kickoff_at)['version_minima'], '>='));
    }
}
