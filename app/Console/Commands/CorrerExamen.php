<?php

namespace App\Console\Commands;

use App\Futbol\Cruzado\FactoresDelEstudio;
use App\Futbol\Examen\GruposDelExamen;
use App\Futbol\Examen\ModeloCongelado;
use App\Futbol\Examen\MotorDelExamen;
use App\Futbol\Pronostico\VersionDelModelo;
use App\Models\Competition;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// Fase 4: pronostica estudio y exámenes con el modelo congelado y guarda cada opción en examen_opciones.
// No gasta consultas ni cambia el modelo. Lo ya hecho con la misma versión y huella se salta (--rehacer lo repite).
class CorrerExamen extends Command
{
    protected $signature = 'examen:correr
        {--periodo=* : estudio, examen_1 o examen_2 (sin esto, los tres)}
        {--liga= : solo esta liga (id)}
        {--sin-copas : no correr las copas}
        {--rehacer : volver a calcular lo ya hecho}';

    protected $description = 'Pronostica estudio y exámenes con el modelo congelado (Fase 4; no gasta consultas)';

    public function handle(): int
    {
        if ($diferencias = ModeloCongelado::diferencias()) {
            $this->error('El modelo no es el congelado para los exámenes: '.implode('; ', $diferencias).'.');

            return self::FAILURE;
        }

        FactoresDelEstudio::masMemoria();
        $periodos = $this->option('periodo') ?: array_keys(config('examenes.periodos'));

        if ($malos = array_diff($periodos, array_keys(config('examenes.periodos')))) {
            $this->error('Periodo desconocido: '.implode(', ', $malos).'.');

            return self::FAILURE;
        }

        $ligas = GruposDelExamen::ligas()
            ->when($this->option('liga'), fn ($c) => $c->filter(fn ($x) => $x[0]->id === (int) $this->option('liga')));

        foreach ($periodos as $periodo) {
            foreach ($ligas as [$liga, $grupo]) {
                // Un motor nuevo por liga y periodo: así se suelta la memoria de la liga anterior
                $this->correr($liga, $periodo, $grupo,
                    fn ($fila) => app(MotorDelExamen::class)->liga($liga, config("examenes.periodos.{$periodo}"), $fila));
            }

            if (! $this->option('sin-copas') && ! $this->option('liga')) {
                $this->correr(null, $periodo, 'copas', fn ($fila) => app(MotorDelExamen::class)->copas($periodo, $fila));
            }
        }

        $this->resumen();

        return self::SUCCESS;
    }

    // Una liga (o las copas) en un periodo: borra lo anterior, guarda las opciones y anota la corrida
    private function correr(?Competition $liga, string $periodo, string $grupo, callable $pronosticar): void
    {
        $nombre = $liga ? "{$liga->name} ({$liga->country})" : 'Copas';
        $corrida = DB::table('examen_corridas')->where('competition_id', $liga?->id)->where('periodo', $periodo)->first();

        if ($corrida && ! $this->option('rehacer')
            && $corrida->version === VersionDelModelo::version() && $corrida->huella === VersionDelModelo::huella()) {
            $this->line("{$nombre}, {$periodo}: ya hecho ({$corrida->partidos} partidos).");

            return;
        }

        $inicio = microtime(true);
        $filas = [];
        $partidos = $pronosticar(function (array $fila) use (&$filas, $periodo, $grupo) {
            $filas[] = $fila + ['periodo' => $periodo, 'grupo' => $grupo];
        });

        DB::transaction(function () use ($liga, $periodo, $filas, $partidos, $inicio) {
            DB::table('examen_opciones')->where('periodo', $periodo)
                ->when($liga, fn ($q) => $q->where('competition_id', $liga->id), fn ($q) => $q->where('grupo', 'copas'))
                ->delete();

            foreach (array_chunk($filas, 1000) as $bloque) {
                DB::table('examen_opciones')->insert($bloque);
            }

            DB::table('examen_corridas')->where('competition_id', $liga?->id)->where('periodo', $periodo)->delete();
            DB::table('examen_corridas')->insert([
                'competition_id' => $liga?->id, 'periodo' => $periodo,
                'version' => VersionDelModelo::version(), 'huella' => VersionDelModelo::huella(),
                'partidos' => $partidos, 'opciones' => count($filas), 'segundos' => (int) round(microtime(true) - $inicio),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        $this->line(sprintf('%s, %s: %d partidos, %d opciones (%d s, memoria máxima %d MB).', $nombre, $periodo, $partidos,
            count($filas), microtime(true) - $inicio, memory_get_peak_usage(true) / 1048576));
        unset($filas);
        gc_collect_cycles();
    }

    private function resumen(): void
    {
        $filas = DB::table('examen_opciones')->where('variante', 'oficial')
            ->selectRaw('grupo, periodo, count(distinct fixture_id) as partidos, count(*) as opciones')
            ->groupBy('grupo', 'periodo')->orderBy('grupo')->orderBy('periodo')->get();

        $this->newLine();
        $this->table(['Grupo', 'Periodo', 'Partidos', 'Opciones guardadas'],
            $filas->map(fn ($f) => [GruposDelExamen::nombre($f->grupo), $f->periodo, $f->partidos, $f->opciones])->all());
    }
}
