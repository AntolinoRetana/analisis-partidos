<?php

namespace App\Console\Commands;

use App\Services\Csv\ImportadorDeTemporada;
use Illuminate\Console\Command;
use RuntimeException;

class ImportarProximos extends Command
{
    protected $signature = 'csv:proximos';

    protected $description = 'Guarda los próximos partidos de las ligas con CSV (football-data.co.uk, no gasta consultas)';

    public function handle(ImportadorDeTemporada $importador): int
    {
        try {
            [$guardados, $faltan] = $importador->proximos();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());
            report($e);

            return self::FAILURE;
        }

        foreach ($guardados as $liga => $cuantos) {
            $this->info("{$liga}: {$cuantos} partidos.");
        }

        if ($guardados === []) {
            $this->line('Los archivos no traen partidos de nuestras ligas en los próximos días.');
        }

        // Ligas que no cargamos (por ejemplo, la segunda de Escocia) o fechas sin temporada cargada
        if ($faltan) {
            $this->line('Sin guardar: '.implode(', ', $faltan).'.');
        }

        return self::SUCCESS;
    }
}
