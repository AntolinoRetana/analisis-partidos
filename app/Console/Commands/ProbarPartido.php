<?php

namespace App\Console\Commands;

use App\Futbol\Fuerza\AjusteDeFuerzas;
use App\Futbol\Fuerza\HistorialDeLiga;
use App\Futbol\Fuerza\Parametros;
use App\Futbol\Fuerza\PartidoJugado;
use App\Futbol\Goles\MatrizDeMarcadores;
use App\Futbol\Goles\MercadosDeGoles;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Team;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class ProbarPartido extends Command
{
    protected $signature = 'modelo:partido {local} {visita} {--fecha= : Fecha del partido (AAAA-MM-DD); por defecto, hoy}';

    protected $description = 'Calcula un partido de liga con los datos anteriores a la fecha (no gasta consultas)';

    public function handle(AjusteDeFuerzas $ajuste, HistorialDeLiga $historial): int
    {
        $local = $this->equipo($this->argument('local'));
        $visita = $this->equipo($this->argument('visita'));

        if (! $local || ! $visita) {
            return self::FAILURE;
        }

        $fecha = Carbon::parse($this->option('fecha') ?? 'today', config('app.display_timezone'))->startOfDay()->utc();
        $ultimo = Fixture::where(fn ($q) => $q->where('home_team_id', $local->id)->orWhere('away_team_id', $local->id))
            ->where('kickoff_at', '<', $fecha)
            ->whereHas('season.competition', fn ($q) => $q->where('type', 'liga'))
            ->latest('kickoff_at')
            ->first();

        if (! $ultimo) {
            $this->error("No hay partidos de liga de {$local->name} antes de esa fecha.");

            return self::FAILURE;
        }

        $liga = $ultimo->season->competition;
        $anio = $ultimo->season->year;
        $partidos = $historial->partidos($liga, $fecha);
        $equipos = $historial->equipos($liga, $anio);
        $ascendidos = HistorialDeLiga::ascendidos($equipos, $historial->equipos($liga, $anio - 1));
        $p = Parametros::desdeConfig();
        $fuerzas = $ajuste->ajustar($partidos, $fecha->getTimestamp(), $p, $ascendidos);
        [$gl, $gv] = $fuerzas->golesEsperados($local->id, $visita->id);
        $m = new MercadosDeGoles(new MatrizDeMarcadores($gl, $gv, $p->rho));
        $ranking = array_flip($fuerzas->ranking($equipos));
        $pct = fn (float $x) => sprintf('%.1f%%', $x * 100);

        $this->info("{$local->name} vs {$visita->name} · {$liga->name} {$anio}/".($anio + 1)." · datos hasta el {$fecha->copy()->subDay()->local()->format('d/m/Y')}");
        $this->line(sprintf('Localía de la liga ×%.2f · goles esperados %.2f - %.2f', exp($fuerzas->localia), $gl, $gv));
        $this->table(['Equipo', 'Ataque', 'Goles que recibe', 'Puesto en fuerza', 'Partidos usados'], array_map(fn (Team $t) => [
            $t->name, sprintf('×%.2f', exp($fuerzas->ataque($t->id))), sprintf('×%.2f', exp(-$fuerzas->defensa($t->id))),
            isset($ranking[$t->id]) ? ($ranking[$t->id] + 1).' de '.count($ranking) : '-', $fuerzas->partidos[$t->id] ?? 0,
        ], [$local, $visita]));

        $this->table(['Mercado', 'Probabilidad'], [
            ['1 / X / 2', $pct($m->local()).' / '.$pct($m->empate()).' / '.$pct($m->visita())],
            ['1X / X2 / 12', $pct($m->localOEmpate()).' / '.$pct($m->empateOVisita()).' / '.$pct($m->localOVisita())],
            ['Más de 1.5 / 2.5 / 3.5', $pct($m->masDe(1.5)).' / '.$pct($m->masDe(2.5)).' / '.$pct($m->masDe(3.5))],
            ['Ambos marcan', $pct($m->ambosMarcan())],
            ['Marcadores', collect($m->marcadoresMasProbables())->map(fn ($x) => "{$x['local']}-{$x['visita']} ".$pct($x['probabilidad']))->join(', ')],
        ]);

        foreach ([$local, $visita] as $equipo) {
            $this->line("Últimos 5 de {$equipo->name}:");
            $this->table(['Fecha', 'Rival', 'Condición', 'Resultado'], array_map(function (PartidoJugado $x) use ($equipo, $ranking) {
                $casa = $x->local === $equipo->id;
                $rival = Team::find($casa ? $x->visita : $x->local);
                [$a, $b] = $casa ? [$x->golesLocal, $x->golesVisita] : [$x->golesVisita, $x->golesLocal];
                $puesto = isset($ranking[$rival->id]) ? ' ('.($ranking[$rival->id] + 1).'.º)' : '';

                return [Carbon::createFromTimestamp($x->fecha)->local()->format('d/m'), $rival->name.$puesto,
                    $casa ? 'casa' : 'fuera', "{$a}-{$b} ".($a > $b ? 'G' : ($a === $b ? 'E' : 'P'))];
            }, array_slice(array_values(array_filter($partidos, fn ($x) => in_array($equipo->id, [$x->local, $x->visita], true))), -5)));
        }

        return self::SUCCESS;
    }

    private function equipo(string $nombre): ?Team
    {
        $encontrados = Team::whereRaw('lower(name) = ?', [mb_strtolower($nombre)])
            ->orWhereRaw('lower(csv_name) = ?', [mb_strtolower($nombre)])
            ->get();

        if ($encontrados->count() !== 1) {
            $this->error($encontrados->isEmpty() ? "No encuentro el equipo \"{$nombre}\"." : "Hay varios equipos llamados \"{$nombre}\".");

            return null;
        }

        return $encontrados->first();
    }
}
