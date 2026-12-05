<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\FixtureStat;
use App\Models\Prediction;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Carbon;

// Números reales del partido (fixture_stats) al lado de lo esperado: solo presentación
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-10 12:00', 'UTC'));
    $this->usuario = User::factory()->create();
    $liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $this->temporada = $liga->seasons()->create(['year' => 2026, 'current' => true]);
    $copa = Competition::create(['name' => 'UEFA Champions League', 'country' => 'World', 'type' => 'copa', 'active' => true]);
    $this->copa = $copa->seasons()->create(['year' => 2026, 'current' => true]);

    // Partido terminado con su pronóstico (Media-alta acertada) guardado el día antes
    $this->partido = function ($temporada, string $local, string $visita, string $inicio, array $conteos = []) {
        $f = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => Team::firstOrCreate(['name' => $local])->id,
            'away_team_id' => Team::firstOrCreate(['name' => $visita])->id, 'kickoff_at' => Carbon::parse($inicio, 'UTC'),
            'status' => 'FT', 'home_goals' => 2, 'away_goals' => 1]);
        $p = Prediction::create(['fixture_id' => $f->id, 'model_version' => '2.6.1', 'fingerprint' => 'x', 'model' => 'liga',
            'data_until' => '2026-12-01', 'expected_home' => 1.5, 'expected_away' => 1.0, 'missing' => [], 'details' => ['conteos' => $conteos]]);
        $p->forceFill(['updated_at' => Carbon::parse($inicio, 'UTC')->subDay()])->save();
        $p->markets()->create(['market' => '1x2', 'selection' => 'local', 'probability' => 0.7, 'confidence' => 'media_alta', 'outcome' => 'acierto', 'usual' => 0.45]);

        return $f;
    };
    // [córners, amarillas, rojas, remates, al arco]
    $this->stats = fn (Fixture $f, array $local, array $visita) => collect([$f->home_team_id => $local, $f->away_team_id => $visita])
        ->each(fn ($v, $equipo) => FixtureStat::create(['fixture_id' => $f->id, 'team_id' => $equipo, 'corners' => $v[0],
            'yellow_cards' => $v[1], 'red_cards' => $v[2], 'shots' => $v[3], 'shots_on_target' => $v[4]]));
    // Texto de la página sin etiquetas y con los espacios juntos
    $this->texto = fn (string $html) => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html))));
    $this->enOrden = fn (array $textos) => '/'.implode('.*', array_map(fn ($t) => preg_quote($t, '/'), $textos)).'/su';
    $this->esperado = ['corners' => ['local' => 5.0, 'visita' => 4.4], 'tarjetas' => ['local' => 2.0, 'visita' => 2.2],
        'remates' => ['local' => 13.0, 'visita' => 11.1], 'remates_a_puerta' => ['local' => 5.0, 'visita' => 4.7]];
});

it('historial: lo real y lo esperado, turquesa si pasó de lo esperado y gris si no; ⏳ si aún no llega', function () {
    $con = ($this->partido)($this->temporada, 'Sevilla', 'Betis', '2026-12-08 20:00', $this->esperado);
    ($this->stats)($con, [7, 2, 1, 15, 6], [5, 2, 0, 12, 2]);
    ($this->partido)($this->temporada, 'Celta', 'Getafe', '2026-12-09 20:00', $this->esperado);
    $copa = ($this->partido)($this->copa, 'Villarreal', 'Sabah FK', '2026-12-07 20:00');
    ($this->stats)($copa, [8, 1, 0, 20, 9], [2, 3, 0, 5, 1]);

    $html = $this->actingAs($this->usuario)->get('/historial')->assertOk()->getContent();

    // Celta (sin datos todavía) va primero: el ⏳ una sola vez
    expect(($this->texto)($html))->toMatch(($this->enOrden)(['Celta – Getafe', '⏳ córners, tarjetas y remates llegan 1 o 2 días después',
        'Sevilla – Betis', 'Córners 12 (9.4) · Tarjetas 5 (4.2) · Remates 27 (24.1) · Al arco 8 (9.7)',
        // Copa sin esperado: solo lo real
        'Villarreal – Sabah FK', 'Córners 10 · Tarjetas 4 · Remates 25 · Al arco 10']));

    expect($html)->toMatch('/Córners\s*<b class="tabular-nums text-acento">12<\/b>/')
        ->toMatch('/Al arco\s*<b class="tabular-nums">8<\/b>/')
        ->and(substr_count($html, 'llegan 1 o 2 días después'))->toBe(1);
});

it('reporte: "Cómo llegan" con el total que pasó (grande) y lo esperado antes (chico), MT y "Hoy se espera"', function () {
    $anterior = ($this->partido)($this->temporada, 'Sevilla', 'Betis', '2026-12-01 20:00', $this->esperado);
    $anterior->update(['home_goals_ht' => 1, 'away_goals_ht' => 0]);
    ($this->stats)($anterior, [7, 1, 0, 15, 6], [3, 2, 0, 8, 2]);
    ($this->partido)($this->temporada, 'Getafe', 'Sevilla', '2026-12-04 20:00');
    $proximo = Fixture::create(['season_id' => $this->temporada->id, 'home_team_id' => Team::where('name', 'Sevilla')->value('id'),
        'away_team_id' => Team::firstOrCreate(['name' => 'Celta'])->id, 'kickoff_at' => '2026-12-14 20:00', 'status' => 'NS']);
    $hoy = Prediction::create(['fixture_id' => $proximo->id, 'model_version' => config('modelo.version'), 'fingerprint' => 'x', 'model' => 'liga',
        'data_until' => '2026-12-10', 'expected_home' => 1.5, 'expected_away' => 1.0, 'missing' => [], 'details' => [
            'localia' => 1.1, 'local' => ['ataque' => 1.0, 'recibe' => 1.0, 'partidos' => 10], 'visita' => ['ataque' => 1.0, 'recibe' => 1.0, 'partidos' => 10],
            'conteos' => [
                'corners' => ['local' => 5.0, 'visita' => 4.4], 'tarjetas' => ['local' => 2.0, 'visita' => 2.2],
                'remates' => ['local' => 14.0, 'visita' => 12.4], 'remates_a_puerta' => ['local' => 5.0, 'visita' => 4.9]]]]);
    foreach (['local' => 0.5, 'empate' => 0.27, 'visita' => 0.23] as $o => $prob) {
        $hoy->markets()->create(['market' => '1x2', 'selection' => $o, 'probability' => $prob, 'confidence' => 'baja', 'usual' => 0.4]);
    }
    $hoy->markets()->create(['market' => 'ambos_marcan', 'selection' => 'si', 'probability' => 0.5, 'confidence' => 'baja', 'usual' => 0.5]);

    $html = $this->actingAs($this->usuario)->get("/partidos/{$proximo->id}")->assertOk()->getContent();

    // El más reciente arriba: Getafe sin datos ("—"); Betis con 10 córners (esperaba 9.4), 3 tarjetas (4.2), 23 remates
    // (24.1) y 8 al arco (9.7), de local y 1-0 al medio tiempo
    expect(($this->texto)($html))->toMatch(($this->enOrden)(['Partido', 'Córners', 'Tarj.', 'Rem.', 'Al arco',
        '1-2 Getafe', 'visita', '— — — —', '2-1 Betis', 'casa · MT 1-0', '10 esperado 9.4 3 esperado 4.2 23 esperado 24.1 8 esperado 9.7',
        'Hoy se espera 9.4 córn. · 4.2 tarj. · 26.4 rem. · 9.9 arco',
        'Chico = lo que esperaba el modelo antes de ese partido (calculado solo con datos de antes).']))
        // Detalle de cada fila (se abre al tocarla): rival, local o visita, competición y a favor – en contra
        ->and(($this->texto)($html))->toMatch(($this->enOrden)(['1-2 Getafe', 'Getafe · visita · La Liga —',
            '2-1 Betis', 'Betis · local · La Liga Córners 7–3 · Tarjetas 1–2 · Remates 15–8 · Al arco 6–2', 'Hoy se espera']))
        ->and($html)->toContain('x-data="{ abierto: false }"')->toContain('@click="abierto = ! abierto"')
        // Turquesa solo cuando pasó más de lo esperado
        ->and($html)->toMatch('/text-acento">10<\/span>/')
        ->toMatch('/text-texto">3<\/span>/');
});
