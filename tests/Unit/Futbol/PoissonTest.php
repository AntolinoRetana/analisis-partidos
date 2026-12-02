<?php

use App\Futbol\Goles\MatrizDeMarcadores;
use App\Futbol\Goles\MercadosDeGoles;
use App\Futbol\Goles\Poisson;

// Los valores esperados se calcularon aparte, con la fórmula directa
const TOLERANCIA = 0.000001;

function mercados(float $local, float $visita, float $rho = 0.0): MercadosDeGoles
{
    return new MercadosDeGoles(new MatrizDeMarcadores($local, $visita, $rho));
}

it('calcula la probabilidad de cada cantidad de goles', function () {
    // Con promedio 2: P(0) = e^-2, P(1) = 2·e^-2, P(2) = 2·e^-2, P(3) = (4/3)·e^-2
    expect(Poisson::probabilidad(2.0, 0))->toEqualWithDelta(0.135335, TOLERANCIA)
        ->and(Poisson::probabilidad(2.0, 1))->toEqualWithDelta(0.270671, TOLERANCIA)
        ->and(Poisson::probabilidad(2.0, 2))->toEqualWithDelta(0.270671, TOLERANCIA)
        ->and(Poisson::probabilidad(2.0, 3))->toEqualWithDelta(0.180447, TOLERANCIA)
        ->and(Poisson::probabilidad(2.0, -1))->toBe(0.0);
});

it('cubre todos los goles posibles aunque el promedio sea alto', function () {
    expect(array_sum(Poisson::distribucion(6.0)))->toEqualWithDelta(1.0, 1e-10)
        ->and(count(Poisson::distribucion(6.0)))->toBeGreaterThan(20);
});

it('suma 1 entre todos los marcadores', function (float $l, float $v, float $rho) {
    $m = new MatrizDeMarcadores($l, $v, $rho);

    expect($m->sumar(fn () => true))->toEqualWithDelta(1.0, 1e-12);
})->with([[1.5, 1.0, 0.0], [2.66, 0.72, -0.05], [0.3, 0.2, 0.1], [5.0, 4.0, -0.15]]);

it('calcula 1X2, más/menos y ambos marcan sin corrección', function () {
    $m = mercados(1.5, 1.0);

    expect($m->local())->toEqualWithDelta(0.487946, TOLERANCIA)
        ->and($m->empate())->toEqualWithDelta(0.259847, TOLERANCIA)
        ->and($m->visita())->toEqualWithDelta(0.252207, TOLERANCIA)
        ->and($m->masDe(1.5))->toEqualWithDelta(0.712703, TOLERANCIA)
        ->and($m->masDe(2.5))->toEqualWithDelta(0.456187, TOLERANCIA)
        ->and($m->masDe(3.5))->toEqualWithDelta(0.242424, TOLERANCIA)
        ->and($m->ambosMarcan())->toEqualWithDelta(0.491075, TOLERANCIA)
        ->and($m->localMasDe(1.5))->toEqualWithDelta(0.442175, TOLERANCIA)
        ->and($m->visitaMarca())->toEqualWithDelta(0.632121, TOLERANCIA);
});

it('sin corrección, ambos marcan es P(local marca) × P(visita marca)', function () {
    $m = mercados(1.5, 1.0);

    expect($m->ambosMarcan())->toEqualWithDelta($m->localMarca() * $m->visitaMarca(), 1e-12);
});

it('cuadra la doble oportunidad y las líneas', function () {
    $m = mercados(2.66, 0.72, -0.05);

    expect($m->localOEmpate() + $m->empateOVisita() + $m->localOVisita())->toEqualWithDelta(2.0, 1e-12)
        ->and($m->local() + $m->empate() + $m->visita())->toEqualWithDelta(1.0, 1e-12)
        ->and($m->masDe(2.5) + $m->menosDe(2.5))->toEqualWithDelta(1.0, 1e-12);
});

it('da lo mismo a los dos equipos si esperan los mismos goles', function () {
    $m = mercados(1.3, 1.3, -0.08);

    expect($m->local())->toEqualWithDelta($m->visita(), 1e-12);
});

it('aplica Dixon-Coles solo a 0-0, 1-0, 0-1 y 1-1', function () {
    $con = new MatrizDeMarcadores(2.66, 0.72, -0.05);
    $sin = new MatrizDeMarcadores(2.66, 0.72);

    // Con rho negativo suben el 0-0 y el 1-1, y bajan el 1-0 y el 0-1
    expect($con->probabilidad(0, 0))->toEqualWithDelta(0.037308, TOLERANCIA)
        ->and($con->probabilidad(1, 0))->toEqualWithDelta(0.087306, TOLERANCIA)
        ->and($con->probabilidad(0, 1))->toEqualWithDelta(0.021254, TOLERANCIA)
        ->and($con->probabilidad(1, 1))->toEqualWithDelta(0.068468, TOLERANCIA)
        ->and($con->probabilidad(0, 0))->toBeGreaterThan($sin->probabilidad(0, 0))
        ->and($con->probabilidad(1, 0))->toBeLessThan($sin->probabilidad(1, 0))
        ->and($con->probabilidad(2, 1))->toEqualWithDelta($sin->probabilidad(2, 1), 1e-12);
});

// Números del ejemplo explicado al usuario; no son parámetros del modelo
it('reproduce el ejemplo Real Madrid vs Alavés', function () {
    $m = mercados(2.66, 0.72, -0.05);
    $top = $m->marcadoresMasProbables();

    expect($m->local())->toEqualWithDelta(0.781979, TOLERANCIA)
        ->and($m->empate())->toEqualWithDelta(0.144501, TOLERANCIA)
        ->and($m->visita())->toEqualWithDelta(0.073520, TOLERANCIA)
        ->and($m->masDe(2.5))->toEqualWithDelta(0.656386, TOLERANCIA)
        ->and($m->ambosMarcan())->toEqualWithDelta(0.480607, TOLERANCIA)
        ->and($m->localMasDe(1.5))->toEqualWithDelta(0.743990, TOLERANCIA)
        ->and(array_map(fn ($x) => "{$x['local']}-{$x['visita']}", $top))->toBe(['2-0', '3-0', '1-0', '2-1', '3-1'])
        ->and($top[0]['probabilidad'])->toEqualWithDelta(0.120453, TOLERANCIA);
});

it('entrega todos los mercados juntos', function () {
    $todos = mercados(1.5, 1.0)->todos();

    expect(array_keys($todos))->toBe([
        'goles_esperados', '1x2', 'doble_oportunidad', 'goles_totales', 'ambos_marcan', 'goles_local', 'goles_visita', 'marcadores',
    ])
        ->and(array_keys($todos['goles_totales']))->toBe(['1.5', '2.5', '3.5'])
        ->and($todos['marcadores'])->toHaveCount(5);
});

it('rechaza datos imposibles', function (callable $crear) {
    expect($crear)->toThrow(InvalidArgumentException::class);
})->with([
    'goles esperados en cero' => [fn () => new MatrizDeMarcadores(0.0, 1.0)],
    'goles esperados negativos' => [fn () => new MatrizDeMarcadores(1.0, -0.5)],
    'goles esperados absurdos' => [fn () => new MatrizDeMarcadores(40.0, 1.0)],
    'rho que da probabilidades negativas' => [fn () => new MatrizDeMarcadores(3.0, 2.0, 0.5)],
    'rho no numérico' => [fn () => new MatrizDeMarcadores(1.0, 1.0, NAN)],
    'línea sin .5' => [fn () => mercados(1.5, 1.0)->masDe(2.0)],
]);
