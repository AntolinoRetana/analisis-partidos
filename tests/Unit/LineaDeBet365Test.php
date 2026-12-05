<?php

use App\Services\Presentacion\LineaDeBet365;
use App\Services\Presentacion\NombreDeOpcion;

// Solo en pantalla: en córners y tarjetas totales del partido Bet365 tiene la línea principal con .5 (igual que el
// modelo) y alternativos con líneas enteras (con "Exactamente" aparte)
it('da la línea principal y la de los alternativos de córners y tarjetas totales', function () {
    expect(LineaDeBet365::traducir('corners_total', 'mas_9.5'))->toBe(['principal' => '9.5', 'alternativo' => 'Más de 9',
        'rango' => '10 o más', 'texto' => '9.5 si es la línea principal; en alternativos: Más de 9'])
        ->and(LineaDeBet365::traducir('corners_total', 'menos_10.5'))->toBe(['principal' => '10.5', 'alternativo' => 'Menos de 11',
            'rango' => '10 o menos', 'texto' => '10.5 si es la línea principal; en alternativos: Menos de 11'])
        ->and(LineaDeBet365::traducir('tarjetas_total', 'menos_4.5')['texto'])->toBe('4.5 si es la línea principal; en alternativos: Menos de 5')
        ->and(LineaDeBet365::traducir('tarjetas_total', 'menos_4.5')['rango'])->toBe('4 o menos')
        ->and(LineaDeBet365::traducir('tarjetas_total', 'mas_3.5')['alternativo'])->toBe('Más de 3')
        ->and(LineaDeBet365::traducir('tarjetas_total', 'mas_3.5')['rango'])->toBe('4 o más');
});

// Por equipo Bet365 usa .5, como el modelo
it('no traduce goles, remates ni córners o tarjetas por equipo', function () {
    foreach ([['goles', 'mas_2.5'], ['remates_total', 'mas_22.5'], ['remates_a_puerta_total', 'menos_8.5'],
        ['corners_local', 'mas_4.5'], ['corners_visita', 'menos_3.5'], ['tarjetas_local', 'mas_1.5'],
        ['corners_quien_mas', 'local'], ['tarjetas_ambos', 'si'], ['corners_total', 'mas_9']] as [$mercado, $opcion]) {
        expect(LineaDeBet365::traducir($mercado, $opcion))->toBeNull("{$mercado} {$opcion}");
    }
});

it('muestra los nombres de Bet365 con la línea traducida, solo en pantalla', function () {
    $partes = fn ($m, $o) => NombreDeOpcion::partes($m, $o, 'Barcelona', 'Celta');

    expect($partes('corners_total', 'mas_9.5'))->toBe(['mercado' => 'Tiros de esquina', 'opcion' => 'Más de 9.5 (10 o más)', 'nota' => null,
        'bet365' => 'En Bet365: 9.5 si es la línea principal; en alternativos: Más de 9'])
        ->and($partes('tarjetas_total', 'menos_4.5'))->toBe(['mercado' => 'Tarjetas', 'opcion' => 'Menos de 4.5 (4 o menos)', 'nota' => null,
            'bet365' => 'En Bet365: 4.5 si es la línea principal; en alternativos: Menos de 5'])
        ->and($partes('corners_local', 'mas_4.5'))->toBe(['mercado' => 'Barcelona · Tiros de esquina', 'opcion' => 'Más de 4.5', 'nota' => null, 'bet365' => null])
        ->and($partes('corners_quien_mas', 'visita'))->toBe(['mercado' => 'Tiros de esquina · Mayor número', 'opcion' => 'Celta', 'nota' => null, 'bet365' => null])
        ->and($partes('goles', 'mas_2.5'))->toBe(['mercado' => 'Goles · Más/Menos de', 'opcion' => 'Más de 2.5', 'nota' => null, 'bet365' => null])
        ->and($partes('1x2', 'empate')['opcion'])->toBe('Empate')
        ->and(NombreDeOpcion::texto('1x2', 'local', 'Barcelona', 'Celta'))->toBe('Resultado final: Barcelona')
        ->and(NombreDeOpcion::texto('ambos_marcan', 'no', 'Barcelona', 'Celta'))->toBe('Ambos equipos anotarán: No')
        ->and(NombreDeOpcion::texto('remates_a_puerta_total', 'mas_8.5', 'Barcelona', 'Celta'))->toBe('Remates al arco: Más de 8.5')
        ->and(NombreDeOpcion::texto('marcador', '2-1', 'Barcelona', 'Celta'))->toBe('Marcador correcto: 2-1')
        ->and(NombreDeOpcion::texto('tarjetas_ambos', 'si', 'Barcelona', 'Celta'))->toBe('Ambos equipos recibirán tarjetas: Sí')
        ->and(NombreDeOpcion::texto('goleador_local', 'Lewandowski', 'Barcelona', 'Celta'))->toBe('Anotará en cualquier momento: Lewandowski');
});

it('la doble oportunidad dice cuándo se pierde', function () {
    $partes = fn ($o) => NombreDeOpcion::partes('doble_oportunidad', $o, 'Barcelona', 'Celta');

    expect([$partes('1x')['opcion'], $partes('1x')['nota']])->toBe(['Barcelona o Empate', 'Pierdes solo si gana Celta'])
        ->and([$partes('x2')['opcion'], $partes('x2')['nota']])->toBe(['Empate o Celta', 'Pierdes solo si gana Barcelona'])
        ->and([$partes('12')['opcion'], $partes('12')['nota']])->toBe(['Barcelona o Celta', 'Pierdes con empate']);
});
