<?php

use App\Futbol\Calibracion\MedidasDeConfianza;

// Fila del control: partido, probabilidad, si pasó y niveles (0 = Baja ... 3 = Alta)
function filaDeControl(int $partido, float $p, int $paso, int $a, int $b): array
{
    return ['liga' => 'x', 'partido' => $partido, 'grupo' => 'Goles totales', 'p' => $p, 'paso' => $paso, 'A' => $a, 'B' => $b, 'C' => $a];
}

it('resume lo que dijo, lo que pasó y el Brier', function () {
    $r = MedidasDeConfianza::resumen([filaDeControl(1, 0.8, 1, 3, 3), filaDeControl(2, 0.6, 0, 1, 1)]);

    expect($r['n'])->toBe(2)
        ->and($r['dijo'])->toEqualWithDelta(0.7, 1e-9)
        ->and($r['paso'])->toEqualWithDelta(0.5, 1e-9)
        ->and($r['brier'])->toEqualWithDelta((0.04 + 0.36) / 2, 1e-9)
        ->and(MedidasDeConfianza::resumen([]))->toBeNull();
});

it('compara las bajadas con las que no, solo dentro de la misma banda', function () {
    $filas = [];

    // Banda 75-85: las que no bajan pasan 4 de 4; las bajadas, 2 de 4
    foreach ([1, 1, 1, 1] as $i => $paso) {
        $filas[] = filaDeControl($i, 0.80, $paso, 3, 3);
    }

    foreach ([1, 1, 0, 0] as $i => $paso) {
        $filas[] = filaDeControl(10 + $i, 0.80, $paso, 3, 1);
    }

    // Otra banda sin bajadas: no entra en la comparación
    $filas[] = filaDeControl(30, 0.95, 0, 3, 3);

    $e = MedidasDeConfianza::efectoDeBajar($filas, 'B');

    expect($e['bajadas'])->toBe(4)
        ->and($e['sin_bajar'])->toBe(5)
        ->and($e['diferencia'])->toEqualWithDelta(-0.5, 1e-9)
        ->and(MedidasDeConfianza::efectoDeBajar($filas, 'C'))->toBeNull();
});

it('el Brier mejora cuando el nivel de verdad separa aciertos de fallos', function () {
    $filas = [];

    foreach (range(1, 40) as $i) {
        // El nivel B sabe cuáles van a pasar; el A es siempre el mismo
        $filas[] = filaDeControl($i, 0.70, $i % 2, 2, $i % 2 ? 2 : 0);
    }

    $r = MedidasDeConfianza::brierConNivel($filas, $filas, ['A', 'B']);

    expect($r['A'][1])->toEqualWithDelta(0.0, 1e-9)
        ->and($r['B'][0])->toBeLessThan($r['sin_nivel'] - 0.2);
});
