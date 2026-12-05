<?php

namespace App\Console\Commands;

use App\Futbol\Patrones\DetectorDePatrones;
use App\Futbol\Patrones\HistorialDePatrones;
use App\Models\Fixture;
use App\Services\Historial\PronosticoVigente;
use App\Services\Presentacion\TextoDeRachas;
use Illuminate\Console\Command;

class VerPatrones extends Command
{
    protected $signature = 'partido:patrones {partido : Id del partido}';

    protected $description = 'Muestra las rachas fuertes, las señales y la confianza de un partido (no gasta consultas)';

    // Mercados que se muestran en la tabla de señales
    private const MERCADOS = ['1x2', 'doble_oportunidad', 'ambos_marcan', 'goles', 'goles_local', 'goles_visita'];

    public function handle(HistorialDePatrones $historial): int
    {
        $partido = Fixture::with(['homeTeam', 'awayTeam', 'predictions.markets'])->find($this->argument('partido'));

        if (! $partido) {
            $this->error('No encuentro ese partido.');

            return self::FAILURE;
        }

        [$local, $visita] = [$partido->homeTeam->name, $partido->awayTeam->name];
        // Solo partidos anteriores al inicio (o a ahora, si aún no empieza)
        $corte = min($partido->kickoff_at->getTimestamp(), now()->getTimestamp());
        $detector = DetectorDePatrones::desdeConfig($historial->muestra($partido, $corte));

        $this->info("{$local} – {$visita}, ".$partido->kickoff_at->local()->format('d/m/Y H:i'));
        $this->newLine();
        $this->line('Rachas fuertes:');
        $rachas = $detector->rachas();

        foreach ($rachas as $r) {
            $this->line('  • '.TextoDeRachas::texto($r, $local, $visita));
        }

        if ($rachas === []) {
            $this->line('  (ninguna)');
        }

        $pronostico = PronosticoVigente::de($partido);

        if (! $pronostico) {
            $this->warn('Sin pronóstico guardado: no se muestran las señales.');

            return self::SUCCESS;
        }

        $this->newLine();
        $this->line("Opciones con 55 % o más (versión {$pronostico->model_version}):");
        $celda = fn (?array $f) => $f && $f['partidos'] > 0 ? sprintf('%d/%d (%.0f%%)', $f['pasaron'], $f['partidos'], 100 * $f['pasaron'] / $f['partidos']) : '-';
        $filas = [];

        foreach ($pronostico->markets->whereIn('market', self::MERCADOS)->where('probability', '>=', config('confianza.niveles.media')) as $m) {
            if ($s = $detector->senales($m->market, $m->selection)) {
                $filas[] = [$m->market, $m->selection, sprintf('%.1f%%', $m->probability * 100), ...array_map($celda, array_values($s)),
                    $m->confidence ?? '-', implode(', ', $m->reasons ?? [])];
            }
        }

        $this->table(['Mercado', 'Opción', 'Modelo', 'Temp. local (casa)', 'Temp. visita (fuera)', 'Últ. 5 local', 'Últ. 5 visita', 'H2H', 'Confianza', 'Motivos'], $filas);

        return self::SUCCESS;
    }
}
