<?php

namespace App\Console\Commands;

use App\Services\Operacion\CopiaDeLaBase;
use App\Telegram\FallosDelSistema;
use Illuminate\Console\Command;
use Throwable;

// Copia diaria de la base (ponerse-al-dia la corre al final). Si falla, sale con error y se reintenta la hora siguiente.
class CopiaDeLaBaseCommand extends Command
{
    protected $signature = 'base:copia';

    protected $description = 'Copia de seguridad de la base (pg_dump comprimido, sin los datos de examen_*), fuera del proyecto';

    public function handle(CopiaDeLaBase $copia, FallosDelSistema $fallos): int
    {
        try {
            $r = $copia->copiaDiaria();
        } catch (Throwable $e) {
            $this->error('Copia de la base: '.$e->getMessage());
            // Aviso por Telegram (una vez al día); si el aviso falla, no pasa nada más
            rescue(fn () => $fallos->copiaFallida($e->getMessage()), report: false);

            return self::FAILURE;
        }

        $this->info(sprintf('Copia lista: %s (%.1f MB)%s.', $r['archivo'], $r['bytes'] / 1_000_000, $r['semanal'] ? ', también como semanal' : ''));

        return self::SUCCESS;
    }
}
