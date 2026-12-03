<?php

namespace App\Console\Commands;

use App\Futbol\Pronostico\Pronosticador;
use App\Futbol\Pronostico\SinDatosParaPronosticar;
use App\Models\Fixture;
use App\Services\Pronosticos\GuardadorDePronosticos;
use Illuminate\Console\Command;

class GenerarPronosticos extends Command
{
    protected $signature = 'pronosticos:generar {--dias=3 : Partidos de los próximos días} {--partido=* : Solo estos ids de partido}';

    protected $description = 'Calcula y guarda los pronósticos de los próximos partidos (no gasta consultas)';

    public function handle(Pronosticador $pronosticador, GuardadorDePronosticos $guardador): int
    {
        // El mismo corte para todos: así se reutilizan los ajustes de cada liga
        $ahora = now()->startOfMinute();
        $partidos = Fixture::with(['season.competition', 'homeTeam', 'awayTeam'])
            ->where('status', 'NS')
            ->where('kickoff_at', '>', $ahora)
            ->when($this->option('partido'),
                fn ($q, $ids) => $q->whereIn('id', $ids),
                fn ($q) => $q->where('kickoff_at', '<=', $ahora->copy()->addDays((int) $this->option('dias'))))
            // Ligas activas y copas (las ligas extra solo dan datos al modelo cruzado)
            ->whereHas('season.competition', fn ($q) => $q->where('active', true)->orWhere('type', 'copa'))
            ->orderBy('kickoff_at')
            ->get();

        $filas = [];
        $sinDatos = 0;

        foreach ($partidos as $partido) {
            $nombre = "{$partido->homeTeam->name} - {$partido->awayTeam->name}";

            try {
                $p = $pronosticador->pronosticar($partido, $ahora->getTimestamp());
            } catch (SinDatosParaPronosticar $e) {
                $this->warn("{$nombre}: {$e->getMessage()}");
                $sinDatos++;

                continue;
            }

            $guardador->guardar($partido, $p, $ahora);
            $pct = fn (string $o) => sprintf('%.0f%%', $p->probabilidad('1x2', $o) * 100);
            $filas[] = [
                $partido->kickoff_at->copy()->local()->format('d/m H:i'), $nombre, $p->modelo,
                sprintf('%.2f - %.2f', $p->golesLocal, $p->golesVisita),
                "{$pct('local')} / {$pct('empate')} / {$pct('visita')}",
                implode(', ', array_diff($p->faltan, ['lesionados', 'alineaciones'])),
            ];
        }

        if ($filas) {
            $this->table(['Fecha', 'Partido', 'Modelo', 'Goles esperados', '1 / X / 2', 'Faltan (además de lesionados y alineaciones)'], $filas);
        }

        $this->info(count($filas).' pronósticos guardados (versión '.config('modelo.version').'), '.$sinDatos.' sin datos suficientes.');

        return self::SUCCESS;
    }
}
