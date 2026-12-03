<?php

use App\Futbol\Goles\Goleadores;

$jugador = fn (string $n, int $g, int $pj) => ['nombre' => $n, 'goles' => $g, 'partidos' => $pj, 'penaltis' => 0];

it('reparte los goles esperados del equipo según la parte de cada jugador', function () use ($jugador) {
    // Equipo de 2 goles por partido; el jugador hace 0.6 por partido = 30 % de los goles
    [$j] = Goleadores::calcular(2.0, 2.0, 10, [$jugador('Nueve', 6, 10)], 3);

    expect($j['parte'])->toEqualWithDelta(0.3, 1e-9)
        ->and($j['media'])->toEqualWithDelta(0.6, 1e-9)
        ->and($j['marca'])->toEqualWithDelta(1 - exp(-0.6), 1e-9)
        ->and($j['dos_o_mas'])->toEqualWithDelta(1 - exp(-0.6) * 1.6, 1e-9);
});

it('mide la parte por partido jugado, no por partidos del equipo', function () use ($jugador) {
    // 3 goles en 5 partidos rinde más que 4 goles en 15
    $lista = Goleadores::calcular(1.5, 1.5, 15, [$jugador('Suplente', 4, 15), $jugador('Recién llegado', 3, 5)], 3);

    expect(array_column($lista, 'nombre'))->toBe(['Recién llegado', 'Suplente']);
});

it('deja fuera a quien jugó poco o no marcó, y nunca pasa del total del equipo', function () use ($jugador) {
    $lista = Goleadores::calcular(1.0, 1.0, 10, [$jugador('Pocos', 2, 2), $jugador('Cero', 0, 10), $jugador('Todo', 9, 4)], 3);

    expect(array_column($lista, 'nombre'))->toBe(['Todo'])
        ->and($lista[0]['parte'])->toBe(1.0);
});

it('sin goles del equipo no hay goleadores', function () use ($jugador) {
    expect(Goleadores::calcular(1.2, 0.0, 10, [$jugador('Nueve', 3, 5)], 3))->toBe([]);
});

it('acerca a su ritmo de toda la temporada al que jugó pocos partidos', function () use ($jugador) {
    // 5 goles en 6 de los 13 partidos del equipo: 0.83 por partido jugado, 0.38 contando todos.
    // Con 5 imaginarios: (5 + 5 × 5/13) / (6 + 5) = 0.63
    [$pocos] = Goleadores::calcular(2.0, 2.0, 13, [$jugador('Pocos', 5, 6)], 3, 5.0);
    [$todos] = Goleadores::calcular(2.0, 2.0, 13, [$jugador('Todos', 10, 13)], 3, 5.0);

    expect($pocos['parte'])->toEqualWithDelta((5 + 5 * 5 / 13) / 11 / 2, 1e-9)
        // Quien jugó todos los partidos no cambia
        ->and($todos['parte'])->toEqualWithDelta(10 / 13 / 2, 1e-9);
});
