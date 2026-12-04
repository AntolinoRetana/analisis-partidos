<?php

use App\Apuestas\AjustesDeApuestas;
use App\Models\Bet;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

// Fase 5, paso 2. Viernes 4 de diciembre de 2026 a mediodía en El Salvador (18:00 UTC): el lunes siguiente es el 7.
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-04 18:00', 'UTC'));
    $this->yo = User::factory()->create();
    $this->ajustes = app(AjustesDeApuestas::class);
    $this->base = ['bankroll' => 500, 'real_bankroll' => null, 'stake_percent' => 1, 'daily_limit' => 3, 'weekly_limit' => 6, 'fold_max' => 3];
    $this->guardar = fn (array $cambios) => $this->ajustes->guardar($this->yo, $cambios + $this->base);
});

it('usa la fecha de El Salvador para hoy y el lunes siguiente', function () {
    expect([AjustesDeApuestas::hoy(), AjustesDeApuestas::proximoLunes()])->toBe(['2026-12-04', '2026-12-07']);

    // Sábado 03:00 UTC = viernes 21:00 en El Salvador
    $this->travelTo(Carbon::parse('2026-12-05 03:00', 'UTC'));
    expect(AjustesDeApuestas::hoy())->toBe('2026-12-04');

    // Un lunes, el siguiente es el de la otra semana
    $this->travelTo(Carbon::parse('2026-12-07 18:00', 'UTC'));
    expect(AjustesDeApuestas::proximoLunes())->toBe('2026-12-14');
});

it('la primera vez todo vale desde hoy', function () {
    expect(($this->guardar)([])['lunes'])->toBe([]);

    $hoy = $this->ajustes->vigentes($this->yo);
    expect($hoy->valid_from)->toBe('2026-12-04')
        ->and(AjustesDeApuestas::unidad($hoy))->toBe(5.0)
        ->and(AjustesDeApuestas::unidad($hoy, true))->toBeNull()
        ->and($this->ajustes->pendientes($this->yo))->toBeNull();
});

it('lo que baja el riesgo vale desde hoy y lo que lo sube, desde el lunes', function () {
    ($this->guardar)([]);

    // Unidad más chica, límite más bajo y banca real: desde hoy
    $r = ($this->guardar)(['stake_percent' => 0.5, 'daily_limit' => 2, 'real_bankroll' => 300]);
    expect($r)->toBe(['hoy' => ['real_bankroll', 'stake_percent', 'daily_limit'], 'lunes' => [], 'desde' => '2026-12-07'])
        ->and(AjustesDeApuestas::unidad($this->ajustes->vigentes($this->yo)))->toBe(2.5)
        ->and(AjustesDeApuestas::unidad($this->ajustes->vigentes($this->yo), true))->toBe(1.5);

    // Subir la banca, el límite de la semana y el fold espera al lunes; bajar el del día sigue siendo ya
    $r = ($this->guardar)(['bankroll' => 1000, 'stake_percent' => 0.5, 'daily_limit' => 1, 'weekly_limit' => 8, 'fold_max' => 5, 'real_bankroll' => 300]);
    expect($r['hoy'])->toBe(['daily_limit'])
        ->and($r['lunes'])->toBe(['bankroll', 'weekly_limit', 'fold_max']);

    $hoy = $this->ajustes->vigentes($this->yo);
    $lunes = $this->ajustes->pendientes($this->yo);
    expect([$hoy->bankroll, $hoy->daily_limit, $hoy->weekly_limit, $hoy->fold_max])->toBe([500.0, 1.0, 6.0, 3])
        ->and([$lunes->valid_from, $lunes->bankroll, $lunes->daily_limit, $lunes->weekly_limit, $lunes->fold_max])->toBe(['2026-12-07', 1000.0, 1.0, 8.0, 5]);

    // El lunes ya vale
    $this->travelTo(Carbon::parse('2026-12-07 12:00', 'UTC'));
    expect(AjustesDeApuestas::unidad($this->ajustes->vigentes($this->yo)))->toBe(5.0)
        ->and($this->ajustes->pendientes($this->yo))->toBeNull();
});

it('volver a los valores de hoy cancela lo que esperaba al lunes', function () {
    ($this->guardar)([]);
    ($this->guardar)(['fold_max' => 5]);
    expect($this->ajustes->pendientes($this->yo))->not->toBeNull();

    expect(($this->guardar)([]))->toMatchArray(['hoy' => [], 'lunes' => []])
        ->and($this->ajustes->pendientes($this->yo))->toBeNull()
        ->and($this->yo->betSettings()->count())->toBe(1);
});

it('no deja subir la unidad si el mes va en pérdida', function () {
    ($this->guardar)([]);
    Bet::create(['user_id' => $this->yo->id, 'mode' => Bet::PRACTICA, 'units' => 1, 'unit_value' => 5, 'stake' => 5, 'odd' => 1.8,
        'status' => 'perdida', 'profit' => -5, 'placed_at' => now()->subDay(), 'settled_at' => now()->subHours(2)]);
    // Una real perdida no cuenta para la práctica
    Bet::create(['user_id' => $this->yo->id, 'mode' => Bet::REAL, 'units' => 2, 'unit_value' => 5, 'stake' => 10, 'odd' => 3,
        'status' => 'ganada', 'profit' => 20, 'placed_at' => now()->subDay(), 'settled_at' => now()->subHours(2)]);

    expect($this->ajustes->mesEnPerdida($this->yo))->toBeTrue()
        ->and(fn () => ($this->guardar)(['stake_percent' => 2]))->toThrow(ValidationException::class)
        // Bajarla sí
        ->and(($this->guardar)(['stake_percent' => 0.5])['hoy'])->toBe(['stake_percent']);

    // El mes siguiente ya se puede (espera al lunes)
    $this->travelTo(Carbon::parse('2027-01-02 18:00', 'UTC'));
    expect(($this->guardar)(['stake_percent' => 2])['lunes'])->toBe(['stake_percent']);
});

it('muestra la pantalla y guarda con las reglas', function () {
    $this->actingAs($this->yo)->get(route('apuestas.ajustes'))
        ->assertOk()->assertSee('Antes de anotar apuestas, pon tu banca de práctica');

    $this->actingAs($this->yo)->put(route('apuestas.ajustes.update'), $this->base)
        ->assertRedirect(route('apuestas.ajustes'))->assertSessionHas('aviso', fn ($a) => str_starts_with($a, 'Guardado. Desde hoy:'));

    $this->actingAs($this->yo)->put(route('apuestas.ajustes.update'), ['fold_max' => 4] + $this->base)
        ->assertSessionHas('aviso', 'Guardado. Desde el lunes 07/12: máximo del fold (sube el riesgo).');

    $this->actingAs($this->yo)->get(route('apuestas.ajustes'))
        ->assertOk()->assertSee('$5.00')->assertSee('Desde el lunes 07/12')->assertSee('Máximo del fold: 3 selecciones → 4 selecciones');

    // Semana menor que el día, porcentaje fuera de rango
    $this->actingAs($this->yo)->put(route('apuestas.ajustes.update'), ['weekly_limit' => 2, 'stake_percent' => 3] + $this->base)
        ->assertSessionHasErrors(['weekly_limit', 'stake_percent']);
});

it('cada usuario tiene sus propios ajustes y sin sesión no entra', function () {
    ($this->guardar)([]);
    $otro = User::factory()->create();

    expect($this->ajustes->vigentes($otro))->toBeNull();
    $this->actingAs($otro)->get(route('apuestas.ajustes'))->assertOk()->assertDontSee('$5.00');

    auth()->logout();
    $this->get(route('apuestas.ajustes'))->assertRedirect(route('login'));
});
