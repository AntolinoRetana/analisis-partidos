<?php

namespace App\Console\Commands;

use App\Models\Absence;
use App\Models\AbsenceDoubt;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// Borra los usuarios del modo prueba y lo que hicieron (apuestas con sus patas y condiciones, ajustes y sesiones).
// Antes muestra cuántos registros va a borrar y pide confirmación. No toca nada más.
class PruebaQuitar extends Command
{
    protected $signature = 'prueba:quitar';

    protected $description = 'Borra los usuarios del modo prueba y lo que hayan creado (pide confirmación)';

    public function handle(): int
    {
        $ids = User::whereNotNull('prueba')->pluck('id');

        if ($ids->isEmpty()) {
            $this->info('No hay usuarios de prueba: nada que borrar.');

            return self::SUCCESS;
        }

        $apuestas = DB::table('bets')->whereIn('user_id', $ids)->pluck('id');
        $cuentas = [
            'Usuarios de prueba' => $ids->count(),
            'Apuestas' => $apuestas->count(),
            'Patas de apuestas' => DB::table('bet_legs')->whereIn('bet_id', $apuestas)->count(),
            'Condiciones (selecciones)' => DB::table('bet_selections')->whereIn('bet_id', $apuestas)->count(),
            'Ajustes de apuestas' => DB::table('bet_settings')->whereIn('user_id', $ids)->count(),
            'Sesiones abiertas' => DB::table('sessions')->whereIn('user_id', $ids)->count(),
        ];
        $this->table(['Qué', 'Registros'], collect($cuentas)->map(fn ($n, $que) => [$que, $n])->values()->all());
        $this->line('Total: '.array_sum($cuentas).' registros.');

        // Bajas y dudas son solo del administrador: si hubiera alguna, no se borra (queda sin autor)
        $marcas = Absence::whereIn('user_id', $ids)->count() + AbsenceDoubt::whereIn('user_id', $ids)->count();
        if ($marcas) {
            $this->warn("{$marcas} bajas o dudas marcadas por estos usuarios no se borran (cambian pronósticos): quedan sin autor.");
        }

        if (! $this->confirm('¿Borrar todo esto?', false)) {
            $this->info('No se borró nada.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($ids, $apuestas) {
            DB::table('bet_selections')->whereIn('bet_id', $apuestas)->delete();
            DB::table('bet_legs')->whereIn('bet_id', $apuestas)->delete();
            DB::table('bets')->whereIn('id', $apuestas)->delete();
            DB::table('bet_settings')->whereIn('user_id', $ids)->delete();
            DB::table('sessions')->whereIn('user_id', $ids)->delete();
            User::whereIn('id', $ids)->delete();
        });

        $this->info('Listo: usuarios de prueba y lo suyo, borrados.');

        return self::SUCCESS;
    }
}
