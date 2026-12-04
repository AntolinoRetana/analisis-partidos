<?php

namespace App\Services\Operacion;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Throwable;

// Después de un corte de luz, PostgreSQL tarda en arrancar: se reintenta cada pocos segundos hasta un máximo
// (config/tareas.php, 'espera_base') antes de correr las tareas.
final class EsperaDeLaBase
{
    // $prueba: cómo saber si la base responde (en las pruebas se cambia)
    public function __construct(private ?Closure $prueba = null) {}

    // true si la base respondió dentro del tiempo máximo
    public function esperar(): bool
    {
        $cada = max(1, (int) config('tareas.espera_base.cada_segundos'));
        $intentos = max(1, intdiv((int) config('tareas.espera_base.segundos_maximo'), $cada) + 1);

        for ($i = 1; $i <= $intentos; $i++) {
            if ($this->responde()) {
                return true;
            }

            if ($i < $intentos) {
                Sleep::for($cada)->seconds();
            }
        }

        return false;
    }

    private function responde(): bool
    {
        if ($this->prueba) {
            return (bool) ($this->prueba)();
        }

        try {
            DB::select('select 1');

            return true;
        } catch (Throwable) {
            // La conexión que falló se descarta: el siguiente intento abre una nueva
            DB::purge();

            return false;
        }
    }
}
