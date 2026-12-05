<?php

namespace App\Console\Commands;

use App\Services\Presentacion\EsperadosPasados;
use Illuminate\Console\Command;

// Llena esperados_pasados para "Cómo llegan" (solo presentación; no gasta consultas ni cambia el modelo)
class EsperadosPasadosCommand extends Command
{
    protected $signature = 'esperados:pasados {--ver : Solo dice cuántos faltan}';

    protected $description = 'Calcula lo que esperaba el modelo en los partidos jugados sin pronóstico (solo con datos de antes)';

    public function handle(): int
    {
        $pendientes = EsperadosPasados::pendientes()->count();
        $this->info("Partidos pendientes: {$pendientes}");

        if ($this->option('ver') || $pendientes === 0) {
            return self::SUCCESS;
        }

        $inicio = microtime(true);
        $barra = $this->output->createProgressBar($pendientes);
        $cuenta = EsperadosPasados::llenar(fn () => $barra->advance());
        $barra->finish();
        $this->newLine();
        $this->info(sprintf('Calculados: %d · sin datos: %d · %.0f s', $cuenta['calculados'], $cuenta['sin_datos'], microtime(true) - $inicio));

        return self::SUCCESS;
    }
}
