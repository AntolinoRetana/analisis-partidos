<?php

use App\Futbol\Fuerza\PartidoJugado;
use App\Futbol\Tabla\TablaDePosiciones;

function resultado(int $dia, int $local, int $visita, int $gl, int $gv): PartidoJugado
{
    return new PartidoJugado($dia * 86400, 2023, $local, $visita, $gl, $gv);
}

function tabla(array $partidos, array $reglas = [], array $sanciones = [], array $equipos = [1, 2, 3, 4]): array
{
    return (new TablaDePosiciones)->calcular($partidos, $equipos, $reglas + ['desempate' => 'diferencia'], $sanciones);
}

function orden(array $filas): array
{
    return array_column($filas, 'equipo');
}

it('suma puntos, goles y forma', function () {
    $filas = tabla([resultado(1, 1, 2, 2, 0), resultado(2, 2, 1, 1, 1), resultado(3, 3, 1, 0, 1)]);
    $uno = $filas[0];

    expect($uno['equipo'])->toBe(1)
        ->and([$uno['pj'], $uno['g'], $uno['e'], $uno['p'], $uno['gf'], $uno['gc'], $uno['dg'], $uno['pts']])->toBe([3, 2, 1, 0, 4, 1, 3, 7])
        ->and($uno['forma'])->toBe('GEG')
        // El 4 no jugó, pero aparece en la tabla
        ->and(orden($filas))->toContain(4);
});

it('desempata por diferencia de goles en la Premier', function () {
    // 2 y 3 con 3 puntos: el 2 ganó al 3, pero el 3 tiene mejor diferencia
    $filas = tabla([resultado(1, 2, 3, 1, 0), resultado(2, 3, 4, 5, 0), resultado(3, 2, 1, 0, 3), resultado(4, 4, 3, 1, 0)]);

    expect(array_search(3, orden($filas)))->toBeLessThan(array_search(2, orden($filas)));
});

it('en LaLiga desempata por enfrentamiento directo solo con ida y vuelta jugadas', function () {
    $laliga = ['desempate' => 'enfrentamientos'];
    // 2 y 3 terminan con 6 puntos. El 2 le ganó los dos partidos al 3, pero el 3 tiene mejor diferencia de goles.
    $resto = [resultado(3, 3, 4, 6, 0), resultado(4, 3, 1, 6, 0), resultado(5, 1, 2, 1, 0), resultado(6, 4, 2, 1, 0)];
    $completo = tabla([resultado(1, 2, 3, 1, 0), resultado(2, 3, 2, 0, 1), ...$resto], $laliga);
    // Solo la ida entre ellos (y un triunfo más del 2 para seguir empatados): manda la diferencia de goles
    $soloIda = tabla([resultado(1, 2, 3, 1, 0), resultado(2, 2, 1, 1, 0), ...$resto], $laliga);

    foreach ([$completo, $soloIda] as $filas) {
        $puntos = array_column($filas, 'pts', 'equipo');
        expect($puntos[2])->toBe($puntos[3]);
    }

    expect(array_search(2, orden($completo)))->toBeLessThan(array_search(3, orden($completo)))
        ->and(array_search(3, orden($soloIda)))->toBeLessThan(array_search(2, orden($soloIda)));
});

it('resta los puntos de una sanción', function () {
    $filas = tabla([resultado(1, 1, 2, 1, 0)], sanciones: [1 => -4]);

    expect(array_column($filas, 'pts', 'equipo')[1])->toBe(-1);
});

it('marca zonas, márgenes y lo ya decidido', function () {
    // 4 equipos, todos jugaron todo: el 1 campeón, el 4 descendido
    $partidos = [];
    $dia = 0;

    foreach ([1, 2, 3, 4] as $l) {
        foreach ([1, 2, 3, 4] as $v) {
            if ($l !== $v) {
                $partidos[] = resultado(++$dia, $l, $v, ...($l < $v ? [2, 0] : [0, 1]));
            }
        }
    }

    $filas = tabla($partidos, ['titulo' => 1, 'champions' => 2, 'descenso' => 1]);
    $por = array_column($filas, null, 'equipo');

    expect($por[1]['zona'])->toBe('título')
        ->and($por[1]['decidido'])->toContain('título asegurado')
        ->and($por[2]['decidido'])->toContain('Champions asegurada')
        ->and($por[4]['zona'])->toBe('descenso')
        ->and($por[4]['decidido'])->toContain('descendido')
        ->and($por[2]['distancias']['champions'])->toBe($por[2]['pts'] - $por[3]['pts'])
        ->and($por[3]['distancias']['champions'])->toBe($por[3]['pts'] - $por[2]['pts']);
});

it('no decide nada al inicio de la temporada', function () {
    $filas = tabla([resultado(1, 1, 2, 5, 0)], ['titulo' => 1, 'champions' => 2, 'descenso' => 1]);

    expect(array_merge(...array_column($filas, 'decidido')))->toBe([]);
});
