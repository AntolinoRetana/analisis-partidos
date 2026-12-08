<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Team;
use App\Services\Presentacion\FormaReciente;
use Illuminate\Support\Facades\File;

// "Forma reciente" de los partidos de copa de un día (reporte:forma): solo presentación
beforeEach(function () {
    $ligaA = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    // Liga que solo trae el marcador (como las new/)
    $ligaB = Competition::create(['name' => 'Eliteserien', 'country' => 'Norway', 'type' => 'liga', 'csv_code' => 'new/NOR', 'active' => false]);
    $copa = Competition::create(['name' => 'UEFA Champions League', 'country' => 'World', 'type' => 'copa', 'active' => true]);
    $a = $ligaA->seasons()->create(['year' => 2026, 'current' => true]);
    $b = $ligaB->seasons()->create(['year' => 2026, 'current' => true]);
    $c = $copa->seasons()->create(['year' => 2026, 'current' => true]);
    $e = collect(['A1', 'A2', 'B1', 'B2', 'C1'])->mapWithKeys(fn ($n) => [$n => Team::create(['name' => $n, 'csv_name' => $n])]);

    // [local, visita, fecha UTC, goles, córners local – visita]; tarjetas 2 + 0 y 1 + 1, remates = 3 × córners, al arco = córners
    $jugar = function ($temporada, $l, $v, $fecha, array $goles, ?array $corners = null, ?array $mt = null) use ($e) {
        $f = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $e[$l]->id, 'away_team_id' => $e[$v]->id,
            'kickoff_at' => $fecha, 'status' => 'FT', 'home_goals' => $goles[0], 'away_goals' => $goles[1],
            'home_goals_ht' => $mt[0] ?? null, 'away_goals_ht' => $mt[1] ?? null]);
        foreach ($corners ? [[$l, $corners[0], 2, 0], [$v, $corners[1], 1, 1]] : [] as [$equipo, $k, $am, $ro]) {
            $f->stats()->create(['team_id' => $e[$equipo]->id, 'corners' => $k, 'shots' => 3 * $k, 'shots_on_target' => $k,
                'yellow_cards' => $am, 'red_cards' => $ro]);
        }
    };
    // A1: 6 de liga (cuentan los 5 más recientes) y uno sin estadísticas aún
    $jugar($a, 'A1', 'A2', '2026-10-01 19:00', [9, 9], [1, 1]);
    $jugar($a, 'A2', 'A1', '2026-10-08 19:00', [1, 1], [6, 2]);
    $jugar($a, 'A1', 'A2', '2026-10-15 19:00', [3, 1], [9, 1]);
    $jugar($a, 'A2', 'A1', '2026-10-22 19:00', [0, 2], [4, 4]);
    $jugar($a, 'A1', 'A2', '2026-11-01 19:00', [2, 0], [7, 3]);
    $jugar($a, 'A2', 'A1', '2026-11-29 19:00', [0, 0]);
    // B1: liga que solo trae el marcador
    $jugar($b, 'B1', 'B2', '2026-10-02 17:00', [1, 2]);
    $jugar($b, 'B2', 'B1', '2026-10-09 17:00', [0, 3]);
    // En esta Champions: A1 dos (uno sin medio tiempo); B1 ninguno
    $jugar($c, 'C1', 'A1', '2026-11-05 20:00', [1, 2], null, [0, 1]);
    $jugar($c, 'A1', 'C1', '2026-11-25 20:00', [0, 0]);

    $porJugar = fn ($l, $v, $fecha) => Fixture::create(['season_id' => $c->id, 'home_team_id' => $e[$l]->id,
        'away_team_id' => $e[$v]->id, 'kickoff_at' => $fecha, 'status' => 'NS']);
    // 8 de diciembre en El Salvador (UTC − 6): de 06:00 del 8 a 06:00 del 9 en UTC
    $this->tarde = $porJugar('A1', 'B1', '2026-12-08 20:00');
    $this->noche = $porJugar('A2', 'B2', '2026-12-09 03:00');
    $porJugar('C1', 'B2', '2026-12-08 05:00');
    // Un partido de liga del mismo día no entra
    $porJugar = fn () => Fixture::create(['season_id' => $a->id, 'home_team_id' => $e['A1']->id, 'away_team_id' => $e['A2']->id,
        'kickoff_at' => '2026-12-08 18:00', 'status' => 'NS']);
    $porJugar();
});

it('toma los partidos de copa del día en hora de El Salvador, por hora', function () {
    expect(app(FormaReciente::class)->partidosDelDia('2026-12-08')->pluck('id')->all())->toBe([$this->tarde->id, $this->noche->id]);
});

it('de cada equipo: sus últimos 5 de liga con números y promedio, y sus partidos en esta copa', function () {
    $r = app(FormaReciente::class)->de($this->tarde);
    $a1 = $r['local'];

    expect($r['copa'])->toBe('Champions')
        // Liga: los 5 más recientes (el 9-9 queda fuera; los de copa no cuentan)
        ->and(array_column($a1['liga']['partidos'], 'marcador'))->toBe(['0-0', '2-0', '2-0', '3-1', '1-1'])
        ->and($a1['liga']['partidos'][0]['numeros'])->toBe([])
        ->and($a1['liga']['partidos'][1]['numeros']['Córners'])->toBe(['nombre' => 'Córners', 'favor' => 7, 'contra' => 3])
        ->and($a1['liga']['partidos'][3]['numeros']['Tarjetas'])->toBe(['nombre' => 'Tarjetas', 'favor' => 2, 'contra' => 2])
        // Goles de los 5; córners solo de los 4 con dato: (7 + 4 + 9 + 2) / 4 a favor, (3 + 4 + 1 + 6) / 4 en contra
        ->and($a1['liga']['promedio']['Goles'])->toBe(['favor' => 1.6, 'contra' => 0.4, 'partidos' => 5])
        ->and($a1['liga']['promedio']['Córners'])->toBe(['favor' => 5.5, 'contra' => 3.5, 'partidos' => 4])
        ->and($a1['liga']['solo_marcador'])->toBeFalse()
        // Copa: el más reciente arriba, con y sin medio tiempo
        ->and(array_map(fn ($x) => [$x['favor'], $x['contra'], $x['mt_favor'], $x['donde']], $a1['copa']['partidos']))
        ->toBe([[0, 0, null, 'casa'], [2, 1, 1, 'fuera']])
        ->and($a1['copa']['promedio']['Goles'])->toBe(['favor' => 1.0, 'contra' => 0.5, 'partidos' => 2]);

    // B1: su liga solo trae el marcador y aún no juega en esta copa
    $b1 = $r['visita'];
    expect($b1['liga']['solo_marcador'])->toBeTrue()
        ->and($b1['liga']['promedio']['Goles'])->toBe(['favor' => 2.0, 'contra' => 1.0, 'partidos' => 2])
        ->and($b1['liga']['promedio']['Córners'])->toBeNull()
        ->and($b1['copa']['partidos'])->toBe([])->and($b1['copa']['promedio'])->toBeNull();
});

it('la forma reciente no la lee nada del modelo, el historial, Telegram ni las apuestas, y no lee cuotas', function () {
    foreach (['Futbol', 'Services/Historial', 'Services/Pronosticos', 'Evaluacion', 'Telegram', 'Apuestas'] as $carpeta) {
        foreach (File::allFiles(app_path($carpeta)) as $archivo) {
            expect($archivo->getContents())->not->toContain('FormaReciente');
        }
    }
    expect(File::get(app_path('Services/Presentacion/FormaReciente.php')))->not->toMatch('/OddsReference|odds_reference|CuotasDeReferencia|probability|confidence|Nivel::/');
});

it('reporte:forma guarda el PDF del día; sin partidos de copa no genera nada y una fecha mala falla', function () {
    $carpeta = storage_path('framework/testing/reportes-'.uniqid());
    config(['presentacion.reportes.carpeta' => $carpeta]);

    $this->artisan('reporte:forma', ['fecha' => '2026-12-08'])->expectsOutputToContain("{$carpeta}/forma-2026-12-08.pdf")->assertSuccessful();
    expect(File::get("{$carpeta}/forma-2026-12-08.pdf"))->toStartWith('%PDF');

    $this->artisan('reporte:forma', ['fecha' => '2026-12-20'])->expectsOutputToContain('No hay partidos de copa')->assertSuccessful();
    expect(File::exists("{$carpeta}/forma-2026-12-20.pdf"))->toBeFalse();
    $this->artisan('reporte:forma', ['fecha' => '08/12/2026'])->assertFailed();

    File::deleteDirectory($carpeta);
});

it('el PDF lleva las dos tablas por equipo, los promedios y "—" donde falta el dato, sin cuotas ni probabilidades', function () {
    $forma = app(FormaReciente::class);
    $html = view('reportes.forma', ['dia' => 'martes 8 de diciembre de 2026', 'generado' => '07/12/2026 18:00',
        'partidos' => [['partido' => $this->tarde, 'forma' => $forma->de($this->tarde)]]])->render();
    // Solo lo que se lee (sin el CSS, que lleva anchos en %)
    $texto = preg_replace('/\s+/u', ' ', strip_tags(preg_replace('#<style>.*</style>#s', '', $html)));

    expect($texto)->toContain('A1 – B1')->toContain('14:00 · Champions')
        ->toContain('Últimos 5 de liga')->toContain('Últimos 2 en esta Champions')
        // A1 en liga: 7–3 córners; promedio de córners con 4 partidos con dato
        ->toContain('7–3')->toContain('Promedio de 5 1.6–0.4 5.5–3.5 (4)')
        // B1: su liga solo trae el marcador y aún no juega en esta copa
        ->toContain('(su liga solo trae el marcador)')->toContain('Todavía no ha jugado en esta Champions.')
        // Copa: con y sin medio tiempo, córners y remates con "—"
        ->toContain('fuera 2-1 1-0 ———')->toContain('casa 0-0 — ———')
        ->toContain('sin cuotas, probabilidades ni niveles')
        // Fuera de ese aviso, nada de cuotas, porcentajes ni niveles
        ->and(str_replace('sin cuotas, probabilidades ni niveles', '', $texto))->not->toContain('%')->not->toMatch('/cuota|probabilidad|Alta|Media/i');
});
