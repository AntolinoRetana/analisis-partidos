<?php

namespace App\Console\Commands;

use App\Services\Sincronizacion\ReaplicarGuardados;
use Illuminate\Console\Command;

class ReaplicarDatos extends Command
{
    protected $signature = 'datos:reaplicar';

    protected $description = 'Pasa lo ya descargado a las tablas (no gasta consultas)';

    public function handle(ReaplicarGuardados $guardados): int
    {
        $guardados->todo();
        $this->info('Listo.');

        return self::SUCCESS;
    }
}
