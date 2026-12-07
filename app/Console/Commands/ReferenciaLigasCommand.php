<?php

namespace App\Console\Commands;

use App\Services\Presentacion\ReferenciaDeLigas;
use Illuminate\Console\Command;

// Copas: guarda "Si jugaran como en sus ligas" y, después del partido, lo que pasó (solo presentación; sin consultas)
class ReferenciaLigasCommand extends Command
{
    protected $signature = 'referencia:ligas';

    protected $description = 'Guarda la referencia "Si jugaran como en sus ligas" de los partidos de copa y lo que pasó';

    public function handle(ReferenciaDeLigas $referencia): int
    {
        $c = $referencia->guardarProximos();
        $this->info("Por jugar: {$c['guardados']} guardados, {$c['sin_datos']} sin datos de su liga.");
        $this->info('Jugados con lo que pasó: '.$referencia->guardarLoQuePaso().'.');

        return self::SUCCESS;
    }
}
