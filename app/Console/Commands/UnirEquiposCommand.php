<?php

namespace App\Console\Commands;

use App\Models\Team;
use App\Services\Equipos\UnirEquipos;
use Illuminate\Console\Command;

class UnirEquiposCommand extends Command
{
    protected $signature = 'equipos:unir {queda : Id del equipo que se conserva} {sobra : Id del equipo que se borra}';

    protected $description = 'Junta dos equipos que son el mismo club (partidos, estadísticas y nombres pasan al primero)';

    public function handle(UnirEquipos $unir): int
    {
        $queda = Team::find($this->argument('queda'));
        $sobra = Team::find($this->argument('sobra'));

        if (! $queda || ! $sobra || $queda->is($sobra)) {
            $this->error('Indica dos equipos distintos que existan.');

            return self::FAILURE;
        }

        $unir->unir($queda, $sobra);
        $this->info("{$sobra->name} quedó unido a {$queda->name}.");

        return self::SUCCESS;
    }
}
