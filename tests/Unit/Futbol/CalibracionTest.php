<?php

use App\Futbol\Calibracion\Acumulador;
use App\Futbol\Calibracion\OpcionesFavoritas;

// Filas de un grupo del acumulador
function filasDe(Acumulador $a, string $grupo): array
{
    return array_values(array_filter($a->filas(), fn ($f) => $f['grupo'] === $grupo));
}

// $aciertos de $total partidos con la misma probabilidad
function repetir(float $probabilidad, int $aciertos, int $total, int $lineas = 1): array
{
    $a = new Acumulador;

    foreach (range(1, $total) as $partido) {
        foreach (range(1, $lineas) as $linea) {
            $a->agregar('Goles', $probabilidad, $partido <= $aciertos, $partido);
        }
    }

    return filasDe($a, 'Goles')[0];
}

it('separa los niveles como la escala de confianza', function () {
    expect(array_map([Acumulador::class, 'nivel'], [0.30, 0.5499, 0.55, 0.65, 0.75, 0.85, 0.99]))->toBe([0, 0, 1, 2, 3, 4, 4]);
});

it('marca como bien, inflado o corto según lo que pasó', function () {
    expect(repetir(0.70, 700, 1000)['veredicto'])->toBe('bien')
        ->and(repetir(0.70, 600, 1000)['veredicto'])->toBe('INFLADO')
        ->and(repetir(0.70, 800, 1000)['veredicto'])->toBe('se queda corto')
        // Diferencia chica: no importa aunque haya muchos datos
        ->and(repetir(0.70, 6800, 10000)['veredicto'])->toBe('bien')
        ->and(repetir(0.70, 10, 20)['veredicto'])->toBe('pocos datos');
});

it('mide el azar con los partidos, no con las líneas del mismo partido', function () {
    $fila = repetir(0.70, 62, 100, lineas: 10);

    expect($fila['casos'])->toBe(1000)
        ->and($fila['partidos'])->toBe(100)
        // 8 puntos con solo 100 partidos puede ser azar
        ->and($fila['veredicto'])->toBe('bien');
});

it('junta todos los mercados al final', function () {
    $a = new Acumulador;
    $a->agregar('Goles', 0.6, true, 1);
    $a->agregar('Córners', 0.6, false, 1);
    $todos = $a->filas()[2];

    expect([$todos['grupo'], $todos['casos'], $todos['partidos'], $todos['paso']])->toBe(['Todos', 2, 1, 0.5]);
});

it('toma el lado más probable de cada mercado y mira si pasó', function () {
    // Local muy superior; terminó 0-2
    $opciones = OpcionesFavoritas::deGoles(2.5, 0.6, 0.0, 0, 2);
    $de = fn (string $g) => array_values(array_filter($opciones, fn ($o) => $o[0] === $g));

    // El favorito era el local: falló
    expect($de('Ganador (1X2)')[0][1])->toBeGreaterThan(0.7)
        ->and($de('Ganador (1X2)')[0][2])->toBeFalse()
        // Ambos marcan era poco probable: el lado favorito es "no", y no marcaron los dos
        ->and($de('Ambos marcan')[0][1])->toBeGreaterThan(0.5)
        ->and($de('Ambos marcan')[0][2])->toBeTrue()
        ->and($opciones)->toHaveCount(10)
        ->and(min(array_column(array_slice($opciones, 1), 1)))->toBeGreaterThanOrEqual(0.5);
});

it('hace lo mismo con córners', function () {
    $opciones = OpcionesFavoritas::deConteo('corners', 7.0, 3.0, 10.0, ['total' => [9.5], 'equipo' => [4.5]], 2, 6);

    expect($opciones)->toHaveCount(3)
        // El local casi seguro pasaba de 4.5 y sacó 2
        ->and($opciones[1][1])->toBeGreaterThan(0.5)
        ->and($opciones[1][2])->toBeFalse();
});
