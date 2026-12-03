<?php

use App\Futbol\Cruzado\AjusteCruzado;
use App\Futbol\Cruzado\ParametrosCruzados;
use App\Futbol\Cruzado\PartidoDeCopa;

// Partido de copa entre dos equipos promedio de su liga (ataque y defensa 0)
function copa(int $dia, int $ligaLocal, int $ligaVisita, int $gl, int $gv, bool $neutral = false, int $competicion = 1): PartidoDeCopa
{
    return new PartidoDeCopa($dia * 86400, $competicion, $neutral, 1, 2, $ligaLocal, $ligaVisita, 0.0, 0.0, 0.0, 0.0, $gl, $gv);
}

// La liga 1 gana 3-1 de local y 2-1 de visita a la liga 2
function crucesBase(): array
{
    $partidos = [];

    foreach (range(1, 40) as $dia) {
        $partidos[] = $dia % 2 ? copa($dia, 1, 2, 3, 1) : copa($dia, 2, 1, 1, 2);
    }

    return $partidos;
}

function cruzados(float $acercarLiga = 1.0): ParametrosCruzados
{
    return new ParametrosCruzados(acercarLiga: $acercarLiga, acercarCompeticion: 1.0, vidaMedia: null);
}

it('le da más fuerza a la liga que gana los cruces', function () {
    $f = (new AjusteCruzado)->ajustar(crucesBase(), 1000 * 86400, cruzados());

    expect($f->fuerzaDeLiga(1))->toBeGreaterThan($f->fuerzaDeLiga(2));

    // De local o de visita, el equipo de la liga 1 espera más goles
    [$l, $v] = $f->golesEsperados(copa(500, 1, 2, 0, 0));
    expect($l)->toBeGreaterThan($v);
    [$l, $v] = $f->golesEsperados(copa(500, 2, 1, 0, 0));
    expect($v)->toBeGreaterThan($l);
});

it('no usa los partidos posteriores al corte', function () {
    $antes = (new AjusteCruzado)->ajustar(crucesBase(), 41 * 86400, cruzados());
    $conFuturo = (new AjusteCruzado)->ajustar([...crucesBase(), copa(60, 2, 1, 9, 0)], 41 * 86400, cruzados());

    expect($conFuturo->liga)->toEqual($antes->liga);
});

it('sin localía en campo neutral', function () {
    $f = (new AjusteCruzado)->ajustar(crucesBase(), 1000 * 86400, cruzados());
    [$enCasa] = $f->golesEsperados(copa(500, 1, 1, 0, 0));
    [$neutralL, $neutralV] = $f->golesEsperados(copa(500, 1, 1, 0, 0, neutral: true));

    expect($neutralL)->toEqualWithDelta($neutralV, 1e-9)
        ->and($enCasa)->toBeGreaterThan($neutralL);
});

it('con muchos partidos imaginarios todas las ligas quedan iguales', function () {
    $f = (new AjusteCruzado)->ajustar(crucesBase(), 1000 * 86400, cruzados(acercarLiga: 1e9));

    expect(abs($f->fuerzaDeLiga(1) - $f->fuerzaDeLiga(2)))->toBeLessThan(1e-6);
});
