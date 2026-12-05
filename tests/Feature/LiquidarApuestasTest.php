<?php

use App\Apuestas\AnotadorDeApuestas;
use App\Models\Bet;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Carbon;

// Fase 5, paso 4. Se anota el viernes 4 de diciembre; los partidos son el domingo 6.
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-04 18:00', 'UTC'));
    $liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $temporada = $liga->seasons()->create(['year' => 2026]);
    $equipos = collect(['Real Madrid', 'Betis', 'Celta', 'Getafe', 'Sevilla', 'Girona'])->map(fn ($n) => Team::create(['name' => $n]));
    $this->pronosticos = collect(range(0, 2))->map(function ($i) use ($temporada, $equipos) {
        $f = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $equipos[2 * $i]->id, 'away_team_id' => $equipos[2 * $i + 1]->id,
            'kickoff_at' => Carbon::parse('2026-12-06 15:00', 'UTC'), 'status' => 'NS']);
        $p = Prediction::create(['fixture_id' => $f->id, 'model_version' => '2.6.1', 'fingerprint' => 'x', 'model' => 'liga',
            'data_until' => '2026-12-04', 'expected_home' => 1.8, 'expected_away' => 0.9, 'missing' => [], 'details' => []]);
        foreach ([['1x2', 'local', 0.62, 'media'], ['goles', 'mas_1.5', 0.78, 'alta'], ['corners_local', 'mas_4.5', 0.66, 'media_alta']] as [$m, $o, $prob, $nivel]) {
            $p->markets()->create(['market' => $m, 'selection' => $o, 'probability' => $prob, 'confidence' => $nivel]);
        }

        return $p;
    });

    $this->yo = User::factory()->create();
    $this->yo->betSettings()->create(['valid_from' => '2026-12-01', 'bankroll' => 500, 'real_bankroll' => 1000, 'daily_limit' => 5, 'weekly_limit' => 10]);
    $anotador = app(AnotadorDeApuestas::class);
    $sel = fn (int $i, string $m, string $o, float $c) => ['pronostico' => $this->pronosticos[$i], 'mercado' => $m, 'opcion' => $o, 'cuota' => $c];

    $this->sencilla = $anotador->anotar($this->yo, 'practica', [$sel(0, '1x2', 'local', 1.75)], 1);
    $this->foldAnulada = $anotador->anotar($this->yo, 'practica', [$sel(0, 'goles', 'mas_1.5', 1.30), $sel(1, '1x2', 'local', 2.0)], 1);
    $this->foldPerdida = $anotador->anotar($this->yo, 'practica', [$sel(1, 'goles', 'mas_1.5', 1.40), $sel(2, '1x2', 'local', 1.9)], 0.5);
    $this->sinDatos = $anotador->anotar($this->yo, 'practica', [$sel(2, 'corners_local', 'mas_4.5', 1.8)], 1);
    $this->realManual = $anotador->anotar($this->yo, 'real', [['descripcion' => 'Boca - River, gana Boca', 'cuota' => 2.5]], 20);
    $this->realDentro = $anotador->anotar($this->yo, 'real', [$sel(0, '1x2', 'local', 1.75)], 10);

    // Domingo noche: terminaron y el historial marcó (el partido 1 se anuló; córners del partido 2 sin datos)
    $this->travelTo(Carbon::parse('2026-12-07 03:00', 'UTC'));
    $marcar = fn (int $i, string $m, string $o, string $r) => $this->pronosticos[$i]->markets()->where('market', $m)->where('selection', $o)->update(['outcome' => $r]);
    $marcar(0, '1x2', 'local', 'acierto');
    $marcar(0, 'goles', 'mas_1.5', 'acierto');
    $marcar(1, '1x2', 'local', 'anulada');
    $marcar(1, 'goles', 'mas_1.5', 'fallo');
    $marcar(2, 'corners_local', 'mas_4.5', 'sin_datos');
    Fixture::query()->update(['status' => 'FT']);
});

it('liquida con el historial: ganada, fold con anulada, fold perdido y las que esperan al usuario', function () {
    $this->artisan('apuestas:liquidar')->assertSuccessful()
        ->expectsOutputToContain('Liquidadas: 3 ganadas, 1 perdidas, 0 anuladas.')
        ->expectsOutputToContain('Pendientes: 2 (de ellas, 2 esperan que el usuario marque una selección).');

    $estado = fn (Bet $b) => [$b->fresh()->status, $b->fresh()->profit];
    // 5 × (1.75 − 1); el fold con la anulada cobra solo 1.30; el fold perdido pierde 0.5 u aunque falte el 1X2 del partido 2
    expect($estado($this->sencilla))->toBe(['ganada', 3.75])
        ->and($estado($this->foldAnulada))->toBe(['ganada', 1.5])
        ->and($this->foldAnulada->selections()->pluck('outcome')->all())->toBe(['ganada', 'anulada'])
        ->and($estado($this->foldPerdida))->toBe(['perdida', -2.5])
        ->and($estado($this->sinDatos))->toBe(['pendiente', null])
        ->and($estado($this->realManual))->toBe(['pendiente', null])
        ->and($estado($this->realDentro))->toBe(['ganada', 7.5]);
});

it('correrlo dos veces no cambia nada', function () {
    $this->artisan('apuestas:liquidar');
    $antes = Bet::with('selections')->orderBy('id')->get()->toArray();

    $this->travelTo(Carbon::parse('2026-12-08 12:00', 'UTC'));
    $this->artisan('apuestas:liquidar')->expectsOutputToContain('Liquidadas: 0 ganadas, 0 perdidas, 0 anuladas.');

    expect(Bet::with('selections')->orderBy('id')->get()->toArray())->toBe($antes);
});

it('el fold perdido completa después el resultado de su otra selección, sin cambiar la apuesta', function () {
    $this->artisan('apuestas:liquidar');
    $this->pronosticos[2]->markets()->where('market', '1x2')->update(['outcome' => 'acierto']);
    $this->artisan('apuestas:liquidar');

    expect($this->foldPerdida->selections()->pluck('outcome')->all())->toBe(['perdida', 'ganada'])
        ->and($this->foldPerdida->fresh()->profit)->toBe(-2.5);
});

it('el usuario marca a mano las sin pronóstico y las sin datos; nadie más puede', function () {
    $this->artisan('apuestas:liquidar');
    $manual = $this->realManual->selections()->sole();
    $otro = User::factory()->create();

    $this->actingAs($otro)->patch(route('apuestas.marcar', $manual), ['resultado' => 'ganada'])->assertNotFound();

    $this->actingAs($this->yo)->patch(route('apuestas.marcar', $manual), ['resultado' => 'ganada'])
        ->assertRedirect(route('apuestas.index', ['modo' => 'real']));
    expect([$this->realManual->fresh()->status, $this->realManual->fresh()->profit, $manual->fresh()->manual])->toBe(['ganada', 30.0, true]);

    $this->actingAs($this->yo)->patch(route('apuestas.marcar', $this->sinDatos->selections()->sole()), ['resultado' => 'perdida']);
    expect($this->sinDatos->fresh()->status)->toBe('perdida');

    // Una que el sistema liquida solo no se marca a mano
    $this->actingAs($this->yo)->patch(route('apuestas.marcar', $this->sencilla->selections()->sole()), ['resultado' => 'perdida'])
        ->assertSessionHasErrors('apuesta');
    expect($this->sencilla->fresh()->status)->toBe('ganada');
});

it('borra una pendiente solo antes de que empiece su partido', function () {
    $this->travelTo(Carbon::parse('2026-12-05 12:00', 'UTC'));
    Fixture::query()->update(['status' => 'NS']);
    $otro = User::factory()->create();

    $this->actingAs($otro)->delete(route('apuestas.borrar', $this->sencilla))->assertNotFound();
    $this->actingAs($this->yo)->delete(route('apuestas.borrar', $this->sencilla))->assertSessionHas('aviso', 'Apuesta borrada.');
    expect(Bet::find($this->sencilla->id))->toBeNull();

    // Sin pronóstico no tiene hora: no se borra
    $this->actingAs($this->yo)->delete(route('apuestas.borrar', $this->realManual))->assertSessionHasErrors('apuesta');

    // Ya empezó
    $this->travelTo(Carbon::parse('2026-12-06 15:30', 'UTC'));
    $this->actingAs($this->yo)->delete(route('apuestas.borrar', $this->foldAnulada))->assertSessionHasErrors('apuesta');
    expect(Bet::count())->toBe(5);
});

it('Mis apuestas muestra pendientes arriba, totales sencillos y separa lo de dentro y fuera del sistema en real', function () {
    $this->artisan('apuestas:liquidar');

    $this->actingAs($this->yo)->get(route('apuestas.index'))->assertOk()
        ->assertSeeInOrder(['Apostado', '$12.50', 'Te pagaron', '$15.25', 'Saldo', '+$2.75', 'Pendientes', 'Sevilla · Tiros de esquina: Más de 4.5', 'Liquidadas', 'Resultado final: Real Madrid'])
        ->assertSee('Fold de 2')->assertSee('¿Cómo terminó?')->assertDontSee('Boca - River');

    $this->actingAs($this->yo)->get(route('apuestas.index', ['modo' => 'real']))->assertOk()
        ->assertSeeInOrder(['Dentro del sistema', '+$7.50', 'Fuera del sistema', '$0.00', 'Pendientes', 'Boca - River', 'Sin pronóstico'])
        ->assertSee('Pasa tu unidad');

    // Otro usuario no ve nada mío
    $this->actingAs(User::factory()->create())->get(route('apuestas.index'))->assertOk()
        ->assertSee('No hay apuestas pendientes.')->assertDontSee('Resultado final: Real Madrid');
});
