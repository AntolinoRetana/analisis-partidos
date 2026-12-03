<?php

namespace App\Console\Commands;

use App\Futbol\Cruzado\FactoresDelEstudio;
use App\Futbol\Cruzado\HistorialDeCopas;
use App\Futbol\Goles\MatrizDeMarcadores;
use App\Futbol\Goles\MercadosDeGoles;
use App\Models\Competition;
use App\Models\Team;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class ProbarCopa extends Command
{
    protected $signature = 'modelo:copa {local} {visita} {competicion : Id, nombre o "país nombre" (por ejemplo "Spain Super Cup")}
        {--fecha= : Fecha del partido (AAAA-MM-DD); por defecto, hoy}
        {--neutral : Campo neutral (sin localía)}
        {--recalcular : Vuelve a ajustar los factores del estudio}';

    protected $description = 'Calcula un partido de copa o entre ligas distintas con el modelo cruzado (no gasta consultas)';

    // Con menos partidos contra otras ligas, el factor de la liga es poco fiable
    private const POCOS_CRUCES = 20;

    public function handle(HistorialDeCopas $copas, FactoresDelEstudio $estudio): int
    {
        $local = $this->unico(Team::porNombre($this->argument('local')), "el equipo \"{$this->argument('local')}\"");
        $visita = $this->unico(Team::porNombre($this->argument('visita')), "el equipo \"{$this->argument('visita')}\"");
        $copa = $this->unico(Competition::buscar($this->argument('competicion')), "la competición \"{$this->argument('competicion')}\"");

        if (! $local || ! $visita || ! $copa) {
            return self::FAILURE;
        }

        $fecha = Carbon::parse($this->option('fecha') ?? 'today', config('app.display_timezone'))->startOfDay()->utc();
        $neutral = (bool) $this->option('neutral');
        $partido = $copas->armar($copa, $local->id, $visita->id, $fecha->getTimestamp(), $neutral);

        if (! $partido) {
            $this->error('A uno de los dos equipos le faltan partidos de liga recientes: el modelo cruzado no puede calcularlo.');

            return self::FAILURE;
        }

        $f = $estudio->factores((bool) $this->option('recalcular'));
        [$gl, $gv] = $f->golesEsperados($partido);
        $rho = (float) config('modelo.parametros.rho');
        $m = new MercadosDeGoles(new MatrizDeMarcadores($gl, $gv, $rho));
        $ligas = Competition::whereIn('id', [$partido->ligaLocal, $partido->ligaVisita])->get()->keyBy('id');
        $pct = fn (float $x) => sprintf('%.1f%%', $x * 100);

        $this->info("{$local->name} vs {$visita->name} · {$copa->name} ({$copa->country}) · "
            .($neutral ? 'campo neutral' : "en casa de {$local->name}").' · datos de liga hasta el '.$fecha->copy()->subDay()->local()->format('d/m/Y'));

        $this->table(['Equipo', 'Su liga', 'Factor de la liga', 'Ataque en su liga', 'Goles que recibe en su liga'], array_map(fn ($x) => [
            $x[0]->name, $ligas[$x[1]]->name.' ('.$ligas[$x[1]]->country.')', sprintf('×%.2f', exp($f->fuerzaDeLiga($x[1]))),
            sprintf('×%.2f', exp($x[2])), sprintf('×%.2f', exp(-$x[3])),
        ], [[$local, $partido->ligaLocal, $partido->ataqueLocal, $partido->defensaLocal],
            [$visita, $partido->ligaVisita, $partido->ataqueVisita, $partido->defensaVisita]]));

        $this->line(sprintf('Goles esperados (90 minutos, sin prórroga ni penales): %.2f - %.2f', $gl, $gv));
        $this->table(['Mercado', 'Probabilidad'], [
            ['1 / X / 2', $pct($m->local()).' / '.$pct($m->empate()).' / '.$pct($m->visita())],
            ['1X / X2 / 12', $pct($m->localOEmpate()).' / '.$pct($m->empateOVisita()).' / '.$pct($m->localOVisita())],
            ['Más de 1.5 / 2.5 / 3.5', $pct($m->masDe(1.5)).' / '.$pct($m->masDe(2.5)).' / '.$pct($m->masDe(3.5))],
            ['Ambos marcan', $pct($m->ambosMarcan())],
            ['Marcadores', collect($m->marcadoresMasProbables())->map(fn ($x) => "{$x['local']}-{$x['visita']} ".$pct($x['probabilidad']))->join(', ')],
        ]);

        $this->avisos($f->partidosLiga, $f->mediaCompeticion, $copa, $ligas);

        return self::SUCCESS;
    }

    private function avisos(array $cruces, array $competiciones, Competition $copa, $ligas): void
    {
        foreach ($ligas as $liga) {
            if (($cruces[$liga->id] ?? 0) < self::POCOS_CRUCES && count($ligas) > 1) {
                $this->warn("{$liga->name} ({$liga->country}) tuvo solo ".($cruces[$liga->id] ?? 0).' partidos contra otras ligas en el estudio: su factor es poco fiable.');
            }
        }

        if (! isset($competiciones[$copa->id])) {
            $this->warn("{$copa->name} no estuvo en el estudio: se usa la media de todas las copas.");
        }

        $this->line('Córners, tarjetas y remates: sin datos en el modelo cruzado.');
    }

    private function unico($encontrados, string $que)
    {
        if ($encontrados->count() === 1) {
            return $encontrados->first();
        }

        $this->error($encontrados->isEmpty() ? "No encuentro {$que}."
            : "Hay varios: {$que} puede ser ".$encontrados->map(fn ($x) => "{$x->id} ({$x->name}".($x->country ? ", {$x->country}" : '').')')->join(', ').'. Usa el id.');

        return null;
    }
}
