<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Los CSV se descargan una vez por semana (martes de madrugada)
Schedule::command('csv:importar')->weeklyOn(2, '04:00')->timezone('America/El_Salvador')->withoutOverlapping();
