<?php

namespace App\Console\Commands;

use App\Models\Fixture;
use App\Services\Historial\MarcadorDeAciertos;
use Illuminate\Console\Command;

class MarcarHistorial extends Command
{
    protected $signature = 'historial:marcar {--todo : Revisar todos los partidos, no solo los recientes}';

    protected $description = 'Marca acierto o fallo en los pronósticos de los partidos ya empezados (no gasta consultas)';

    public function handle(MarcadorDeAciertos $marcador): int
    {
        // Partidos ya empezados con pronóstico; sin --todo, solo los de los últimos días
        $partidos = Fixture::query()
            ->where('kickoff_at', '<=', now())
            ->whereHas('predictions')
            ->when(! $this->option('todo'), fn ($q) => $q->where('kickoff_at', '>=', now()->subDays(config('historial.revisar_dias'))))
            ->with('predictions.markets')
            ->orderBy('kickoff_at')
            ->get();

        $total = [];

        foreach ($partidos as $partido) {
            foreach ($partido->predictions as $p) {
                foreach ($marcador->marcar($p, $partido) as $estado => $n) {
                    $total[$estado] = ($total[$estado] ?? 0) + $n;
                }
            }
        }

        $this->info("{$partidos->count()} partidos revisados.");
        $this->table(['Estado', 'Opciones'], collect($total)->map(fn ($n, $e) => [str_replace('_', ' ', $e), $n])->values()->all());

        return self::SUCCESS;
    }
}
