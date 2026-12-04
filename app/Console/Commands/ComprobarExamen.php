<?php

namespace App\Console\Commands;

use App\Futbol\Examen\ModeloCongelado;
use App\Futbol\Pronostico\Pronosticador;
use App\Models\Fixture;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// Fase 4: revisa que el motor del examen dé lo mismo que el Pronosticador del día a día.
// Toma partidos ya examinados al azar, los pronostica con el Pronosticador (corte al inicio del día) y compara cada
// opción guardada. Las copas del estudio no entran: ahí los factores se ajustan cada semana, como en la calibración.
class ComprobarExamen extends Command
{
    // Diferencia máxima aceptada: el motor arranca cada ajuste desde el del día anterior y el Pronosticador desde cero
    private const TOLERANCIA = 0.0005;

    protected $signature = 'examen:comprobar {--partidos=30 : cuántos partidos revisar}';

    protected $description = 'Compara el motor del examen con el Pronosticador en partidos al azar (no cambia nada)';

    public function handle(Pronosticador $pronosticador): int
    {
        // Compara con el Pronosticador de hoy: solo tiene sentido con el modelo congelado
        if ($rechazo = ModeloCongelado::rechazo()) {
            $this->error($rechazo);

            return self::FAILURE;
        }

        $ids = DB::table('examen_opciones')->where('variante', 'oficial')
            ->where(fn ($q) => $q->where('modelo', 'liga')->orWhere('periodo', '!=', 'estudio'))
            ->distinct()->pluck('fixture_id')->shuffle()->take((int) $this->option('partidos'));

        if ($ids->isEmpty()) {
            $this->error('No hay partidos examinados. Corre primero: php artisan examen:correr');

            return self::FAILURE;
        }

        $opciones = $maxima = 0;
        $distintos = [];

        foreach ($ids as $id) {
            $fixture = Fixture::with('season.competition')->findOrFail($id);
            $corte = intdiv($fixture->kickoff_at->getTimestamp(), 86400) * 86400;
            $delDia = collect($pronosticador->pronosticar($fixture, $corte)->mercados)
                ->keyBy(fn (array $m) => "{$m['mercado']}|{$m['opcion']}");

            foreach (DB::table('examen_opciones')->where(['fixture_id' => $id, 'variante' => 'oficial'])->get() as $o) {
                $m = $delDia["{$o->mercado}|{$o->opcion}"] ?? null;
                $diferencia = $m ? abs($m['probabilidad'] - $o->probabilidad) : INF;
                $maxima = max($maxima, $diferencia);
                $opciones++;

                if ($diferencia > self::TOLERANCIA || ($m['confianza'] ?? null) !== $o->nivel) {
                    $distintos[] = [$id, "{$o->mercado} {$o->opcion}", $o->probabilidad, $m['probabilidad'] ?? '-', $o->nivel, $m['confianza'] ?? '-'];
                }
            }
        }

        $this->info(sprintf('%d partidos, %d opciones. Mayor diferencia de probabilidad: %.6f.', $ids->count(), $opciones, $maxima));

        if ($distintos !== []) {
            $this->table(['Partido', 'Opción', 'Examen', 'Pronosticador', 'Nivel examen', 'Nivel pronosticador'], array_slice($distintos, 0, 30));
            $this->error(count($distintos).' opciones no coinciden.');

            return self::FAILURE;
        }

        $this->info('Todas las opciones coinciden en probabilidad y nivel.');

        return self::SUCCESS;
    }
}
