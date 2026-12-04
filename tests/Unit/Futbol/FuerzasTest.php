<?php

use App\Futbol\Fuerza\AjusteDeFuerzas;
use App\Futbol\Fuerza\Calibrador;
use App\Futbol\Fuerza\HistorialDeLiga;
use App\Futbol\Fuerza\Parametros;
use App\Futbol\Fuerza\PartidoJugado;
use App\Futbol\Goles\MatrizDeMarcadores;

const DIA = 86400;

function jugado(int $dia, int $local, int $visita, int $gl, int $gv, int $temporada = 2022): PartidoJugado
{
    return new PartidoJugado($dia * DIA, $temporada, $local, $visita, $gl, $gv);
}

function parametros(array $cambios = []): Parametros
{
    return (new Parametros(vidaMedia: 10000, refuerzo: 1.0, recientes: 5, acercar: 1.0, ascendido: 0.0, rho: 0.0))->con($cambios);
}

// Liga de 6 equipos: el 1 gana 3-0 a todos y el resto empata 1-1 entre sí (ida y vuelta)
function ligaBase(): array
{
    $partidos = [];
    $dia = 1;

    foreach (range(1, 6) as $local) {
        foreach (range(1, 6) as $visita) {
            if ($local !== $visita) {
                $goles = $local === 1 ? [3, 0] : ($visita === 1 ? [0, 3] : [1, 1]);
                $partidos[] = jugado($dia++, $local, $visita, ...$goles);
            }
        }
    }

    return $partidos;
}

function fuerzas(array $partidos, Parametros $p, int $corte = 1000, array $ascendidos = [])
{
    return (new AjusteDeFuerzas)->ajustar($partidos, $corte * DIA, $p, $ascendidos);
}

it('mide cada gol según la fuerza del rival', function () {
    // El 2 recibe 4 del equipo fuerte; el 3 recibe 4 de uno normal
    $partidos = [...ligaBase(), jugado(100, 2, 1, 0, 4), jugado(101, 3, 6, 0, 4)];
    $f = fuerzas($partidos, parametros());

    expect($f->defensa(2))->toBeGreaterThan($f->defensa(3))
        ->and($f->ranking()[0])->toBe(1);
});

it('calcula una sola localía para toda la liga', function () {
    // Todos iguales: siempre gana el local 2-1
    $partidos = [];

    foreach (range(1, 40) as $i) {
        $partidos[] = jugado($i, $i % 4 + 1, ($i + 1) % 4 + 1, 2, 1);
    }

    $f = fuerzas($partidos, parametros());
    [$l, $v] = $f->golesEsperados(1, 2);

    expect(exp($f->localia))->toEqualWithDelta(2.0, 0.001)
        ->and($l)->toEqualWithDelta(2.0, 0.01)
        ->and($v)->toEqualWithDelta(1.0, 0.01);
});

it('da más peso a los partidos recientes', function () {
    // El 2 marcaba mucho hace tiempo y ahora no marca
    $partidos = ligaBase();

    foreach (range(1, 5) as $i) {
        $partidos[] = jugado(100 + $i, 2, 3 + $i % 4, 4, 1);
    }

    foreach (range(1, 5) as $i) {
        $partidos[] = jugado(200 + $i, 2, 3 + $i % 4, 0, 1);
    }

    $corto = fuerzas($partidos, parametros(['vidaMedia' => 30]), 210);
    $largo = fuerzas($partidos, parametros(['vidaMedia' => 10000]), 210);

    expect($corto->ataque(2))->toBeLessThan($largo->ataque(2));
});

it('refuerza los últimos partidos de cada equipo', function () {
    $partidos = ligaBase();

    foreach (range(1, 5) as $i) {
        $partidos[] = jugado(200 + $i, 4, 2 + $i % 4 === 4 ? 6 : 2 + $i % 4, 4, 0);
    }

    $sin = fuerzas($partidos, parametros(['refuerzo' => 1.0]), 210);
    $con = fuerzas($partidos, parametros(['refuerzo' => 3.0]), 210);

    expect($con->ataque(4))->toBeGreaterThan($sin->ataque(4));
});

it('acerca a la media a un equipo con pocos partidos', function () {
    // El 7 jugó una sola vez y metió 5
    $partidos = [...ligaBase(), jugado(100, 7, 2, 5, 0)];

    $poco = fuerzas($partidos, parametros(['acercar' => 1.0]));
    $mucho = fuerzas($partidos, parametros(['acercar' => 20.0]));

    expect($mucho->ataque(7))->toBeLessThan($poco->ataque(7))
        ->and($mucho->ataque(7))->toBeGreaterThan(0.0);
});

it('supone más débil a un recién ascendido sin partidos', function () {
    $f = fuerzas(ligaBase(), parametros(['ascendido' => 0.3]), ascendidos: [9]);

    [$conAscendido] = $f->golesEsperados(9, 2);
    [$conNuevoNormal] = $f->golesEsperados(8, 2);

    expect($conAscendido)->toBeLessThan($conNuevoNormal);
});

it('con centros propios (solo para variantes) arranca a cada equipo en su punto, ataque y defensa por separado', function () {
    $p = parametros(['ascendido' => 0.3, 'acercar' => 5.0]);
    $partidos = [...ligaBase(), jugado(100, 9, 2, 2, 0), jugado(101, 3, 9, 1, 1)];
    $ajuste = new AjusteDeFuerzas;

    // Sin centros, igual que siempre; con el mismo punto del ascendido, también
    $oficial = $ajuste->ajustar($partidos, 1000 * DIA, $p, [9]);
    $igual = $ajuste->ajustar($partidos, 1000 * DIA, $p, [9], centros: [9 => [-0.3, -0.3]]);
    expect($igual->ataque)->toEqualWithDelta($oficial->ataque, 1e-9)
        ->and($igual->defensa)->toEqualWithDelta($oficial->defensa, 1e-9);

    // Un equipo sin partidos queda justo en su punto; con partidos, el punto lo mueve
    $sinJugar = $ajuste->ajustar(ligaBase(), 1000 * DIA, $p, [9], centros: [9 => [0.4, -0.5]]);
    $conPunto = $ajuste->ajustar($partidos, 1000 * DIA, $p, [9], centros: [9 => [0.4, -0.5]]);
    expect($sinJugar->ataque(9))->toEqualWithDelta(0.4, 1e-6)
        ->and($sinJugar->defensa(9))->toEqualWithDelta(-0.5, 1e-6)
        ->and($conPunto->ataque(9))->toBeGreaterThan($oficial->ataque(9))
        ->and($conPunto->defensa(9))->toBeLessThan($oficial->defensa(9));
});

it('no usa partidos jugados después del corte', function () {
    $antes = fuerzas(ligaBase(), parametros(), 500);
    $despues = fuerzas([...ligaBase(), jugado(600, 2, 3, 7, 0)], parametros(), 500);

    expect($despues->ataque(2))->toBe($antes->ataque(2));
});

it('detecta los ascendidos solo si hay datos del año anterior', function () {
    expect(HistorialDeLiga::ascendidos([1, 2, 3], [1, 2, 4]))->toBe([3])
        ->and(HistorialDeLiga::ascendidos([1, 2, 3], []))->toBe([]);
});

it('puntúa con la misma probabilidad que la matriz de marcadores', function () {
    $matriz = new MatrizDeMarcadores(1.4, 1.1, -0.05);

    foreach ([[0, 0], [1, 1], [2, 1], [0, 3]] as [$l, $v]) {
        expect(exp(Calibrador::logProbabilidad(1.4, 1.1, $l, $v, -0.05)))->toEqualWithDelta($matriz->probabilidad($l, $v), 1e-9);
    }
});

it('con xG usa los goles esperados en vez de los goles', function () {
    // Siempre 1-1, pero el local genera 2.0 de xG y la visita 0.5
    $partidos = [];

    foreach (range(1, 40) as $i) {
        $partidos[] = new PartidoJugado($i * DIA, 2022, $i % 4 + 1, ($i + 1) % 4 + 1, 1, 1, 2.0, 0.5);
    }

    $goles = fuerzas($partidos, parametros());
    $xg = (new AjusteDeFuerzas)->ajustar($partidos, 1000 * DIA, parametros(), dato: 'xg');

    expect($goles->golesEsperados(1, 2)[0])->toEqualWithDelta(1.0, 0.01)
        ->and($xg->golesEsperados(1, 2)[0])->toEqualWithDelta(2.0, 0.01)
        ->and($xg->golesEsperados(1, 2)[1])->toEqualWithDelta(0.5, 0.01);
});

it('el xG no cambia la lectura oficial y solo usa partidos que lo tienen', function () {
    $sinXg = ligaBase();
    $conXg = array_map(fn (PartidoJugado $x) => new PartidoJugado($x->fecha, $x->temporada, $x->local, $x->visita,
        $x->golesLocal, $x->golesVisita, 3.0, 0.1), $sinXg);
    // Un partido sin xG: la lectura con xG no lo cuenta
    $conXg[] = jugado(500, 2, 3, 9, 0);

    $oficialSin = fuerzas($sinXg, parametros());
    $oficialCon = fuerzas(array_slice($conXg, 0, -1), parametros());
    $lecturaXg = (new AjusteDeFuerzas)->ajustar($conXg, 1000 * DIA, parametros(), dato: 'xg');

    expect($oficialCon->ataque(2))->toBe($oficialSin->ataque(2))
        ->and($lecturaXg->partidos[2])->toBe(10);
});
