<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\ReferenciaLigas;
use App\Models\Team;
use App\Models\User;
use App\Services\Presentacion\EnEstaCopa;
use App\Services\Presentacion\EnSuLiga;
use App\Services\Presentacion\ReferenciaDeLigas;
use Illuminate\Support\Facades\File;

// Partidos de copa: "En su liga", "En esta Champions" y "Si jugaran como en sus ligas" (solo presentación)
beforeEach(function () {
    $this->travelTo('2026-12-01 12:00');
    $ligaA = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    // Liga que solo trae el marcador (como las new/)
    $ligaB = Competition::create(['name' => 'Eliteserien', 'country' => 'Norway', 'type' => 'liga', 'csv_code' => 'new/NOR', 'active' => false]);
    $copa = Competition::create(['name' => 'UEFA Champions League', 'country' => 'World', 'type' => 'copa', 'active' => true]);
    $a = $ligaA->seasons()->create(['year' => 2026, 'current' => true]);
    $b = $ligaB->seasons()->create(['year' => 2026, 'current' => true]);
    $this->copa = $copa->seasons()->create(['year' => 2026, 'current' => true]);
    $this->e = collect(['A1', 'A2', 'A3', 'B1', 'B2', 'C1'])->mapWithKeys(fn ($n) => [$n => Team::create(['name' => $n, 'csv_name' => $n])]);
    $e = $this->e;

    // [local, visita, fecha, goles, córners local, córners visita]; remates = córners × 3, al arco = córners
    $jugar = function ($temporada, $l, $v, $fecha, array $goles, ?array $corners = null, ?array $mt = null) use ($e) {
        $f = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $e[$l]->id, 'away_team_id' => $e[$v]->id,
            'kickoff_at' => $fecha, 'status' => 'FT', 'home_goals' => $goles[0], 'away_goals' => $goles[1],
            'home_goals_ht' => $mt[0] ?? null, 'away_goals_ht' => $mt[1] ?? null]);

        foreach ($corners ? [$l => $corners[0], $v => $corners[1]] : [] as $equipo => $c) {
            $f->stats()->create(['team_id' => $e[$equipo]->id, 'corners' => $c, 'shots' => 3 * $c, 'shots_on_target' => $c, 'yellow_cards' => 2, 'red_cards' => 0]);
        }

        return $f;
    };
    $jugar($a, 'A1', 'A2', '2026-10-01 19:00', [2, 0], [7, 3]);
    $jugar($a, 'A2', 'A1', '2026-10-08 19:00', [1, 1], [6, 2]);
    $jugar($a, 'A1', 'A3', '2026-10-15 19:00', [3, 1], [9, 1]);
    $jugar($a, 'A2', 'A3', '2026-10-20 19:00', [0, 0], [4, 4]);
    // Después del partido de copa: no cuenta
    $jugar($a, 'A1', 'A2', '2026-12-05 19:00', [5, 0], [20, 0]);
    $jugar($b, 'B1', 'B2', '2026-10-02 17:00', [1, 2]);
    $jugar($b, 'B2', 'B1', '2026-10-09 17:00', [0, 3]);
    // Antes en esta Champions
    $jugar($this->copa, 'B2', 'A1', '2026-11-05 20:00', [1, 2], null, [0, 1]);

    $porJugar = fn ($l, $v, $fecha) => Fixture::create(['season_id' => $this->copa->id, 'home_team_id' => $e[$l]->id,
        'away_team_id' => $e[$v]->id, 'kickoff_at' => $fecha, 'status' => 'NS']);
    $this->ab = $porJugar('A1', 'B1', '2026-12-03 20:00');
    $this->mismaLiga = $porJugar('A2', 'A3', '2026-12-03 21:00');
    $this->sinLiga = $porJugar('C1', 'A2', '2026-12-04 20:00');

    $this->admin = User::factory()->create();
    $this->admin->forceFill(['role' => User::ADMIN])->save();
});

it('el local va con sus partidos en casa y la visita fuera, solo de antes del inicio, al lado del promedio de su liga', function () {
    $r = app(EnSuLiga::class)->de($this->ab);
    $casa = $r['local']['vistas']['casa'];

    // A1 en casa: 10-01 y 10-15 (el del 12-05 es después del partido de copa)
    expect($r['local']['liga'])->toBe('La Liga')->and($r['local']['principal'])->toBe('casa')
        ->and($casa['partidos'])->toBe(2)
        ->and($casa['datos']['goles'])->toBe(['favor' => 2.5, 'contra' => 0.5, 'partidos' => 2])
        ->and($casa['datos']['corners'])->toBe(['favor' => 8.0, 'contra' => 2.0, 'partidos' => 2])
        ->and($casa['datos']['remates'])->toBe(['favor' => 24.0, 'contra' => 6.0, 'partidos' => 2])
        ->and($casa['datos']['tarjetas'])->toBe(['favor' => 2.0, 'contra' => 2.0, 'partidos' => 2])
        // La liga: los locales en casa (7, 6, 9, 4 a favor; 3, 2, 1, 4 en contra)
        ->and($casa['liga']['corners'])->toBe(['favor' => 6.5, 'contra' => 2.5, 'partidos' => 4])
        // "Ver todos": A1 en sus 3 partidos (7, 2, 9 a favor; 3, 6, 1 en contra)
        ->and($r['local']['vistas']['todos']['datos']['corners'])->toBe(['favor' => 6.0, 'contra' => 3.3, 'partidos' => 3])
        ->and($r['local']['vistas']['fuera']['partidos'])->toBe(1);

    // B1 fuera: un partido (0-3); su liga solo trae el marcador
    $fuera = $r['visita']['vistas']['fuera'];
    expect($r['visita']['principal'])->toBe('fuera')
        ->and($fuera['partidos'])->toBe(1)
        ->and($fuera['datos']['goles'])->toBe(['favor' => 3.0, 'contra' => 0.0, 'partidos' => 1])
        ->and($fuera['datos']['corners'])->toBeNull()
        ->and($fuera['liga']['corners'])->toBeNull()
        ->and($r['distintas'])->toBeTrue()
        ->and(app(EnSuLiga::class)->de($this->mismaLiga)['distintas'])->toBeFalse();
});

it('un equipo sin liga con datos sale sin datos, y un dato que su liga no trae sale con "—"', function () {
    expect(app(EnSuLiga::class)->de($this->sinLiga)['local'])->toBeNull();

    $html = $this->actingAs($this->admin)->get("/partidos/{$this->ab->id}")->assertOk()->getContent();
    expect($html)->toContain('En su liga')->toContain('Ligas distintas: los números no se comparan directo')
        ->toContain('—: sin datos de su liga')
        ->toContain('Referencia sin ajuste por fuerza de liga: no es pronóstico');

    $this->actingAs($this->admin)->get("/partidos/{$this->sinLiga->id}")->assertOk()->assertSee('— sin datos de su liga');
});

it('"En esta Champions": sus partidos anteriores en esta copa, con marcador, medio tiempo y dónde', function () {
    $r = app(EnEstaCopa::class)->de($this->ab);

    expect($r['local']['partidos'])->toHaveCount(1)
        ->and($r['local']['partidos'][0])->toMatchArray(['rival' => 'B2', 'favor' => 2, 'contra' => 1, 'mt_favor' => 1, 'mt_contra' => 0, 'donde' => 'fuera', 'resultado' => 'G'])
        ->and($r['local']['goles'])->toBe(['favor' => 2.0, 'contra' => 1.0])
        ->and($r['visita']['partidos'])->toBe([])->and($r['visita']['goles'])->toBeNull();

    $this->actingAs($this->admin)->get("/partidos/{$this->ab->id}")->assertSee('En esta Champions')->assertSee('MT 1-0');
});

it('la referencia: promedio de lo que hace cada uno en su liga y lo que recibe el rival; se guarda y después lo que pasó, solo con datos reales', function () {
    // A2 en casa: córners 6 y 4 a favor, 2 y 4 en contra; A3 fuera: 1 y 4 a favor, 9 y 4 en contra
    $r = ReferenciaDeLigas::calcular(app(EnSuLiga::class)->de($this->mismaLiga));
    expect($r['corners'])->toBe(['local' => 5.75, 'visita' => 2.75])
        ->and(ReferenciaDeLigas::calcular(app(EnSuLiga::class)->de($this->ab))['corners'])->toBeNull()
        ->and(ReferenciaDeLigas::calcular(app(EnSuLiga::class)->de($this->sinLiga)))->toBeNull();

    $this->artisan('referencia:ligas')->assertSuccessful();
    $ref = ReferenciaLigas::where('fixture_id', $this->mismaLiga->id)->sole();
    expect(ReferenciaLigas::count())->toBe(2)
        ->and($ref->total('corners'))->toBe(8.5)
        ->and($ref->total('remates'))->toBe(25.5)
        ->and($ref->partidos_local)->toBe(2)
        ->and($ref->real_goles)->toBeNull();

    // Terminado sin estadísticas (copas en el plan gratis): solo los goles
    $this->mismaLiga->update(['status' => 'FT', 'home_goals' => 2, 'away_goals' => 1]);
    $this->artisan('referencia:ligas')->assertSuccessful();
    expect($ref->fresh()->real_goles)->toBe(3)->and($ref->fresh()->real_corners)->toBeNull();

    // Si un día llegan los córners, se completan; lo ya guardado no cambia
    foreach ([[$this->mismaLiga->home_team_id, 6], [$this->mismaLiga->away_team_id, 5]] as [$equipo, $c]) {
        $this->mismaLiga->stats()->create(['team_id' => $equipo, 'corners' => $c, 'shots' => 10, 'shots_on_target' => 4, 'yellow_cards' => 1, 'red_cards' => 0]);
    }
    $this->artisan('referencia:ligas')->assertSuccessful();
    expect($ref->fresh()->only(['real_goles', 'real_corners', 'remates_local']))->toBe(['real_goles' => 3, 'real_corners' => 11, 'remates_local' => $ref->remates_local]);
});

it('en la tarjeta de la lista: una línea chica "Ref. ligas" solo si hay datos', function () {
    foreach ([$this->ab, $this->mismaLiga] as $f) {
        $p = Prediction::create(['fixture_id' => $f->id, 'model_version' => config('modelo.version'), 'fingerprint' => 'x', 'model' => 'cruzado',
            'data_until' => '2026-12-01', 'expected_home' => 1.5, 'expected_away' => 1.1, 'missing' => [], 'details' => []]);
        foreach (['local' => 0.45, 'empate' => 0.27, 'visita' => 0.28] as $o => $x) {
            $p->markets()->create(['market' => '1x2', 'selection' => $o, 'probability' => $x, 'confidence' => 'baja', 'usual' => 0.4]);
        }
    }
    $this->artisan('referencia:ligas')->assertSuccessful();

    $html = $this->actingAs($this->admin)->get('/dashboard?nivel=todos')->assertOk()->getContent();
    // Solo A2 – A3 tiene córners y remates en las dos ligas
    expect(substr_count($html, 'data-ref-ligas'))->toBe(1)
        ->and($html)->toContain('Ref. ligas: 🚩 8.5 · 👟 25.5 · 🎯 8.5');
});

it('en PC, las tarjetas de copa van debajo de "Confianza por mercado"; los conteos sin datos, en una sola línea', function () {
    $ligaA = Competition::where('name', 'La Liga')->value('id');
    $ligaB = Competition::where('name', 'Eliteserien')->value('id');
    $lado = fn ($liga) => ['liga' => $liga, 'factor_liga' => 1.2, 'ataque' => 1.1, 'recibe' => 0.9];
    $p = Prediction::create(['fixture_id' => $this->ab->id, 'model_version' => config('modelo.version'), 'fingerprint' => 'x', 'model' => 'cruzado',
        'data_until' => '2026-12-01', 'expected_home' => 1.5, 'expected_away' => 1.1,
        'missing' => ['corners', 'tarjetas', 'remates', 'remates_a_puerta', 'lesionados', 'alineaciones'],
        'details' => ['neutral' => false, 'local' => $lado($ligaA), 'visita' => $lado($ligaB), 'goleadores' => ['local' => [], 'visita' => []]]]);
    foreach (['local' => 0.45, 'empate' => 0.27, 'visita' => 0.28] as $o => $x) {
        $p->markets()->create(['market' => '1x2', 'selection' => $o, 'probability' => $x, 'confidence' => 'baja', 'usual' => 0.4]);
    }
    $ver = fn () => $this->actingAs($this->admin)->get("/partidos/{$this->ab->id}")->assertOk();

    $html = $ver()->assertSeeInOrder(['Cómo llegan', 'data-copa-abajo', 'En su liga', 'En esta Champions', 'Si jugaran como en sus ligas',
        'Goles · Más/Menos de', 'Más datos del partido', 'Córners, tarjetas y remates: sin datos de copa.', '«Si jugaran como en sus ligas»'], false)
        ->getContent();
    // La columna izquierda ocupa las dos filas; la de copa va en el centro y la derecha, 3 columnas desde 2xl
    expect($html)->toContain('xl:grid-rows-[auto_1fr]')->toContain('xl:row-span-2')
        ->toContain('xl:col-start-2 xl:col-span-2 xl:row-start-2 xl:grid-cols-2 xl:items-start 2xl:grid-cols-3')
        ->toContain('href="#referencia-ligas"')->toContain('id="referencia-ligas"')
        // Sin tarjetas de conteos que solo dicen "Sin datos."
        ->not->toContain('Tiros de esquina</h3>')->not->toContain('Tarjetas (amarillas y rojas)</h3>')
        ->not->toContain('Remates</h3>')->not->toContain('Remates al arco</h3>')
        ->and(substr_count($html, 'data-copa-abajo'))->toBe(1)
        ->and(substr_count($html, 'data-en-su-liga="data-en-su-liga"'))->toBe(1)
        ->and($html)->toContain('<li>Lesionados y sancionados</li>')->not->toContain('No cuenta las bajas marcadas.');

    // Con bajas marcadas: "Datos que faltan" dice cuántas y la referencia avisa que no las cuenta
    foreach (['X', 'Y', 'Z'] as $jugador) {
        $this->ab->absences()->create(['team_id' => $this->e['A1']->id, 'player_name' => $jugador, 'position' => 'defensa', 'impact' => 'medio']);
    }
    $ver()->assertSee('Lesionados y sancionados (marcadas a mano: 3)')->assertSee('No cuenta las bajas marcadas.');
});

it('"En esta Champions": conteo de sus partidos en esta copa con goles a los 90 minutos, también un 0-0 y sin medio tiempo', function () {
    // A1 ya tiene B2 1-2 A1 (MT 0-1). Se suman un 0-0 y un 0-2 sin medio tiempo y un 2-0 con medio tiempo
    $copa = fn ($l, $v, $fecha, $gl, $gv, $mt = [null, null]) => Fixture::create(['season_id' => $this->copa->id,
        'home_team_id' => $this->e[$l]->id, 'away_team_id' => $this->e[$v]->id, 'kickoff_at' => $fecha, 'status' => 'FT',
        'home_goals' => $gl, 'away_goals' => $gv, 'home_goals_ht' => $mt[0], 'away_goals_ht' => $mt[1]]);
    $copa('A1', 'A3', '2026-11-20 20:00', 0, 0);
    $copa('C1', 'A1', '2026-11-25 20:00', 2, 0);
    $copa('A1', 'A2', '2026-11-28 20:00', 2, 0, [1, 0]);
    // Después del partido: no cuenta
    $copa('A1', 'A3', '2026-12-10 20:00', 5, 5);

    // Visto desde A1: 2-1, 0-0, 0-2, 2-0
    $r = app(EnEstaCopa::class)->de($this->ab);
    expect($r['local']['n'])->toBe(4)
        ->and(array_column($r['local']['conteos'], 'veces', 'texto'))->toBe(['Más de 1.5 goles' => 3, 'Más de 2.5' => 1,
            'Ambos marcaron' => 1, 'Marcó' => 2, 'No recibió gol' => 2])
        // B1 no ha jugado en esta copa: sin conteo
        ->and($r['visita']['n'])->toBe(0)->and($r['visita']['conteos'])->toBeNull();

    $html = $this->actingAs($this->admin)->get("/partidos/{$this->ab->id}")->assertOk()->getContent();
    $texto = preg_replace('/\s+/u', ' ', strip_tags($html));
    expect($texto)->toContain('Más de 1.5 goles: 3 de 4 · Más de 2.5: 1 de 4 · Ambos marcaron: 1 de 4 · Marcó: 2 de 4 · No recibió gol: 2 de 4')
        ->toContain('Solo información: no cambia las probabilidades ni el nivel.')
        ->toContain('Córners, remates y tarjetas: — (sin datos de copa en el plan gratis).')
        // Solo una línea: la de A1 (con N = 0 no sale)
        ->and(substr_count($html, 'data-conteos-copa'))->toBe(1)
        ->and($texto)->toContain('Todavía no ha jugado en esta Champions.');
});

it('el conteo de "En esta Champions" no lo lee nada del modelo, el historial, Telegram, las apuestas ni los comandos', function () {
    $carpetas = ['Futbol', 'Services/Historial', 'Services/Pronosticos', 'Evaluacion', 'Telegram', 'Apuestas', 'Console', 'Jobs'];

    foreach ($carpetas as $carpeta) {
        foreach (File::allFiles(app_path($carpeta)) as $archivo) {
            expect($archivo->getContents())->not->toContain('EnEstaCopa');
        }
    }
    // Solo lo usan el reporte y el PDF de "Forma reciente" (presentación)
    $usan = collect(File::allFiles(app_path()))->filter(fn ($a) => str_contains($a->getContents(), 'EnEstaCopa'))
        ->map(fn ($a) => $a->getRelativePathname())->values()->all();
    expect($usan)->toEqualCanonicalizing(['Http/Controllers/PartidoController.php', 'Services/Presentacion/EnEstaCopa.php',
        'Services/Presentacion/FormaReciente.php']);
});

it('la referencia y "En su liga" no entran en nada del modelo, el historial, el fantasma, Telegram ni las apuestas', function () {
    $carpetas = ['Futbol', 'Services/Historial', 'Services/Pronosticos', 'Evaluacion', 'Telegram', 'Apuestas'];

    foreach ($carpetas as $carpeta) {
        foreach (File::allFiles(app_path($carpeta)) as $archivo) {
            expect($archivo->getContents())->not->toMatch('/ReferenciaLigas|referencia_ligas|ReferenciaDeLigas|(?<!Fuerza)EnSuLiga\b|EnEstaCopa/');
        }
    }

    // Guardarla no toca los pronósticos
    $antes = Prediction::count();
    $this->artisan('referencia:ligas')->assertSuccessful();
    expect(Prediction::count())->toBe($antes);
});
