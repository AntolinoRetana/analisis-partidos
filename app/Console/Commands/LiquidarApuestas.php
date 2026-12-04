<?php

namespace App\Console\Commands;

use App\Apuestas\LiquidadorDeApuestas;
use Illuminate\Console\Command;

class LiquidarApuestas extends Command
{
    protected $signature = 'apuestas:liquidar';

    protected $description = 'Liquida las apuestas con los resultados del historial de aciertos (no gasta consultas)';

    public function handle(LiquidadorDeApuestas $liquidador): int
    {
        $c = $liquidador->liquidarTodas();
        $this->info("Liquidadas: {$c['ganada']} ganadas, {$c['perdida']} perdidas, {$c['anulada']} anuladas.");
        $this->line("Pendientes: {$c['pendiente']} (de ellas, {$c['a_mano']} esperan que el usuario marque una selección).");

        return self::SUCCESS;
    }
}
