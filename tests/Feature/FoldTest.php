<?php

use App\Models\Bet;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Carbon;

// Fase 5, paso 5: armador de folds. Viernes 4 de diciembre; partidos el domingo 6 (el 3, más tarde).
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-04 18:00', 'UTC'));
    $liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $temporada = $liga->seasons()->create(['year' => 2026]);
    $equipos = collect(['Real Madrid', 'Betis', 'Celta', 'Getafe', 'Sevilla', 'Girona', 'Osasuna', 'Elche'])->map(fn ($n) => Team::create(['name' => $n]));
    $this->partidos = collect(range(0, 3))->map(function ($i) use ($temporada, $equipos) {
        $f = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $equipos[2 * $i]->id, 'away_team_id' => $equipos[2 * $i + 1]->id,
            'kickoff_at' => Carbon::parse($i === 3 ? '2026-12-07 20:00' : '2026-12-06 15:00', 'UTC'), 'status' => 'NS']);
        $p = Prediction::create(['fixture_id' => $f->id, 'model_version' => '2.6.1', 'fingerprint' => 'x', 'model' => 'liga',
            'data_until' => '2026-12-04', 'expected_home' => 1.8, 'expected_away' => 0.9, 'missing' => [], 'details' => []]);
        foreach ([['1x2', 'local', 0.6, 'media'], ['1x2', 'visita', 0.2, 'baja'], ['goles', 'mas_1.5', 0.8, 'alta']] as [$m, $o, $prob, $nivel]) {
            $p->markets()->create(['market' => $m, 'selection' => $o, 'probability' => $prob, 'confidence' => $nivel]);
        }

        return $f;
    });

    $this->yo = User::factory()->create();
    $this->yo->betSettings()->create(['valid_from' => '2026-12-01', 'bankroll' => 500, 'real_bankroll' => 1000]);
    $this->agregar = fn (int $i, string $opcion) => $this->actingAs($this->yo)->post(route('apuestas.fold.agregar', $this->partidos[$i]), ['opcion' => $opcion]);
    // Cuotas de las selecciones del fold, en orden
    $this->cuotas = fn (array $cuotas) => collect(session('fold'))->pluck('clave')->combine($cuotas)->all();
    $this->anotar = fn (array $datos, array $cuotas) => $this->actingAs($this->yo)->post(route('apuestas.fold.anotar'),
        $datos + ['modo' => 'practica', 'unidades' => '1', 'cuotas' => ($this->cuotas)($cuotas)]);
});

it('agrega desde el reporte, siempre de partidos distintos, y muestra la cuota y la probabilidad por separado', function () {
    $this->actingAs($this->yo)->get(route('partidos.show', $this->partidos[0]))->assertOk()->assertSee('Agregar al fold');
    $this->actingAs($this->yo)->get(route('apuestas.fold.elegir', $this->partidos[0]))->assertOk()->assertSee('Resultado final: Betis · 20 % · Baja (solo real)');

    ($this->agregar)(0, '1x2|local')->assertRedirect(route('apuestas.fold'))->assertSessionHas('aviso', 'Agregada al fold: Resultado final: Real Madrid.');
    ($this->agregar)(1, 'goles|mas_1.5');
    ($this->agregar)(2, 'marcador|1-0')->assertSessionHasErrors('apuesta');

    $this->actingAs($this->yo)->get(route('apuestas.fold'))->assertOk()
        ->assertSeeInOrder(['Resultado final: Real Madrid', 'Celta vs Getafe', 'Cuota total:', 'Probabilidad del sistema de acertar todas:', '48 %',
            'Cada selección que agregas baja la probabilidad de acertar todas.'])
        ->assertSeeText('Mi fold (2)');

    // Otra opción de un partido que ya está: se suma a su pata como otra condición (Crear apuesta) y pide la cuota de nuevo
    $clave = session('fold')[0]['clave'];
    ($this->agregar)(0, 'goles|mas_1.5')->assertSessionHas('aviso', 'Sumada a la pata de este partido (Crear apuesta): Goles · Más/Menos de: Más de 1.5. Vuelve a escribir su cuota.');
    ($this->agregar)(0, 'goles|mas_1.5')->assertSessionHasErrors(['apuesta' => 'Esa opción ya está en Mi fold.']);
    expect(session('fold'))->toHaveCount(2)
        ->and(session('fold')[0]['condiciones'])->toBe([['opcion' => '1x2|local'], ['opcion' => 'goles|mas_1.5']])
        ->and(session('fold')[0]['clave'])->not->toBe($clave);
    $this->actingAs($this->yo)->get(route('apuestas.fold'))
        ->assertSeeInOrder(['Crear apuesta (2)', 'Resultado final: Real Madrid', 'Goles · Más/Menos de: Más de 1.5', 'Todas a la vez: 48 % (aproximada)', 'Cuota Bet365 de la pata'])
        ->assertSeeText('Mi fold (2)');
});

it('quita una selección y vacía el fold', function () {
    ($this->agregar)(0, '1x2|local');
    ($this->agregar)(1, '1x2|local');
    $clave = session('fold')[0]['clave'];

    $this->actingAs($this->yo)->delete(route('apuestas.fold.quitar', $clave))->assertRedirect(route('apuestas.fold'));
    expect(collect(session('fold'))->pluck('partido')->all())->toBe([$this->partidos[1]->id]);

    $this->actingAs($this->yo)->delete(route('apuestas.fold.vaciar'));
    expect(session('fold'))->toBeNull();
    $this->actingAs($this->yo)->get(route('apuestas.fold'))->assertSee('El fold está vacío.');
});

it('anota el fold en práctica con AnotadorDeApuestas y vacía el armado', function () {
    ($this->agregar)(0, '1x2|local');
    ($this->agregar)(1, 'goles|mas_1.5');

    ($this->anotar)([], ['1.80', '1.25'])->assertRedirect(route('apuestas.index', ['modo' => 'practica']))
        ->assertSessionHas('aviso', 'Apuesta de práctica anotada.');

    $b = Bet::de($this->yo)->sole();
    expect([$b->odd, $b->stake, $b->units])->toBe([2.25, 5.0, 1.0])
        ->and($b->selections->pluck('probability')->all())->toBe([0.6, 0.8])
        ->and($b->selections->pluck('odd')->all())->toBe([1.8, 1.25])
        ->and(session('fold'))->toBeNull();
});

it('en práctica aplica las reglas del anotador: Media o más, máximo del fold, sin selecciones a mano, al menos 2', function () {
    ($this->agregar)(0, '1x2|local');
    ($this->anotar)([], ['1.8'])->assertSessionHasErrors(['apuesta' => 'Un fold necesita al menos 2 selecciones. Para una sola, usa "Anotar apuesta".']);

    ($this->agregar)(1, '1x2|visita');
    ($this->anotar)([], ['1.8', '5'])->assertSessionHasErrors(['apuesta' => 'En práctica solo se anotan opciones de nivel Media o más.']);

    $this->actingAs($this->yo)->delete(route('apuestas.fold.quitar', session('fold')[1]['clave']));
    ($this->agregar)(1, '1x2|local');
    ($this->agregar)(2, '1x2|local');
    ($this->agregar)(3, '1x2|local');
    ($this->anotar)([], ['1.8', '1.8', '1.8', '1.8'])->assertSessionHasErrors(['apuesta' => 'Tu fold de práctica puede tener hasta 3 selecciones.']);

    $this->actingAs($this->yo)->delete(route('apuestas.fold.quitar', session('fold')[3]['clave']));
    $this->actingAs($this->yo)->post(route('apuestas.fold.sin_pronostico'), ['descripcion' => 'Boca - River, gana Boca']);
    ($this->anotar)([], ['1.8', '1.8', '1.8', '2.1'])->assertSessionHasErrors(['apuesta' => 'En práctica solo se anotan opciones del pronóstico.']);

    // Falta una cuota
    ($this->anotar)([], ['1.8', '1.8', '', '2.1'])->assertSessionHasErrors('cuotas.*');
    expect(Bet::count())->toBe(0)->and(session('fold'))->toHaveCount(4);
});

it('en real anota cualquier tamaño, con Baja y sin pronóstico, y lo deja marcado', function () {
    ($this->agregar)(0, '1x2|visita');
    ($this->agregar)(1, '1x2|local');
    ($this->agregar)(2, 'goles|mas_1.5');
    $this->actingAs($this->yo)->post(route('apuestas.fold.sin_pronostico'), ['descripcion' => 'Boca - River, gana Boca'])
        ->assertSessionHas('aviso', 'Agregada al fold (sin pronóstico: solo para real).');

    $this->actingAs($this->yo)->get(route('apuestas.fold'))->assertSee('sin dato')->assertSee('Hay selecciones sin pronóstico o sin dato del modelo.');

    ($this->anotar)(['modo' => 'real', 'monto' => '10'], ['5', '1.8', '1.3', '2'])->assertSessionHasNoErrors();
    $b = Bet::de($this->yo)->sole();
    expect([$b->mode, $b->odd, $b->stake])->toBe(['real', 23.4, 10.0])
        ->and($b->warnings)->toBe(['nivel_baja', 'sin_pronostico', 'fold_grande'])
        ->and($b->selections)->toHaveCount(4);
});

it('si un partido del fold ya empezó, se quita solo con un aviso', function () {
    ($this->agregar)(0, '1x2|local');
    ($this->agregar)(3, '1x2|local');
    ($this->agregar)(1, '1x2|local');

    // Domingo 15:30 UTC: empezaron los partidos 0 y 1; el 3 es el lunes
    $this->travelTo(Carbon::parse('2026-12-06 15:30', 'UTC'));
    ($this->anotar)([], ['1.8', '1.8', '1.8'])->assertRedirect(route('apuestas.fold'))
        ->assertSessionHasErrors(['apuesta' => 'Se quitó del fold porque ya empezó: Real Madrid vs Betis, Celta vs Getafe. Revisa el fold antes de anotarlo.']);
    expect(Bet::count())->toBe(0)->and(collect(session('fold'))->pluck('partido')->all())->toBe([$this->partidos[3]->id]);

    // Al abrir la página también se quitan, con el aviso
    ($this->agregar)(2, 'goles|mas_1.5')->assertSessionHasErrors('apuesta');
    session()->put('fold', [...session('fold'), ['clave' => 'vieja', 'partido' => $this->partidos[2]->id, 'opcion' => '1x2|local']]);
    $this->actingAs($this->yo)->get(route('apuestas.fold'))->assertSee('Se quitó del fold porque ya empezó: Sevilla vs Girona.');
    expect(session('fold'))->toHaveCount(1);
});
