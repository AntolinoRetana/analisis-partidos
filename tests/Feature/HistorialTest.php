<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Scorer;
use App\Models\Team;
use App\Models\User;
use App\Services\Historial\LectorDelHistorial;
use App\Services\Historial\TablasDelHistorial;

beforeEach(function () {
    $this->travelTo('2026-12-01 12:00');
    $liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'active' => true]);
    $this->temporada = $liga->seasons()->create(['year' => 2026, 'current' => true]);
    $this->local = Team::create(['name' => 'Barcelona', 'country' => 'Spain']);
    $this->visita = Team::create(['name' => 'Celta', 'country' => 'Spain']);

    $this->partido = fn (string $hora, string $estado = 'NS', ?int $gl = null, ?int $gv = null) => Fixture::create([
        'season_id' => $this->temporada->id, 'home_team_id' => $this->local->id, 'away_team_id' => $this->visita->id,
        'kickoff_at' => $hora, 'status' => $estado, 'home_goals' => $gl, 'away_goals' => $gv]);

    // Pronóstico guardado antes del partido: [mercado, opción, probabilidad, nivel, lo normal]
    $this->pronostico = function (Fixture $f, array $opciones, string $version = '2.3', array $detalles = []) {
        $p = Prediction::create(['fixture_id' => $f->id, 'model_version' => $version, 'fingerprint' => 'x', 'model' => 'liga',
            'data_until' => now(), 'expected_home' => 1.5, 'expected_away' => 1.0, 'missing' => [], 'details' => $detalles]);

        foreach ($opciones as [$mercado, $opcion, $prob, $nivel, $normal]) {
            $p->markets()->create(['market' => $mercado, 'selection' => $opcion, 'probability' => $prob, 'confidence' => $nivel, 'usual' => $normal]);
        }

        return $p;
    };

    // La tabla de goleadores se baja cada mañana: Lewandowski llevaba 5 goles antes del partido
    Scorer::create(['season_id' => $this->temporada->id, 'team_id' => $this->local->id, 'player_id' => 9,
        'player_name' => 'Lewandowski', 'goals' => 5, 'played' => 12, 'fetched_at' => now()]);
    $this->goleadores = ['goleadores' => ['local' => [['nombre' => 'Lewandowski', 'goles' => 5, 'partidos' => 12,
        'penaltis' => 0, 'parte' => 0.3, 'descargado' => now()->getTimestamp()]]]];
});

$estados = fn (Prediction $p) => $p->markets()->orderBy('id')->pluck('outcome', 'selection')->all();

it('marca el pronóstico fijo con el marcador de 90 minutos y espera las estadísticas que faltan', function () use ($estados) {
    $f = ($this->partido)('2026-12-02 20:00');
    $p = ($this->pronostico)($f, [
        ['1x2', 'local', 0.70, 'media_alta', 0.45],
        ['goles', 'menos_3.5', 0.80, 'alta', 0.75],
        ['ambos_marcan', 'no', 0.52, 'baja', 0.50],
        ['corners_total', 'mas_9.5', 0.60, 'media', 0.55],
        ['remates_total', 'mas_24.5', 0.58, 'media', 0.50],
        ['marcador', '2-1', 0.10, null, null],
    ]);

    // Termina 2-1 (el marcador guardado es el de los 90 minutos); los córners llegan, los remates no
    $this->travelTo('2026-12-03 13:00');
    $f->update(['status' => 'FT', 'home_goals' => 2, 'away_goals' => 1]);
    $f->stats()->createMany([['team_id' => $this->local->id, 'corners' => 6], ['team_id' => $this->visita->id, 'corners' => 5]]);
    $this->artisan('historial:marcar')->assertSuccessful();

    expect($estados($p))->toBe(['local' => 'acierto', 'menos_3.5' => 'acierto', 'no' => 'fallo', 'mas_9.5' => 'acierto',
        'mas_24.5' => null, '2-1' => 'acierto']);

    // A los 14 días sin remates: sin datos
    $this->travelTo('2026-12-17 13:00');
    $this->artisan('historial:marcar')->assertSuccessful();
    expect($estados($p)['mas_24.5'])->toBe('sin_datos');
});

it('un partido cancelado queda anulado y uno sin terminar sigue pendiente', function () use ($estados) {
    $cancelado = ($this->partido)('2026-12-02 20:00', 'Canc');
    $sinTerminar = ($this->partido)('2026-12-02 22:00');
    $a = ($this->pronostico)($cancelado, [['goles', 'mas_1.5', 0.8, 'alta', 0.75]]);
    $b = ($this->pronostico)($sinTerminar, [['goles', 'mas_1.5', 0.8, 'alta', 0.75]]);

    $this->travelTo('2026-12-03 13:00');
    $this->artisan('historial:marcar')->assertSuccessful();

    expect($estados($a))->toBe(['mas_1.5' => 'anulada'])->and($estados($b))->toBe(['mas_1.5' => null]);
});

it('marca el goleador con la tabla de goleadores de antes y de después del partido', function () {
    $f = ($this->partido)('2026-12-02 20:00');
    $p = ($this->pronostico)($f, [['goleador_local', 'Lewandowski', 0.55, 'media', null], ['doblete_local', 'Lewandowski', 0.2, null, null]],
        detalles: $this->goleadores);

    $this->travelTo('2026-12-03 01:00');
    $f->update(['status' => 'FT', 'home_goals' => 2, 'away_goals' => 1]);

    // La tabla aún no se baja después del partido: pendiente
    $this->artisan('historial:marcar')->assertSuccessful();
    expect($p->markets()->orderBy('id')->pluck('outcome')->all())->toBe([null, null]);

    // Se baja a la mañana siguiente: lleva 6, marcó 1
    $this->travelTo('2026-12-03 12:00');
    Scorer::query()->update(['goals' => 6, 'fetched_at' => now()]);
    $this->artisan('historial:marcar')->assertSuccessful();

    expect($p->markets()->orderBy('id')->pluck('outcome')->all())->toBe(['acierto', 'fallo']);
});

it('el goleador queda sin datos si el equipo jugó otro partido entre las dos descargas', function () {
    $f = ($this->partido)('2026-12-02 20:00');
    $p = ($this->pronostico)($f, [['goleador_local', 'Lewandowski', 0.55, 'media', null]], detalles: $this->goleadores);
    ($this->partido)('2026-12-05 20:00', 'FT', 1, 0);

    $this->travelTo('2026-12-06 12:00');
    $f->update(['status' => 'FT', 'home_goals' => 2, 'away_goals' => 1]);
    Scorer::query()->update(['goals' => 7, 'fetched_at' => now()]);
    $this->artisan('historial:marcar')->assertSuccessful();

    expect($p->markets()->value('outcome'))->toBe('sin_datos');
});

it('en el total cuenta solo la última versión de cada partido; cada versión por separado', function () {
    $f = ($this->partido)('2026-12-02 20:00');
    $vieja = ($this->pronostico)($f, [['goles', 'mas_1.5', 0.70, 'media_alta', 0.75]], '2.2');
    $this->travel(1)->hours();
    $nueva = ($this->pronostico)($f, [['goles', 'mas_1.5', 0.80, 'alta', 0.75]], '2.3');
    $this->travelTo('2026-12-03 13:00');
    $f->update(['status' => 'FT', 'home_goals' => 2, 'away_goals' => 1]);
    $this->artisan('historial:marcar')->assertSuccessful();

    $lector = app(LectorDelHistorial::class);

    expect(array_column($lector->filas(), 'version'))->toBe(['2.3'])
        ->and(array_column($lector->filas('2.2'), 'p'))->toBe([0.70])
        ->and($lector->estados())->toBe(['acierto' => 2]);
});

it('compara lo que dijo con lo que pasó, por nivel y por "sobre lo normal"', function () {
    $fila = fn (int $partido, float $p, int $paso, ?string $nivel, ?float $usual, string $mercado = 'goles') => compact('partido', 'p', 'paso', 'nivel', 'usual', 'mercado') + ['version' => '2.3', 'liga' => 'La Liga'];
    $filas = [
        $fila(1, 0.80, 1, 'alta', 0.50), $fila(2, 0.80, 0, 'alta', 0.75),
        $fila(1, 0.60, 1, 'media', 0.55), $fila(3, 0.40, 0, 'baja', 0.40),
    ];
    $t = new TablasDelHistorial([0, 0.10, 0.20], 30);

    $nivel = $t->porNivel($filas);
    $sobre = $t->sobreLoNormal($filas);

    expect(array_keys($nivel))->toBe(['alta', 'media', 'baja'])
        ->and($nivel['alta']['dijo'])->toBe(0.80)
        ->and($nivel['alta']['paso'])->toBe(0.5)
        ->and($nivel['alta']['diferencia'])->toEqualWithDelta(-0.30, 1e-9)
        ->and($nivel['alta']['pocos'])->toBeTrue()
        // +30 → "+20 o más"; +5 → "+0 a +10"; +5 → "+0 a +10" (la Baja no cuenta)
        ->and(array_keys(array_filter($sobre)))->toBe(['+0 a +10', '+20 o más'])
        ->and($sobre['+0 a +10']['opciones'])->toBe(2)
        ->and($t->por($filas, 'tipo'))->toHaveKey('Goles totales');
});

it('dice claro si el modelo no le gana a lo normal (Brier)', function () {
    $fila = fn (int $partido, float $p, int $paso, float $usual, string $mercado) => compact('partido', 'p', 'paso', 'usual', 'mercado') + ['nivel' => null];
    $filas = [];

    foreach (range(1, 40) as $i) {
        $paso = $i % 2;
        // Goles: el modelo acierta mucho más que lo normal. Córners: el modelo dice lo mismo que lo normal.
        $filas[] = $fila($i, $paso ? 0.9 : 0.1, $paso, 0.5, 'goles');
        $filas[] = $fila($i, 0.6, $paso, 0.6, 'corners_total');
    }

    $b = (new TablasDelHistorial([0, 0.10, 0.20], 30))->brierContraLoNormal($filas);

    expect(array_keys($b))->toBe(['Goles totales', 'Córners', 'Total'])
        ->and($b['Goles totales']['veredicto'])->toBe('gana')
        ->and($b['Goles totales']['modelo'])->toEqualWithDelta(0.01, 1e-9)
        ->and($b['Córners']['veredicto'])->toBe('no_gana');
});

it('todos los usuarios ven el historial', function () {
    $f = ($this->partido)('2026-12-02 20:00');
    ($this->pronostico)($f, [['goles', 'mas_1.5', 0.80, 'alta', 0.75], ['corners_total', 'mas_9.5', 0.6, 'media', 0.6]]);
    $this->travelTo('2026-12-03 13:00');
    $f->update(['status' => 'FT', 'home_goals' => 2, 'away_goals' => 1]);
    $f->stats()->createMany([['team_id' => $this->local->id, 'corners' => 3], ['team_id' => $this->visita->id, 'corners' => 2]]);
    $this->artisan('historial:marcar')->assertSuccessful();

    $this->get('/historial')->assertRedirect('/login');
    $this->actingAs(User::factory()->create())->get('/historial')->assertOk()
        ->assertSee('Historial de aciertos')
        ->assertSee('1 aciertos')
        ->assertSee('El modelo NO le gana a lo normal')
        ->assertSee('Goles · Más/Menos de: Más de 1.5')
        ->assertDontSee('Bet365');
});
