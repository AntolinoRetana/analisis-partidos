<?php

namespace App\Console\Commands;

use App\Futbol\Tabla\TablaDeLiga;
use App\Models\Competition;
use App\Models\Team;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class VerTabla extends Command
{
    protected $signature = 'tabla:ver {liga : Nombre, por ejemplo "La Liga" o "Germany Bundesliga"} {--temporada= : Año de inicio; por defecto, la actual} {--fecha= : Tabla antes de esta fecha (AAAA-MM-DD)}';

    protected $description = 'Muestra la tabla calculada con los resultados guardados (no gasta consultas)';

    public function handle(TablaDeLiga $tablas): int
    {
        // Por nombre, "país nombre" o id; con dos del mismo nombre ("Bundesliga", "Serie A"), primero la activa
        $liga = Competition::buscar($this->argument('liga'))->where('type', 'liga')->sortByDesc('active')->first();

        if (! $liga) {
            $this->error('No encuentro esa liga.');

            return self::FAILURE;
        }

        $temporada = (int) ($this->option('temporada') ?? $liga->seasons()->where('current', true)->max('year'));
        $hasta = $this->option('fecha')
            ? Carbon::parse($this->option('fecha'), config('app.display_timezone'))->startOfDay()->utc()
            : now()->addYears(10);
        $filas = $tablas->en($liga, $temporada, $hasta);
        $nombres = Team::whereIn('id', array_column($filas, 'equipo'))->pluck('name', 'id');

        $this->info("{$liga->name} {$temporada}/".($temporada + 1));
        $margen = fn (?int $x) => $x === null ? '' : ($x > 0 ? "+{$x}" : (string) $x);

        $this->table(['#', 'Equipo', 'PJ', 'G', 'E', 'P', 'GF', 'GC', 'DG', 'Pts', 'Forma', 'Zona', 'Champions', 'Descenso', 'Decidido (aprox.)'],
            array_map(fn ($f) => [$f['puesto'], $nombres[$f['equipo']], $f['pj'], $f['g'], $f['e'], $f['p'], $f['gf'], $f['gc'],
                $f['dg'], $f['pts'], $f['forma'], $f['zona'] ?? '', $margen($f['distancias']['champions'] ?? null),
                $margen($f['distancias']['descenso'] ?? null), implode(', ', $f['decidido'])], $filas));
        $this->line('Champions y Descenso: puntos de margen sobre esa línea (negativo = puntos que le faltan).');

        return self::SUCCESS;
    }
}
