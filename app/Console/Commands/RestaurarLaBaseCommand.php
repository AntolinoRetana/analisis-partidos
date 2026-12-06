<?php

namespace App\Console\Commands;

use App\Services\Operacion\CopiaDeLaBase;
use Illuminate\Console\Command;
use Throwable;

// Restaura una copia de la carpeta de copias. Antes guarda lo que hay ahora y pide escribir el nombre de la base.
class RestaurarLaBaseCommand extends Command
{
    protected $signature = 'base:restaurar {archivo : Nombre del archivo en la carpeta de copias, por ejemplo diaria-2026-12-05.dump}
        {--base= : Base en la que se restaura (por defecto, la del .env)}';

    protected $description = 'Restaura una copia de seguridad de la base (antes guarda una copia de lo que hay)';

    public function handle(CopiaDeLaBase $copia): int
    {
        $base = $this->option('base') ?: config('database.connections.pgsql.database');

        try {
            $copia->archivo($this->argument('archivo'));
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->warn("Se va a reemplazar el contenido de la base \"{$base}\" con {$this->argument('archivo')}.");
        $this->line('Las tablas examen_* quedan vacías (se regeneran con examen:correr).');

        if ($this->ask('Para seguir, escribe el nombre de la base') !== $base) {
            $this->error('El nombre no coincide: no se restauró nada.');

            return self::FAILURE;
        }

        try {
            $antes = $copia->copiaAntesDeRestaurar($base);
            $this->info("Copia de lo que había: {$antes}");
            $copia->restaurar($this->argument('archivo'), $base);
        } catch (Throwable $e) {
            $this->error('No se pudo restaurar: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Listo: la base \"{$base}\" quedó como en {$this->argument('archivo')}.");

        return self::SUCCESS;
    }
}
