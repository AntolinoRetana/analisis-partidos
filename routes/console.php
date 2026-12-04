<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Tareas programadas (config/tareas.php): CSV de la semana (desde el martes), datos del día, próximos partidos,
// pronósticos e historial de aciertos. Cada hora se corre lo que falte: si la laptop estuvo apagada, se pone al día
// al encenderla. Lo que ya terminó bien no se repite.
// No lleva withoutOverlapping: el comando tiene su propio candado, que el contenedor suelta al arrancar.
Schedule::command('ponerse-al-dia')->hourly()->appendOutputTo(storage_path('logs/ponerse-al-dia.log'));
