<?php

namespace App\Evaluacion;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

// Reglas de la práctica automática (config/apuestas.php, 'practica_automatica.reglas'): versión mínima y niveles, cada
// una para los partidos que empiezan desde su día. Un cambio solo vale para partidos que empiezan después: las reglas
// ya usadas se anotan en practica_automatica_reglas y, si una vieja se edita o se quita, o una nueva empieza antes de
// hoy, comprobar() se niega (lo ya apostado no cambia). Solo lee la configuración y su tabla.
final class ReglasDelFantasma
{
    // [['desde' => 'AAAA-MM-DD', 'version_minima' => , 'niveles' => [...]], ...], de la más vieja a la más nueva
    public static function todas(): array
    {
        $reglas = config('apuestas.practica_automatica.reglas');
        $fechas = array_column($reglas, 'desde');

        if ($reglas === [] || $fechas !== array_values(array_unique($fechas)) || $fechas !== collect($fechas)->sort()->values()->all()) {
            throw new RuntimeException('Las reglas del fantasma deben ir de la más vieja a la más nueva, sin fechas repetidas.');
        }

        return $reglas;
    }

    // La regla de un partido según su inicio; null si empezó antes de la primera
    public static function para(Carbon|string $inicio): ?array
    {
        $inicio = Carbon::parse($inicio, 'UTC');
        $vale = null;

        foreach (self::todas() as $regla) {
            if ($inicio->gte(self::comienzo($regla['desde']))) {
                $vale = $regla;
            }
        }

        return $vale;
    }

    // Inicio de la primera regla, en UTC
    public static function inicio(): Carbon
    {
        return self::comienzo(self::todas()[0]['desde']);
    }

    // Comienzo de un día en hora de El Salvador, en UTC
    public static function comienzo(string $dia): Carbon
    {
        return Carbon::parse($dia, config('app.display_timezone'))->startOfDay()->utc();
    }

    // Antes de registrar: ninguna regla vieja cambió ni se quitó, y una nueva empieza hoy o después (salvo la primera
    // vez, cuando aún no hay ninguna anotada). Anota las nuevas.
    public static function comprobar(Carbon $ahora): void
    {
        $vistas = DB::table('practica_automatica_reglas')->pluck('regla', 'desde')->map(fn ($r) => json_decode($r, true));
        $reglas = collect(self::todas())->keyBy('desde');
        $hoy = $ahora->copy()->setTimezone(config('app.display_timezone'))->toDateString();

        foreach ($vistas as $desde => $regla) {
            if (! $reglas->has($desde) || $reglas[$desde] != $regla) {
                throw new RuntimeException("La regla del fantasma desde {$desde} cambió o se quitó. Lo ya apostado no cambia: "
                    .'devuélvela como estaba y agrega una regla nueva al final, con fecha de hoy o después.');
            }
        }

        foreach ($reglas->except($vistas->keys()) as $desde => $regla) {
            if ($vistas->isNotEmpty() && $desde < $hoy) {
                throw new RuntimeException("La regla nueva del fantasma empieza el {$desde}, antes de hoy ({$hoy}): "
                    .'un cambio solo vale para partidos que empiezan después.');
            }

            DB::table('practica_automatica_reglas')->insert(['desde' => $desde, 'regla' => json_encode($regla), 'vista_en' => $ahora]);
        }
    }
}
