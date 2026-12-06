<?php

namespace App\Console\Commands;

use App\Apuestas\LiquidadorDeApuestas;
use App\Telegram\ResultadosDeApuestas;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class LiquidarApuestas extends Command
{
    protected $signature = 'apuestas:liquidar';

    protected $description = 'Liquida las apuestas con los resultados del historial de aciertos (no gasta consultas)';

    public function handle(LiquidadorDeApuestas $liquidador, ResultadosDeApuestas $avisos): int
    {
        $c = $liquidador->liquidarTodas();
        $this->info("Liquidadas: {$c['ganada']} ganadas, {$c['perdida']} perdidas, {$c['anulada']} anuladas.");
        $this->line("Pendientes: {$c['pendiente']} (de ellas, {$c['a_mano']} esperan que el usuario marque una selección).");

        // Aviso por Telegram de lo recién liquidado: si falla, liquidar igual termina bien
        try {
            if ($avisos->avisar()) {
                $this->line('Resultados avisados por Telegram.');
            }
        } catch (Throwable $e) {
            Log::warning('Telegram: no se pudo avisar los resultados ('.class_basename($e).').');
        }

        return self::SUCCESS;
    }
}
