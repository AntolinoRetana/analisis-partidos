<?php

use App\Futbol\Examen\ModeloCongelado;
use App\Futbol\Pronostico\VersionDelModelo;
use Illuminate\Support\Facades\Artisan;

// Fase 4: el modelo quedó congelado el 2026-12-03 (versión 2.6) antes de correr los exámenes, y los resultados son de
// esa versión. Al cerrar la fase (2026-12-04) se pasó a la 2.6.1: el congelado queda como registro y los exámenes ya no
// se pueden recalcular con el modelo actual (solo consultar lo guardado).
it('guarda el modelo congelado de los exámenes y el actual ya es otro', function () {
    expect(config('examenes.congelado'))->toMatchArray(['version' => '2.6', 'huella' => '6e1a6c79286a'])
        ->and(VersionDelModelo::version())->toBe('2.6.1')
        ->and(ModeloCongelado::diferencias())->toHaveCount(2)
        ->and(ModeloCongelado::aviso())->toContain('congelado 2.6 (huella 6e1a6c79286a)')->toContain('versión 2.6.1')
        ->and(ModeloCongelado::rechazo())->toContain('no se pueden recalcular');
});

it('no deja correr los exámenes con otro modelo', function () {
    congelarModeloParaPruebas();
    expect(ModeloCongelado::diferencias())->toBe([])
        ->and(ModeloCongelado::aviso())->toBeNull();

    config(['modelo.parametros.rho' => config('modelo.parametros.rho') + 0.01]);

    expect(fn () => ModeloCongelado::revisar())->toThrow(RuntimeException::class, 'huella');
});

it('detecta un cambio de versión', function () {
    congelarModeloParaPruebas();
    config(['modelo.version' => '9.9']);

    expect(ModeloCongelado::diferencias())->toHaveCount(1)
        ->and(ModeloCongelado::diferencias()[0])->toContain('9.9');
});

it('los comandos que solo leen avisan y los que recalculan se niegan', function () {
    expect(Artisan::call('examen:correr'))->toBe(1)
        ->and(Artisan::output())->toContain('no se pueden recalcular')
        ->and(Artisan::call('examen:comprobar'))->toBe(1)
        ->and(Artisan::call('examen:copas'))->toBe(1);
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
