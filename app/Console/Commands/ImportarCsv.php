<?php

namespace App\Console\Commands;

use App\Models\Competition;
use App\Services\Csv\ImportadorDeTemporada;
use Illuminate\Console\Command;
use RuntimeException;

class ImportarCsv extends Command
{
    // La primera temporada que se guarda. 2021/22 es solo historia previa para pronosticar 2022/23.
    private const DESDE = 2021;

    protected $signature = 'csv:importar {--todas : Todas las temporadas desde 2021, no solo la actual}';

    protected $description = 'Importa los CSV de football-data.co.uk de las ligas activas';

    public function handle(ImportadorDeTemporada $importador): int
    {
        $ligas = Competition::where('active', true)->whereNotNull('csv_code')->get();

        if ($ligas->isEmpty()) {
            $this->error('No hay ligas activas con CSV. Corre primero: php artisan ligas:cargar');

            return self::FAILURE;
        }

        $resultado = self::SUCCESS;

        foreach ($ligas as $liga) {
            $actual = $liga->seasons()->where('current', true)->max('year');

            if (! $actual) {
                $this->error("{$liga->name}: no tiene temporada actual.");
                $resultado = self::FAILURE;

                continue;
            }

            foreach (range($this->option('todas') ? self::DESDE : $actual, $actual) as $anio) {
                try {
                    $total = $importador->importar($liga, $anio);
                    $this->info("{$liga->name} {$anio}: {$total} partidos.");
                } catch (RuntimeException $e) {
                    $this->error("{$liga->name} {$anio}: {$e->getMessage()}");
                    report($e);
                    $resultado = self::FAILURE;
                }
            }
        }

        return $resultado;
    }
}
