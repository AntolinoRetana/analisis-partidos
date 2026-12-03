<?php

use App\Futbol\Patrones\HistorialDePatrones;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Team;
use App\Futbol\Patrones\MuestraDePatrones;
use App\Futbol\Patrones\PartidoDelEquipo;
use App\Models\Prediction;
use App\Services\Presentacion\ConfianzaDelPartido;
use App\Services\Presentacion\TextoDeRachas;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga']);
    $copa = Competition::create(['name' => 'Copa del Rey', 'country' => 'Spain', 'type' => 'copa']);
    $pasada = $liga->seasons()->create(['year' => 2025]);
    $actual = $liga->seasons()->create(['year' => 2026]);
    $copa2026 = $copa->seasons()->create(['year' => 2026]);
    [$this->a, $this->b, $c] = collect(['Atleti', 'Betis', 'Celta'])->map(fn ($n) => Team::create(['name' => $n, 'country' => 'Spain']))->all();

    $jugar = function ($temporada, $local, $visita, string $fecha, ?int $gl, ?int $gv, string $estado = 'FT') {
        return Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $local->id, 'away_team_id' => $visita->id,
            'kickoff_at' => $fecha, 'status' => $estado, 'home_goals' => $gl, 'away_goals' => $gv]);
    };

    $jugar($pasada, $this->a, $this->b, '2026-03-01 20:00', 2, 0)
        ->stats()->createMany([['team_id' => $this->a->id, 'corners' => 7], ['team_id' => $this->b->id, 'corners' => 3]]);
    $jugar($pasada, $this->b, $this->a, '2026-04-01 20:00', 1, 3);
    // La temporada 2026 empieza con un partido de otros equipos
    $jugar($actual, $c, $this->b, '2026-08-15 20:00', 0, 0);
    $jugar($actual, $this->a, $c, '2026-08-20 20:00', 1, 1);
    // Ganado en la mesa: no cuenta
    $jugar($copa2026, $c, $this->a, '2026-09-10 20:00', 3, 0, 'AWD');
    // Copa con prórroga: cuenta el marcador de los 90 minutos
    $jugar($copa2026, $this->b, $this->a, '2026-09-20 20:00', 1, 1, 'AET');
    $jugar($actual, $this->a, $this->b, '2026-10-01 20:00', 0, 1);
    // Después del corte: no cuenta
    $jugar($actual, $c, $this->a, '2026-11-20 20:00', 5, 0);
    $this->partido = $jugar($actual, $this->a, $this->b, '2026-12-05 20:00', null, null, 'NS');
});

it('lee solo partidos anteriores al corte, sin los ganados en la mesa, vistos desde cada equipo', function () {
    $m = app(HistorialDePatrones::class)->muestra($this->partido, Carbon::parse('2026-11-15')->getTimestamp());
    $resumen = fn (array $lista) => array_map(fn ($x) => [$x->casa, $x->golesPropios, $x->golesRival], $lista);

    expect($resumen($m->local))->toBe([[true, 0, 1], [false, 1, 1], [true, 1, 1], [false, 3, 1], [true, 2, 0]])
        ->and($resumen($m->visita))->toBe([[false, 1, 0], [true, 1, 1], [false, 0, 0], [true, 1, 3], [false, 0, 2]])
        // H2H visto desde el local del partido (Atleti), juegue donde juegue
        ->and($resumen($m->h2h))->toBe([[true, 0, 1], [false, 1, 1], [false, 3, 1], [true, 2, 0]])
        ->and($m->local[4]->estadisticas)->toBe(['corners' => [7, 3]])
        ->and($m->visita[4]->estadisticas)->toBe(['corners' => [3, 7]])
        // Su liga empezó el 15 de agosto
        ->and($m->inicioLocal)->toBe(Carbon::parse('2026-08-15 20:00')->getTimestamp())
        ->and(count($m->partidos('local', 'temporada')))->toBe(2);
});

it('escribe las rachas en español', function () {
    $racha = fn (string $sujeto, string $condicion, string $evento) => compact('sujeto', 'condicion', 'evento') + ['pasaron' => 9, 'partidos' => 10];

    expect(TextoDeRachas::texto($racha('local', 'casa', 'gana'), 'Chelsea', 'Liverpool'))->toBe('Chelsea ganó en 9 de sus últimos 10 en casa')
        ->and(TextoDeRachas::texto($racha('visita', 'todos', 'total_mas_2.5'), 'Chelsea', 'Liverpool'))
        ->toBe('En 9 de los últimos 10 partidos de Liverpool hubo más de 2.5 goles')
        ->and(TextoDeRachas::texto($racha('visita', 'fuera', 'corners_rival_mas_4.5'), 'Chelsea', 'Liverpool'))
        ->toBe('En 9 de los últimos 10 partidos de Liverpool fuera, su rival sacó más de 4.5 córners')
        ->and(TextoDeRachas::texto($racha('h2h', 'todos', 'tarjetas_rival_mas_1.5'), 'Chelsea', 'Liverpool'))
        ->toBe('Liverpool vio más de 1.5 tarjetas en 9 de los últimos 10 contra Chelsea');
});

it('el reporte muestra solo rachas de 10 partidos o más', function () {
    // El local: ganó sus últimos 5 en casa (2-0), antes empató 7 (2-2). Marcó en los 12.
    $local = array_merge(
        array_map(fn ($i) => new PartidoDelEquipo(2_000_000 - $i, true, 2, 0), range(1, 5)),
        array_map(fn ($i) => new PartidoDelEquipo(1_000_000 - $i, true, 2, 2), range(1, 7)),
    );
    $p = new Prediction(['details' => [
        'patrones' => (new MuestraDePatrones($local, [], []))->aArreglo(),
        'normal' => ['local' => ['gana' => 0.45, 'marca' => 0.7], 'visita' => []],
    ]]);
    $p->setRelation('markets', collect());

    $textos = array_column((new ConfianzaDelPartido($p, 'Chelsea', 'Liverpool'))->rachas(), 'texto');

    // "Ganó 5 de 5" queda fuera (pocos partidos); "marcó" en 10 o más sí sale
    expect($textos)->not->toBeEmpty()
        ->and(implode(' | ', $textos))->not->toContain('ganó')
        ->and(implode(' | ', $textos))->toContain('marcó');
});
