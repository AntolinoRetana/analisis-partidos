<?php

use App\Apuestas\AnotadorDeApuestas;
use App\Apuestas\LimitesDePerdida;
use App\Models\Bet;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

// Fase 5, paso 3. Viernes 4 de diciembre de 2026, mediodía en El Salvador. Partido el domingo 6.
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-04 18:00', 'UTC'));
    $liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $temporada = $liga->seasons()->create(['year' => 2026]);
    $equipos = collect(['Real Madrid', 'Betis', 'Celta', 'Getafe'])->map(fn ($n) => Team::create(['name' => $n]));

    $partido = function (int $i, string $inicio, string $estado = 'NS') use ($temporada, $equipos) {
        $f = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $equipos[2 * $i]->id, 'away_team_id' => $equipos[2 * $i + 1]->id,
            'kickoff_at' => Carbon::parse($inicio, 'UTC'), 'status' => $estado]);
        $p = Prediction::create(['fixture_id' => $f->id, 'model_version' => '2.6.1', 'fingerprint' => 'x', 'model' => 'liga',
            'data_until' => '2026-12-04', 'expected_home' => 1.8, 'expected_away' => 0.9, 'missing' => [], 'details' => []]);
        foreach ([['1x2', 'local', 0.62, 'media', 0.45], ['1x2', 'visita', 0.17, 'baja', 0.28], ['goles', 'mas_1.5', 0.78, 'alta', 0.72],
            ['marcador', '1-0', 0.11, null, null]] as [$m, $o, $prob, $nivel, $normal]) {
            $p->markets()->create(['market' => $m, 'selection' => $o, 'probability' => $prob, 'confidence' => $nivel, 'usual' => $normal]);
        }

        return $f;
    };

    $this->partido = $partido(0, '2026-12-06 15:00');
    $this->empezado = $partido(1, '2026-12-04 17:00', '1H');
    $this->yo = User::factory()->create();
    $this->yo->betSettings()->create(['valid_from' => '2026-12-01', 'bankroll' => 500, 'real_bankroll' => 1000]);
    $this->anotar = fn (array $datos, ?Fixture $f = null) => $this->actingAs($this->yo)
        ->post(route('apuestas.guardar', $f ?? $this->partido), $datos + ['modo' => 'practica', 'opcion' => '1x2|local', 'cuota' => '1.75', 'unidades' => '1']);
});

it('anota una sencilla de práctica con la foto del momento, que no cambia si se recalcula', function () {
    ($this->anotar)([])->assertRedirect(route('apuestas.index', ['modo' => 'practica']))->assertSessionHas('aviso', 'Apuesta de práctica anotada.');

    $apuesta = Bet::de($this->yo)->sole();
    $s = $apuesta->selections->sole();
    expect([$apuesta->mode, $apuesta->units, $apuesta->unit_value, $apuesta->stake, $apuesta->odd, $apuesta->status, $apuesta->warnings])
        ->toBe(['practica', 1.0, 5.0, 5.0, 1.75, 'pendiente', null])
        ->and([$s->market, $s->selection, $s->probability, $s->confidence, $s->usual, $s->model_version, $s->odd])
        ->toBe(['1x2', 'local', 0.62, 'media', 0.45, '2.6.1', 1.75]);

    // Se recalcula antes del inicio: las filas del mercado se vuelven a crear con otra probabilidad
    $p = $this->partido->predictions()->sole();
    $p->markets()->delete();
    $p->markets()->create(['market' => '1x2', 'selection' => 'local', 'probability' => 0.70, 'confidence' => 'media_alta']);
    $p->markets()->create(['market' => 'goles', 'selection' => 'mas_1.5', 'probability' => 0.80, 'confidence' => 'alta']);
    expect($s->fresh()->probability)->toBe(0.62)->and($s->fresh()->confidence)->toBe('media');

    // Media unidad
    ($this->anotar)(['unidades' => '0.5', 'opcion' => 'goles|mas_1.5']);
    expect(Bet::de($this->yo)->latest('id')->first()->stake)->toBe(2.5);
});

it('en práctica bloquea nivel Baja, partidos empezados, más de 1 unidad y opciones sin nivel', function () {
    ($this->anotar)(['opcion' => '1x2|visita'])->assertSessionHasErrors(['apuesta' => 'En práctica solo se anotan opciones de nivel Media o más.']);
    ($this->anotar)(['opcion' => 'marcador|1-0'])->assertSessionHasErrors('apuesta');
    ($this->anotar)(['unidades' => '2'])->assertSessionHasErrors('unidades');
    ($this->anotar)(['cuota' => '1.0'])->assertSessionHasErrors(['apuesta' => 'La cuota debe estar entre 1.01 y 1000.']);
    ($this->anotar)([], $this->empezado)->assertSessionHasErrors(['apuesta' => 'El partido ya empezó: no se puede anotar.']);
    $this->actingAs($this->yo)->get(route('apuestas.anotar', $this->empezado))->assertRedirect(route('partidos.show', $this->empezado));

    expect(Bet::count())->toBe(0);
});

it('en práctica bloquea al pasar el límite del día y de la semana, contando las pendientes', function () {
    $pendiente = fn () => Bet::create(['user_id' => $this->yo->id, 'mode' => 'practica', 'units' => 1, 'unit_value' => 5, 'stake' => 5,
        'odd' => 2, 'placed_at' => now()]);
    $pendiente();
    $pendiente();
    ($this->anotar)([])->assertSessionHasNoErrors();

    ($this->anotar)(['unidades' => '0.5', 'opcion' => 'goles|mas_1.5'])
        ->assertSessionHasErrors(['apuesta' => 'Llegaste a tu límite del día (−3 u; llevas 3 u entre lo perdido y lo que está en juego). Vuelve mañana.']);

    // Al día siguiente (sábado), el del día empieza de cero, pero la semana ya lleva 3 de 6
    $this->travelTo(Carbon::parse('2026-12-05 18:00', 'UTC'));
    $pendiente();
    $pendiente();
    ($this->anotar)(['opcion' => 'goles|mas_1.5'])->assertSessionHasNoErrors();
    // La del viernes se perdió: sigue contando 1 u y ya se puede volver a anotar esa opción
    $this->travelTo(Carbon::parse('2026-12-06 12:00', 'UTC'));
    Bet::whereHas('selections')->where('placed_at', '<', '2026-12-05')->update(['status' => 'perdida', 'profit' => -5, 'settled_at' => now()]);
    ($this->anotar)(['unidades' => '0.5'])
        ->assertSessionHasErrors(['apuesta' => 'Llegaste a tu límite de la semana (−6 u; llevas 6 u entre lo perdido y lo que está en juego). Vuelve el lunes.']);
    expect(Bet::count())->toBe(6);
});

it('en práctica no deja anotar dos veces la misma opción mientras siga pendiente; en real sí', function () {
    ($this->anotar)([])->assertSessionHasNoErrors();
    ($this->anotar)(['unidades' => '0.5'])->assertSessionHasErrors(['apuesta' => 'Ya anotaste esta opción en práctica.']);

    // Tampoco dentro de un fold
    $otro = Fixture::create(['season_id' => $this->partido->season_id, 'home_team_id' => $this->empezado->home_team_id,
        'away_team_id' => $this->empezado->away_team_id, 'kickoff_at' => Carbon::parse('2026-12-07 15:00', 'UTC'), 'status' => 'NS']);
    $p2 = Prediction::create(['fixture_id' => $otro->id, 'model_version' => '2.6.1', 'fingerprint' => 'x', 'model' => 'liga',
        'data_until' => '2026-12-04', 'expected_home' => 1, 'expected_away' => 1, 'missing' => [], 'details' => []]);
    $p2->markets()->create(['market' => '1x2', 'selection' => 'local', 'probability' => 0.6, 'confidence' => 'media']);
    $anotador = app(AnotadorDeApuestas::class);
    $fold = fn (string $modo) => $anotador->anotar($this->yo, $modo, [
        ['pronostico' => $this->partido->predictions()->sole(), 'mercado' => '1x2', 'opcion' => 'local', 'cuota' => 1.7],
        ['pronostico' => $p2, 'mercado' => '1x2', 'opcion' => 'local', 'cuota' => 1.8]], $modo === 'real' ? 10 : 1);
    expect(fn () => $fold('practica'))->toThrow(ValidationException::class, 'Ya anotaste esta opción en práctica.');

    // En real sí (registro de la verdad), dos veces
    ($this->anotar)(['modo' => 'real', 'monto' => '10'])->assertSessionHasNoErrors();
    ($this->anotar)(['modo' => 'real', 'monto' => '10'])->assertSessionHasNoErrors();
    expect($fold('real')->selections)->toHaveCount(2);

    // Liquidada la primera, en práctica se puede volver a anotar
    Bet::where('mode', 'practica')->update(['status' => 'ganada', 'profit' => 3.5, 'settled_at' => now()]);
    ($this->anotar)([])->assertSessionHasNoErrors();
    expect(Bet::where('mode', 'practica')->count())->toBe(2);
});

it('las ganancias compensan lo perdido pero no dan margen extra', function () {
    $apuesta = fn (array $x) => Bet::create($x + ['user_id' => $this->yo->id, 'mode' => 'practica', 'units' => 1, 'unit_value' => 5,
        'stake' => 5, 'odd' => 2, 'placed_at' => now()]);
    $limites = app(LimitesDePerdida::class);

    $apuesta(['status' => 'perdida', 'profit' => -5, 'settled_at' => now()]);
    $apuesta(['status' => 'perdida', 'profit' => -5, 'settled_at' => now()]);
    expect($limites->usadas($this->yo, 'practica', 'dia'))->toBe(2.0);

    $apuesta(['status' => 'ganada', 'profit' => 15, 'settled_at' => now()]);
    $apuesta(['status' => 'pendiente']);
    // −2 + 3 = +1 de ganancia: cuenta 0, más 1 en juego
    expect($limites->usadas($this->yo, 'practica', 'dia'))->toBe(1.0)
        ->and($limites->usadas($this->yo, 'real', 'dia'))->toBe(0.0);
});

it('en real anota la verdad: monto libre, cualquier nivel, y marca lo que pasa de las reglas', function () {
    ($this->anotar)(['modo' => 'real', 'opcion' => '1x2|visita', 'monto' => '40', 'cuota' => '5.5'])
        ->assertSessionHas('aviso', 'Apuesta real anotada (registro). Avisos: nivel baja, pasa tu unidad, pasaste tu límite del día.');

    $apuesta = Bet::de($this->yo)->sole();
    expect([$apuesta->mode, $apuesta->stake, $apuesta->unit_value, $apuesta->units, $apuesta->warnings])
        ->toBe(['real', 40.0, 10.0, 4.0, ['nivel_baja', 'pasa_unidad', 'limite_dia']])
        ->and($apuesta->selections->sole()->confidence)->toBe('baja');

    // Igual que la unidad: sin avisos. Las de práctica no cuentan para los límites de las reales.
    ($this->anotar)([])->assertSessionHasNoErrors();
    expect(app(AnotadorDeApuestas::class)->anotar($this->yo, 'real', [['pronostico' => $this->partido->predictions()->sole(),
        'mercado' => 'goles', 'opcion' => 'mas_1.5', 'cuota' => 1.3]], 10)->warnings)->toBe(['limite_dia']);
});

it('en real anota a mano lo que no tiene pronóstico; en práctica no se puede', function () {
    $this->actingAs($this->yo)->get(route('apuestas.manual'))->assertOk();
    $this->actingAs($this->yo)->post(route('apuestas.manual.guardar'), ['descripcion' => 'Boca - River, gana Boca', 'cuota' => '2.10', 'monto' => '10'])
        ->assertSessionHas('aviso', 'Apuesta real anotada (registro). Avisos: sin pronóstico.');

    $s = Bet::de($this->yo)->sole()->selections->sole();
    expect([$s->description, $s->fixture_id, $s->prediction_id, $s->probability, $s->odd])->toBe(['Boca - River, gana Boca', null, null, null, 2.1]);

    expect(fn () => app(AnotadorDeApuestas::class)->anotar($this->yo, 'practica', [['descripcion' => 'x', 'cuota' => 2]], 1))
        ->toThrow(ValidationException::class);
});

it('pide los ajustes antes de anotar y la banca real para las reales', function () {
    $nuevo = User::factory()->create();
    $this->actingAs($nuevo)->get(route('apuestas.anotar', $this->partido))->assertRedirect(route('apuestas.ajustes'));

    $nuevo->betSettings()->create(['valid_from' => '2026-12-01', 'bankroll' => 200]);
    $this->actingAs($nuevo)->post(route('apuestas.guardar', $this->partido), ['modo' => 'real', 'opcion' => '1x2|local', 'cuota' => '1.75', 'monto' => '5'])
        ->assertSessionHasErrors(['apuesta' => 'Para anotar apuestas reales, pon tu banca real en los ajustes de apuestas.']);
});

it('muestra el formulario con las opciones con nivel y cada usuario anota solo las suyas', function () {
    $this->actingAs($this->yo)->get(route('apuestas.anotar', ['partido' => $this->partido, 'opcion' => '1x2|local']))
        ->assertOk()->assertSee('Resultado final: Real Madrid')->assertSee('Real (registro)')->assertDontSee('1-0')
        ->assertSee('hoy llevas 0 de 3 u', false);
    $this->actingAs($this->yo)->get(route('partidos.show', $this->partido))->assertOk()->assertSee('Anotar apuesta');

    ($this->anotar)([]);
    $otro = User::factory()->create();
    expect(Bet::de($otro)->count())->toBe(0)->and(Bet::sole()->user_id)->toBe($this->yo->id);
});
