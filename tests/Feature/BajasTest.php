<?php

use App\Futbol\Pronostico\Pronosticador;
use App\Models\Absence;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Scorer;
use App\Models\Team;
use App\Models\User;
use App\Services\Historial\TablasDelHistorial;
use App\Services\Pronosticos\GuardadorDePronosticos;
use Illuminate\Support\Carbon;

// Liga de 6 equipos con dos temporadas jugadas y un partido por jugar, con su pronóstico sin bajas
beforeEach(function () {
    $this->travelTo('2026-12-01 12:00');
    $liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $equipos = collect(range(1, 6))->map(fn ($i) => Team::create(['name' => "Equipo {$i}", 'csv_name' => "Equipo {$i}", 'country' => 'Spain']));

    foreach ([2025 => '2025-08-15', 2026 => '2026-08-15'] as $anio => $inicio) {
        $temporada = $liga->seasons()->create(['year' => $anio, 'current' => $anio === 2026]);
        $dia = 0;

        foreach ($equipos as $local) {
            foreach ($equipos as $visita) {
                if ($local->is($visita) || ($anio === 2026 && $dia >= 12)) {
                    continue;
                }

                $f = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $local->id, 'away_team_id' => $visita->id,
                    'kickoff_at' => Carbon::parse($inicio)->addDays(4 * $dia++), 'status' => 'FT',
                    'home_goals' => $local->id === $equipos[0]->id ? 3 : 1, 'away_goals' => $dia % 2]);
                $f->stats()->create(['team_id' => $local->id, 'corners' => 6, 'yellow_cards' => 2, 'red_cards' => 0]);
                $f->stats()->create(['team_id' => $visita->id, 'corners' => 4, 'yellow_cards' => 2, 'red_cards' => 0]);
            }
        }
    }

    $this->partido = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $equipos[0]->id,
        'away_team_id' => $equipos[1]->id, 'kickoff_at' => '2026-12-03 21:00', 'status' => 'NS']);

    // Goleador: 8 G de 12 G+A del equipo (66.7 %); Segundo: 2 G + 2 A
    foreach ([['Goleador', 8, null], ['Segundo', 2, 2]] as $i => [$nombre, $goles, $asistencias]) {
        Scorer::create(['season_id' => $temporada->id, 'team_id' => $equipos[0]->id, 'player_id' => $i + 1,
            'player_name' => $nombre, 'goals' => $goles, 'assists' => $asistencias, 'played' => 6, 'fetched_at' => now()]);
    }

    $ahora = now()->startOfMinute();
    app(GuardadorDePronosticos::class)->guardar($this->partido, app(Pronosticador::class)->pronosticar($this->partido->load('season.competition'), $ahora->getTimestamp()), $ahora);
    $this->sinBajas = Prediction::with('markets')->first();
    $this->sinBajasPorOpcion = $this->sinBajas->markets->keyBy(fn ($m) => "{$m->market}|{$m->selection}");

    $this->admin = User::factory()->create();
    $this->admin->forceFill(['role' => User::ADMIN])->save();
    $this->marcar = fn (array $datos) => $this->actingAs($this->admin)->post("/partidos/{$this->partido->id}/bajas", $datos);
});

it('una baja clave baja los goles, quita al jugador del goleador, baja un nivel todo y guarda la probabilidad sin la baja', function () {
    ($this->marcar)(['equipo' => 'local', 'jugador' => 'Goleador', 'puesto' => 'ataque', 'impacto' => ''])->assertSessionHasNoErrors();

    $p = Prediction::with('markets')->first();
    $opcion = fn (string $m, string $o) => $p->markets->first(fn ($x) => $x->market === $m && $x->selection === $o);
    $antes = fn (string $m, string $o) => $this->sinBajasPorOpcion["{$m}|{$o}"];

    // 66.7 % × 0.5 = 33 %: tope de 30 %
    expect($p->absences)->toBe('con_bajas')
        ->and($p->expected_home)->toEqualWithDelta($this->sinBajas->expected_home * 0.70, 0.002)
        ->and($p->expected_away)->toBe($this->sinBajas->expected_away)
        ->and($opcion('1x2', 'local')->probability)->toBeLessThan($antes('1x2', 'local')->probability)
        ->and($opcion('1x2', 'local')->probability_base)->toBe($antes('1x2', 'local')->probability)
        // Córners: no cambian ni guardan probabilidad sin bajas
        ->and($opcion('corners_total', 'mas_9.5')->probability)->toBe($antes('corners_total', 'mas_9.5')->probability)
        ->and($opcion('corners_total', 'mas_9.5')->probability_base)->toBeNull()
        // El goleador sale; el compañero hace una parte mayor de los goles que quedan
        ->and($opcion('goleador_local', 'Goleador'))->toBeNull()
        ->and($opcion('doblete_local', 'Goleador'))->toBeNull()
        ->and($opcion('goleador_local', 'Segundo')->probability)->toBeGreaterThan($antes('goleador_local', 'Segundo')->probability)
        ->and($opcion('goleador_local', 'Segundo')->probability_base)->toBe($antes('goleador_local', 'Segundo')->probability)
        ->and($p->details['bajas']['clave'])->toBe(['Goleador']);

    // Todas las opciones con nivel bajan uno respecto de su nivel con la nueva probabilidad (córners: misma probabilidad)
    $corners = $opcion('corners_total', 'mas_9.5');
    $nivelAntes = App\Futbol\Confianza\Nivel::from($antes('corners_total', 'mas_9.5')->confidence);
    expect($corners->confidence)->toBe($nivelAntes->unoMenos()->value);

    if ($nivelAntes !== App\Futbol\Confianza\Nivel::Baja) {
        expect($corners->reasons)->toContain('baja_clave');
    }

    $this->actingAs($this->admin)->get("/partidos/{$this->partido->id}")->assertOk()
        ->assertSee('Goleador')->assertSee('CLAVE')->assertSee('Baja clave: la confianza');
});

it('un defensa de impacto alto sube los goles del rival y no se marca sin impacto', function () {
    ($this->marcar)(['equipo' => 'visita', 'jugador' => 'Central', 'puesto' => 'defensa'])->assertSessionHasErrors('impacto');
    // Atacante que no está en la tabla de goleadores: también hay que elegir el impacto
    ($this->marcar)(['equipo' => 'local', 'jugador' => 'Mediocampista', 'puesto' => 'ataque'])->assertSessionHasErrors('impacto');
    expect(Absence::count())->toBe(0);

    ($this->marcar)(['equipo' => 'visita', 'jugador' => 'Central', 'puesto' => 'defensa', 'impacto' => 'alto'])->assertSessionHasNoErrors();
    $p = Prediction::first();

    expect($p->expected_home)->toEqualWithDelta($this->sinBajas->expected_home * 1.12, 0.002)
        ->and($p->expected_away)->toBe($this->sinBajas->expected_away);
});

it('una baja de impacto bajo no es clave: la confianza no baja por ella', function () {
    ($this->marcar)(['equipo' => 'local', 'jugador' => 'Mediocampista', 'puesto' => 'ataque', 'impacto' => 'bajo'])->assertSessionHasNoErrors();
    $p = Prediction::with('markets')->first();

    expect($p->expected_home)->toEqualWithDelta($this->sinBajas->expected_home * 0.97, 0.002)
        ->and($p->details['bajas']['clave'])->toBe([])
        ->and($p->markets->filter(fn ($m) => in_array('baja_clave', $m->reasons ?? [], true)))->toBeEmpty();
});

it('quitar la baja vuelve al pronóstico sin bajas', function () {
    ($this->marcar)(['equipo' => 'local', 'jugador' => 'Goleador', 'puesto' => 'ataque']);
    $baja = Absence::first();
    $this->actingAs($this->admin)->delete("/partidos/{$this->partido->id}/bajas/{$baja->id}")->assertSessionHasNoErrors();

    $p = Prediction::with('markets')->first();

    expect($p->absences)->toBe('sin_revisar')
        ->and($p->expected_home)->toBe($this->sinBajas->expected_home)
        ->and($p->markets->whereNotNull('probability_base'))->toBeEmpty();
});

it('"Bajas revisadas" cambia el aviso y no cambia ninguna probabilidad', function () {
    $this->actingAs($this->admin)->get("/partidos/{$this->partido->id}")->assertSee('Sin datos de bajas');
    $this->actingAs($this->admin)->post("/partidos/{$this->partido->id}/bajas-revisadas")->assertSessionHasNoErrors();

    $p = Prediction::with('markets')->first();

    expect($p->absences)->toBe('revisadas')
        ->and($p->markets->pluck('probability')->all())->toBe($this->sinBajas->markets->pluck('probability')->all());

    $this->actingAs($this->admin)->get("/partidos/{$this->partido->id}")->assertSee('Bajas revisadas: sin novedades')->assertDontSee('Sin datos de bajas');

    // El recálculo de la mañana lo mantiene
    $ahora = now()->startOfMinute();
    app(GuardadorDePronosticos::class)->guardar($this->partido, app(Pronosticador::class)->pronosticar($this->partido->fresh('season.competition'), $ahora->getTimestamp()), $ahora);
    expect(Prediction::first()->absences)->toBe('revisadas');
});

it('después del inicio las bajas no se pueden cambiar', function () {
    $this->travelTo('2026-12-03 21:00');

    ($this->marcar)(['equipo' => 'visita', 'jugador' => 'Central', 'puesto' => 'defensa', 'impacto' => 'alto'])->assertForbidden();
    $this->actingAs($this->admin)->post("/partidos/{$this->partido->id}/bajas-revisadas")->assertForbidden();

    expect(Absence::count())->toBe(0)->and(Prediction::first()->absences)->toBe('sin_revisar');
});

it('solo el administrador marca bajas', function () {
    $this->actingAs(User::factory()->create())->post("/partidos/{$this->partido->id}/bajas",
        ['equipo' => 'visita', 'jugador' => 'Central', 'puesto' => 'defensa', 'impacto' => 'alto'])->assertForbidden();

    expect(Absence::count())->toBe(0);
});

it('si el pronóstico no se puede recalcular, la baja no se guarda', function () {
    $falla = Mockery::mock(GuardadorDePronosticos::class);
    $falla->shouldReceive('guardar')->andThrow(new RuntimeException('El partido ya empezó: su pronóstico no se cambia.'));
    app()->instance(GuardadorDePronosticos::class, $falla);

    ($this->marcar)(['equipo' => 'visita', 'jugador' => 'Central', 'puesto' => 'defensa', 'impacto' => 'alto'])->assertSessionHasErrors('bajas');

    expect(Absence::count())->toBe(0);
});

it('el historial compara con ajuste contra sin ajuste y revisados contra no revisados', function () {
    $fila = fn (int $partido, float $p, int $paso, ?float $sin, string $bajas) => ['partido' => $partido, 'p' => $p, 'paso' => $paso,
        'sin_bajas' => $sin, 'bajas' => $bajas, 'nivel' => 'alta', 'usual' => null, 'mercado' => 'goles', 'version' => '2.4', 'liga' => 'La Liga'];
    $filas = [$fila(1, 0.6, 0, 0.8, 'con_bajas'), $fila(2, 0.7, 1, 0.6, 'con_bajas'), $fila(3, 0.8, 1, null, 'revisadas'), $fila(4, 0.8, 0, null, 'sin_revisar')];
    $t = new TablasDelHistorial([0, 0.10, 0.20], 30);

    $ajuste = $t->ajustePorBajas($filas);
    $revision = $t->porRevision($filas);

    expect($ajuste['opciones'])->toBe(2)
        ->and($ajuste['modelo'])->toEqualWithDelta((0.36 + 0.09) / 2, 1e-9)
        ->and($ajuste['normal'])->toEqualWithDelta((0.64 + 0.16) / 2, 1e-9)
        ->and($revision['con_bajas']['opciones'])->toBe(2)
        ->and($revision['revisadas']['paso'])->toEqual(1)
        ->and($revision['sin_revisar']['paso'])->toEqual(0);
});
