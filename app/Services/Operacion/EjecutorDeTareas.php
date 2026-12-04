<?php

namespace App\Services\Operacion;

use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

// Corre un comando de artisan y devuelve [terminó bien, lo que escribió]. Un error no detiene a quien lo llama.
class EjecutorDeTareas
{
    public function ejecutar(string $tarea): array
    {
        $salida = new BufferedOutput;

        try {
            $codigo = Artisan::call($tarea, [], $salida);
        } catch (Throwable $e) {
            report($e);

            return [false, $salida->fetch().get_class($e).': '.$e->getMessage()];
        }

        return [$codigo === 0, $salida->fetch()];
    }
}
