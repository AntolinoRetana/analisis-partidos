<?php

use App\Futbol\Examen\ModeloCongelado;

// Fase 4: el modelo quedó congelado el 2026-12-03 antes de correr los exámenes.
// Si esta prueba falla, alguien cambió el modelo durante la Fase 4: los exámenes ya no serían de la versión 2.6.
it('mantiene el modelo congelado para los exámenes', function () {
    expect(ModeloCongelado::diferencias())->toBe([]);
});

it('no deja correr los exámenes con otro modelo', function () {
    config(['modelo.parametros.rho' => config('modelo.parametros.rho') + 0.01]);

    expect(fn () => ModeloCongelado::revisar())->toThrow(RuntimeException::class, 'huella');
});

it('detecta un cambio de versión', function () {
    config(['modelo.version' => '9.9']);

    expect(ModeloCongelado::diferencias())->toHaveCount(1)
        ->and(ModeloCongelado::diferencias()[0])->toContain('9.9');
});

it('fija las reglas de los exámenes antes de correrlos', function () {
    $reglas = config('examenes.reglas');

    expect(config('examenes.periodos'))->toBe(['estudio' => [2022, 2023], 'examen_1' => [2024], 'examen_2' => [2025]])
        ->and($reglas['dinero_real'])->toMatchArray([
            'tipos' => ['ganador', 'goles'], 'niveles' => ['alta', 'media_alta'],
            'puntos' => 0.03, 'ganancia_minima' => 0.0, 'apuestas_minimas' => 200,
        ])
        ->and($reglas['tope_media']['mercados'])->toBe(['corners', 'tarjetas']);
});
