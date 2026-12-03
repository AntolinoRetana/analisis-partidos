<?php

namespace App\Console\Commands;

use App\Futbol\Conteos\FactorDeArbitro;
use App\Futbol\Conteos\MercadosDeConteo;
use App\Futbol\Fuerza\AjusteDeFuerzas;
use App\Futbol\Fuerza\HistorialDeLiga;
use App\Futbol\Fuerza\Parametros;
use App\Futbol\Fuerza\PartidoJugado;
use App\Futbol\Goles\MatrizDeMarcadores;
use App\Futbol\Goles\MercadosDeGoles;
use App\Models\Competition;
use App\Futbol\Goles\Goleadores;
use App\Models\Fixture;
use App\Models\Scorer;
use App\Models\Season;
use App\Models\Team;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class ProbarPartido extends Command
{
    protected $signature = 'modelo:partido {local} {visita} {--fecha= : Fecha del partido (AAAA-MM-DD); por defecto, hoy} {--arbitro= : Nombre del árbitro, como en los datos (por ejemplo "M Oliver")}';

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

        $this->segundaLectura($ajuste, $partidos, $fecha->getTimestamp(), $p, $ascendidos, $local, $visita, $m);
        $this->conteos($ajuste, $partidos, $fecha->getTimestamp(), $ascendidos, $local, $visita);
        $this->goleadores($ultimo->season, array_filter($partidos, fn (PartidoJugado $x) => $x->temporada === $anio), [$local->id => $gl, $visita->id => $gv], [$local, $visita]);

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

    // xG: se muestra al lado, pero no cambia la probabilidad oficial
    private function segundaLectura(AjusteDeFuerzas $ajuste, array $partidos, int $corte, Parametros $p, array $ascendidos, Team $local, Team $visita, MercadosDeGoles $oficial): void
    {
        $conXg = array_filter($partidos, fn (PartidoJugado $x) => $x->tieneXg());
        $cuantos = fn (Team $t) => count(array_filter($conXg, fn ($x) => in_array($t->id, [$x->local, $x->visita], true)));

        $this->newLine();
        $this->info('Segunda lectura con xG (solo referencia, no cambia la probabilidad oficial)');

        if (min($cuantos($local), $cuantos($visita)) < 5) {
            $this->line("Pocos partidos con xG ({$local->name}: {$cuantos($local)}, {$visita->name}: {$cuantos($visita)}). Sin segunda lectura.");

            return;
        }

        $fuerzas = $ajuste->ajustar($partidos, $corte, $p, $ascendidos, dato: 'xg');
        [$gl, $gv] = $fuerzas->golesEsperados($local->id, $visita->id);
        $xg = new MercadosDeGoles(new MatrizDeMarcadores($gl, $gv, $p->rho));
        $pct = fn (float $x) => sprintf('%.1f%%', $x * 100);
        $fila = fn (string $nombre, callable $dato) => [$nombre, $dato($oficial), $dato($xg)];

        $this->table(['', 'Oficial (goles)', 'Con xG'], [
            ['Goles esperados', vsprintf('%.2f - %.2f', $oficial->todos()['goles_esperados']), sprintf('%.2f - %.2f', $gl, $gv)],
            $fila('1 / X / 2', fn ($m) => $pct($m->local()).' / '.$pct($m->empate()).' / '.$pct($m->visita())),
            $fila('Más de 2.5', fn ($m) => $pct($m->masDe(2.5))),
            $fila('Ambos marcan', fn ($m) => $pct($m->ambosMarcan())),
        ]);

        // Goles reales contra xG en los partidos con xG: marca si el equipo está teniendo suerte o puntería
        $this->table(['Equipo', 'Partidos con xG', 'Goles / xG a favor', 'Goles / xG en contra'], array_map(function (Team $t) use ($conXg) {
            $gf = $xf = $gc = $xc = 0.0;
            $n = 0;

            foreach ($conXg as $x) {
                if ($x->local === $t->id) {
                    [$gf, $xf, $gc, $xc] = [$gf + $x->golesLocal, $xf + $x->xgLocal, $gc + $x->golesVisita, $xc + $x->xgVisita];
                    $n++;
                } elseif ($x->visita === $t->id) {
                    [$gf, $xf, $gc, $xc] = [$gf + $x->golesVisita, $xf + $x->xgVisita, $gc + $x->golesLocal, $xc + $x->xgLocal];
                    $n++;
                }
            }

            return [$t->name, $n, sprintf('%.2f / %.2f', $gf / $n, $xf / $n), sprintf('%.2f / %.2f', $gc / $n, $xc / $n)];
        }, [$local, $visita]));
    }

    private const NOMBRES = ['corners' => 'Córners', 'tarjetas' => 'Tarjetas', 'remates' => 'Remates', 'remates_a_puerta' => 'Remates a puerta'];

    // Córners, tarjetas y remates
    private function conteos(AjusteDeFuerzas $ajuste, array $partidos, int $corte, array $ascendidos, Team $local, Team $visita): void
    {
        $pct = fn (float $x) => sprintf('%.1f%%', $x * 100);
        // Solo cuentan los partidos del último año: así una liga que dejó de tener datos sale "sin datos"
        $recientes = array_filter($partidos, fn (PartidoJugado $x) => $x->fecha >= $corte - 365 * 86400);
        $arbitro = $this->option('arbitro');
        $filas = [];

        foreach (self::NOMBRES as $dato => $nombre) {
            $cuantos = fn (Team $t) => count(array_filter($recientes,
                fn ($x) => in_array($t->id, [$x->local, $x->visita], true) && $x->valor($dato) !== null));

            if (min($cuantos($local), $cuantos($visita)) < config('modelo.minimo_partidos')) {
                $filas[] = [$nombre, 'sin datos', '', '', ''];

                continue;
            }

            $c = config("modelo.conteos.{$dato}");
            $fuerzas = $ajuste->ajustar($partidos, $corte, Parametros::desdeConfig($dato), $ascendidos, dato: $dato);
            [$ml, $mv] = $fuerzas->golesEsperados($local->id, $visita->id);
            $nota = '';

            if ($dato === 'tarjetas' && $arbitro) {
                $a = FactorDeArbitro::calcular($partidos, $arbitro, $corte, config('modelo.arbitro_acercar'));
                [$ml, $mv] = [$ml * $a['factor'], $mv * $a['factor']];
                $nota = $a['partidos'] > 0
                    ? sprintf(' · árbitro ×%.2f (%d partidos)', $a['factor'], $a['partidos'])
                    : ' · árbitro sin historial';
            }

            $m = new MercadosDeConteo($ml, $mv, $c['dispersion']);
            $lineas = config("modelo.lineas.{$dato}");
            $quien = $m->quienMas();
            $filas[] = [
                $nombre.$nota,
                sprintf('%.1f - %.1f (total %.1f)', $ml, $mv, $ml + $mv),
                collect($lineas['total'])->map(fn ($l) => "+{$l}: ".$pct($m->totalMasDe($l)))->join(' · '),
                collect($lineas['equipo'])->map(fn ($l) => "+{$l}: ".$pct($m->localMasDe($l)).' / '.$pct($m->visitaMasDe($l)))->join(' · '),
                $dato === 'tarjetas'
                    ? 'tarjeta para cada uno: '.$pct($m->ambosAlMenosUno())
                    : 'más el local / iguales / más la visita: '.implode(' / ', array_map($pct, $quien)),
            ];
        }

        $this->newLine();
        $this->table(['Mercado', 'Media local - visita', 'Total: más de', 'Por equipo: más de (local / visita)', 'Otros'], $filas);
    }

    // Goleador: reparte los goles esperados del equipo entre sus jugadores
    private function goleadores(Season $temporada, array $partidos, array $esperados, array $equipos): void
    {
        $pct = fn (float $x) => sprintf('%.1f%%', $x * 100);
        $c = config('modelo.goleador');
        $filas = [];

        foreach ($equipos as $t) {
            $suyos = array_filter($partidos, fn (PartidoJugado $x) => in_array($t->id, [$x->local, $x->visita], true));
            $goles = array_sum(array_map(fn ($x) => $x->local === $t->id ? $x->golesLocal : $x->golesVisita, $suyos));
            $jugadores = Scorer::where(['season_id' => $temporada->id, 'team_id' => $t->id])->get()
                ->map(fn (Scorer $s) => ['nombre' => $s->player_name, 'goles' => $s->goals, 'partidos' => $s->played ?? 0, 'penaltis' => $s->penalties ?? 0])
                ->all();
            $lista = $suyos ? Goleadores::calcular($esperados[$t->id], $goles / count($suyos), count($suyos), $jugadores, $c['minimo_partidos'], $c['acercar']) : [];

            if (! $lista) {
                $filas[] = [$t->name, 'sin datos de goleadores', '', '', '', ''];

                continue;
            }

            foreach (array_slice($lista, 0, $c['mostrar']) as $j) {
                $filas[] = [$t->name, $j['nombre'], $j['goles'].($j['penaltis'] ? " ({$j['penaltis']} pen.)" : '').' en '.$j['partidos'],
                    $pct($j['parte']), $pct($j['marca']), $pct($j['dos_o_mas'])];
            }
        }

        $this->newLine();
        $this->info('Goleador (si juega como hasta ahora en la temporada)');
        $this->table(['Equipo', 'Jugador', 'Goles en PJ', 'Parte de los goles del equipo', 'Marca', '2 o más'], $filas);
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
