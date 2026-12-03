<?php

use App\Futbol\Bajas\AjustePorBajas;
use App\Futbol\Confianza\Nivel;

// Los valores de config/modelo.php ('bajas')
beforeEach(function () {
    $this->ajuste = new AjustePorBajas((require __DIR__.'/../../../config/modelo.php')['bajas']);
});

$baja = fn (string $lado, string $puesto, ?string $impacto = null, ?float $parte = null, int $ga = 20) => ['lado' => $lado, 'nombre' => "{$lado}-{$puesto}-{$impacto}-{$parte}", 'puesto' => $puesto, 'impacto' => $impacto, 'parte' => $parte, 'ga' => $ga];

it('baja el ataque por la parte de goles + asistencias del jugador, con reemplazo 0.5', function () use ($baja) {
    // El ejemplo: 23 de 93 goles + asistencias = 24.7 %; el ataque baja 12.4 %
    $a = $this->ajuste->calcular([$baja('local', 'ataque', parte: 23 / 93)]);

    expect($a['local']['ataque'])->toEqualWithDelta(1 - 0.5 * 23 / 93, 1e-9)
        ->and($a['local']['recibe'])->toBe(1.0)
        ->and($a['visita'])->toBe(['ataque' => 1.0, 'recibe' => 1.0])
        ->and($a['clave'])->toHaveCount(1)
        ->and(AjustePorBajas::golesEsperados(2.789, 0.893, $a)[0])->toEqualWithDelta(2.444, 0.001);
});

it('defensa o portero suben los goles que recibe el equipo; varios se multiplican con tope ×1.25', function () use ($baja) {
    $uno = $this->ajuste->calcular([$baja('visita', 'defensa', 'medio')]);
    $tres = $this->ajuste->calcular([$baja('visita', 'defensa', 'alto'), $baja('visita', 'defensa', 'alto'), $baja('visita', 'defensa', 'bajo')]);
    $dos = $this->ajuste->calcular([$baja('local', 'defensa', 'alto'), $baja('local', 'defensa', 'medio')]);

    // Lo que recibe el visitante lo marca el local
    expect(AjustePorBajas::golesEsperados(2.0, 1.0, $uno))->toEqualWithDelta([2.14, 1.0], 1e-9)
        ->and($dos['local']['recibe'])->toEqualWithDelta(1.12 * 1.07, 1e-9)
        ->and($tres['visita']['recibe'])->toBe(1.25)
        ->and($uno['clave'])->toHaveCount(1);
});

it('un jugador fuera de la tabla baja el ataque por impacto; medio o alto es baja clave', function () use ($baja) {
    $bajo = $this->ajuste->calcular([$baja('local', 'ataque', 'bajo')]);
    $alto = $this->ajuste->calcular([$baja('local', 'ataque', 'alto')]);

    expect($bajo['local']['ataque'])->toEqualWithDelta(0.97, 1e-9)
        ->and($bajo['clave'])->toBe([])
        ->and($alto['local']['ataque'])->toEqualWithDelta(0.88, 1e-9)
        ->and($alto['clave'])->toHaveCount(1);
});

it('el ataque baja como mucho 30 % y una parte menor a 15 % no es clave', function () use ($baja) {
    $a = $this->ajuste->calcular([$baja('local', 'ataque', parte: 0.40), $baja('local', 'ataque', 'alto'), $baja('local', 'ataque', parte: 0.10)]);

    expect($a['local']['ataque'])->toEqualWithDelta(0.70, 1e-9)
        ->and($a['clave'])->toHaveCount(2)
        ->and(array_column($a['jugadores'], 'clave'))->toBe([true, true, false]);
});

it('en un equipo que marca poco, 3 goles no son baja clave aunque pasen el 15 %', function () use ($baja) {
    // Celta: un jugador con 3 G y 0 A de 18 G+A del equipo = 16.7 %; otro con 5 G + 1 A = 33.3 %
    $tres = $this->ajuste->calcular([$baja('visita', 'ataque', parte: 3 / 18, ga: 3)]);
    $seis = $this->ajuste->calcular([$baja('visita', 'ataque', parte: 6 / 18, ga: 6)]);

    // Su parte sigue bajando el ataque; solo deja de ser clave
    expect($tres['visita']['ataque'])->toEqualWithDelta(1 - 0.5 * 3 / 18, 1e-9)
        ->and($tres['clave'])->toBe([])
        ->and($seis['clave'])->toHaveCount(1);
});

it('baja la confianza un nivel, sin pasar de Baja', function () {
    expect(Nivel::Alta->unoMenos())->toBe(Nivel::MediaAlta)
        ->and(Nivel::Media->unoMenos())->toBe(Nivel::Baja)
        ->and(Nivel::Baja->unoMenos())->toBe(Nivel::Baja);
});
