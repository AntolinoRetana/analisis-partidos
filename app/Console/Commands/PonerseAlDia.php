<?php

namespace App\Console\Commands;

use App\Services\Operacion\EjecutorDeTareas;
use App\Services\Operacion\EsperaDeLaBase;
use App\Services\Operacion\TareasProgramadas;
use App\Telegram\FallosDelSistema;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

// Corre, en orden, las tareas programadas que no terminaron bien en su periodo (config/tareas.php).
// El scheduler lo llama cada hora: si la laptop estuvo apagada, se pone al día al encenderla.
// Una tarea que falla (sin internet, error de la fuente) no se marca como hecha y se reintenta en la siguiente hora.
// Las consultas a API-Football siguen pasando por el contador, que bloquea al llegar al límite del día.
class PonerseAlDia extends Command
{
    protected $signature = 'ponerse-al-dia
        {--ver : Solo mostrar el estado, sin correr nada}
        {--al-arrancar : Soltar el candado de una corrida cortada (la laptop se apagó a mitad); lo usa el contenedor al arrancar}';

    protected $description = 'Corre las tareas programadas que faltan hoy (o esta semana) y anota cuándo terminaron bien';

    public function handle(TareasProgramadas $tareas, EjecutorDeTareas $ejecutor, EsperaDeLaBase $base, FallosDelSistema $avisos): int
    {
        if ($this->option('ver')) {
            $this->estado($tareas);

            return self::SUCCESS;
        }

        // El candado y la lista de tareas viven en la base: primero hay que esperar a que responda (al arrancar
        // después de un corte de luz, PostgreSQL tarda unos segundos)
        if (! $base->esperar()) {
            $this->error('La base de datos no respondió en '.config('tareas.espera_base.segundos_maximo').' segundos. Se intenta en la próxima hora.');

            return self::FAILURE;
        }

        $candado = Cache::lock('ponerse-al-dia', 60 * config('tareas.candado_minutos'));

        if ($this->option('al-arrancar')) {
            $candado->forceRelease();
        }

        if (! $candado->get()) {
            $this->warn('Ya hay otra puesta al día corriendo.');

            return self::SUCCESS;
        }

        $fallos = 0;

        try {
            foreach (array_keys($tareas->lista()) as $tarea) {
                // Se revisa justo antes de correrla: una tarea anterior pudo terminar recién
                if (! $tareas->falta($tarea, now())) {
                    $this->line("{$tarea}: ya está al día.");

                    continue;
                }

                $this->line("{$tarea}: corriendo…");
                [$bien, $salida] = $ejecutor->ejecutar($tarea);
                $this->output->write($salida);

                if ($bien) {
                    $tareas->marcarBien($tarea, now());
                    $this->info("{$tarea}: terminó bien.");
                } else {
                    $tareas->marcarFallo($tarea, now(), $salida);
                    $this->error("{$tarea}: falló. Se reintenta en la próxima hora.");
                    $fallos++;

                    // Aviso por Telegram (una vez al día por tarea). La copia avisa por su cuenta y los fallos de
                    // Telegram no se avisan por Telegram.
                    if ($tarea !== 'base:copia' && ! str_starts_with($tarea, 'telegram:')) {
                        rescue(fn () => $avisos->tareaFallida($tarea, $salida), report: false);
                    }
                }
            }

            // Copia de la base de más de 36 horas (o ninguna): aviso por Telegram, una vez al día
            rescue(fn () => $avisos->revisarCopia(), report: false);
        } finally {
            $candado->release();
        }

        $this->estado($tareas);

        if ($fallos) {
            $this->warn("{$fallos} tarea(s) fallaron: quedan pendientes para la próxima hora.");
        }

        // Un fallo no es error del comando: el scheduler sigue y la próxima hora se reintenta
        return self::SUCCESS;
    }

    private function estado(TareasProgramadas $tareas): void
    {
        $zona = config('app.display_timezone');
        $filas = [];

        foreach ($tareas->estado() as $tarea => $f) {
            $hora = fn ($t) => $t ? CarbonImmutable::parse($t, 'UTC')->setTimezone($zona)->format('d/m H:i') : '-';
            $config = $tareas->lista()[$tarea];
            $cada = ['semana' => 'semanal', 'dia' => 'diaria', 'hora' => 'cada hora'][$config['cada']]
                .(isset($config['desde_hora']) ? " (desde las {$config['desde_hora']}:00)" : '');
            $filas[] = [$tarea, $cada, $hora($f?->terminada_at),
                $tareas->falta($tarea, now()) ? 'FALTA' : 'al día',
                $f?->error ? mb_strimwidth(str_replace("\n", ' ', $f->error), 0, 60, '…') : ''];
        }

        $this->newLine();
        $this->table(['Tarea', 'Cada', 'Terminó bien (hora local)', 'Estado', 'Último error'], $filas);
    }
}
