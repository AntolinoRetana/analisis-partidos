<?php

namespace App\Services\Operacion;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

// Lleva la cuenta de cuándo terminó bien cada tarea programada (config/tareas.php) y dice cuáles faltan.
// Una tarea falta si no terminó bien en su periodo (hoy o esta semana, en hora de El Salvador) o si una tarea de la
// que depende terminó bien después que ella. Las de cada hora corren en cada corrida (una vez por hora).
final class TareasProgramadas
{
    public function lista(): array
    {
        return config('tareas.lista');
    }

    public function falta(string $tarea, CarbonInterface $ahora): bool
    {
        $hecha = $this->terminada($tarea);

        $config = $this->lista()[$tarea];

        if ($hecha === null || $hecha->lt($this->inicioDelPeriodo($config['cada'], $ahora, $config['desde_hora'] ?? 0))) {
            return true;
        }

        foreach ($this->lista()[$tarea]['depende'] as $otra) {
            if ($this->terminada($otra)?->gt($hecha)) {
                return true;
            }
        }

        return false;
    }

    // Inicio de la hora, del día o de la semana en hora local, devuelto en UTC. $desdeHora: el día de esa tarea empieza
    // a esa hora local (antes de esa hora sigue el periodo de ayer)
    public function inicioDelPeriodo(string $cada, CarbonInterface $ahora, int $desdeHora = 0): CarbonImmutable
    {
        if ($cada === 'hora') {
            return CarbonImmutable::instance($ahora)->utc()->startOfHour();
        }

        $enLocal = CarbonImmutable::instance($ahora)->setTimezone(config('app.display_timezone'));
        $local = $enLocal->startOfDay();

        if ($cada === 'dia' && $desdeHora > 0) {
            $local = $local->setTime($desdeHora, 0);

            return ($enLocal->lt($local) ? $local->subDay() : $local)->utc();
        }

        if ($cada === 'semana') {
            $dia = config('tareas.dia_de_la_semana');
            $local = $local->dayOfWeek === $dia ? $local : $local->previous($dia);
        }

        return $local->utc();
    }

    public function terminada(string $tarea): ?CarbonImmutable
    {
        $cuando = DB::table('tareas_programadas')->where('tarea', $tarea)->value('terminada_at');

        return $cuando ? CarbonImmutable::parse($cuando, 'UTC') : null;
    }

    public function marcarBien(string $tarea, CarbonInterface $cuando): void
    {
        $this->guardar($tarea, ['terminada_at' => $cuando, 'intentada_at' => $cuando, 'error' => null]);
    }

    // Falló: no se marca como hecha, solo se anota el intento y el error
    public function marcarFallo(string $tarea, CarbonInterface $cuando, string $error): void
    {
        $this->guardar($tarea, ['intentada_at' => $cuando, 'error' => mb_substr(trim($error), -1000)]);
    }

    public function estado(): array
    {
        $filas = DB::table('tareas_programadas')->get()->keyBy('tarea');

        return collect($this->lista())->keys()->mapWithKeys(fn ($t) => [$t => $filas[$t] ?? null])->all();
    }

    private function guardar(string $tarea, array $datos): void
    {
        $datos = array_map(fn ($v) => $v instanceof CarbonInterface ? CarbonImmutable::instance($v)->utc()->toDateTimeString() : $v, $datos);
        $existe = DB::table('tareas_programadas')->where('tarea', $tarea)->exists();

        $existe
            ? DB::table('tareas_programadas')->where('tarea', $tarea)->update($datos + ['updated_at' => now()])
            : DB::table('tareas_programadas')->insert($datos + ['tarea' => $tarea, 'created_at' => now(), 'updated_at' => now()]);
    }
}
