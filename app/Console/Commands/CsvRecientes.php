<?php

namespace App\Console\Commands;

use App\Models\Competition;
use App\Services\Csv\ImportadorDeTemporada;
use Illuminate\Console\Command;
use RuntimeException;

// Cada mañana (con ponerse-al-dia): córners, tarjetas y remates de los partidos ya jugados, para que el historial
// los marque al día siguiente sin esperar al csv:importar de la semana. Solo descarga de football-data.co.uk (no gasta
// consultas de ninguna API) y solo las ligas que seguimos con partidos pendientes.
class CsvRecientes extends Command
{
    protected $signature = 'csv:recientes';

    protected $description = 'Completa córners, tarjetas y remates de los partidos ya jugados de las ligas que seguimos (CSV de la temporada actual)';

    public function handle(ImportadorDeTemporada $importador): int
    {
        // Las ligas que se pronostican. Los archivos "new/" no traen estas estadísticas.
        $ligas = Competition::where('active', true)->whereNotNull('csv_code')
            ->where('csv_code', 'not like', 'new/%')->orderBy('id')->get();

        $resultado = self::SUCCESS;

        foreach ($ligas as $liga) {
            $temporada = $liga->seasons()->where('current', true)->orderByDesc('year')->first();

            if (! $temporada) {
                $this->error("{$liga->name}: no tiene temporada actual.");
                $resultado = self::FAILURE;

                continue;
            }

            try {
                ['completados' => $completados, 'siguen' => $siguen] = $importador->completarRecientes($liga, $temporada);
                $this->info("{$liga->name}: {$completados} partidos completados".($siguen ? ", {$siguen} siguen sin datos." : '.'));
            } catch (RuntimeException $e) {
                // Sin internet o archivo cortado: la tarea queda pendiente y se reintenta la hora siguiente
                $this->error("{$liga->name}: {$e->getMessage()}");
                report($e);
                $resultado = self::FAILURE;
            }
        }

        return $resultado;
    }
}
