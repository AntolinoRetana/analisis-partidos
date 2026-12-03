<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Los CSV se descargan una vez por semana (martes de madrugada)
Schedule::command('csv:importar')->weeklyOn(2, '04:00')->timezone('America/El_Salvador')->withoutOverlapping();

// Próximos partidos de las ligas con CSV (el archivo solo trae unos días), cada mañana
Schedule::command('csv:proximos')->dailyAt('05:30')->timezone('America/El_Salvador')->withoutOverlapping();

// Temporada actual de las competiciones sin CSV y calendario de las 5 grandes ligas, cada mañana
Schedule::command('datos:actualizar')->dailyAt('06:00')->timezone('America/El_Salvador')->withoutOverlapping();

// Pronósticos de los próximos días, con los datos recién bajados
Schedule::command('pronosticos:generar')->dailyAt('06:30')->timezone('America/El_Salvador')->withoutOverlapping();

// Historial de aciertos, después de bajar resultados y goleadores (y los martes, las estadísticas del CSV)
Schedule::command('historial:marcar')->dailyAt('07:00')->timezone('America/El_Salvador')->withoutOverlapping();
