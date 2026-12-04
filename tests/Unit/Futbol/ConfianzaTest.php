<?php

use App\Futbol\Confianza\EscalaDeConfianza;
use App\Futbol\Confianza\Nivel;

// Por defecto con las señales activas, para probar sus reglas (se guardan para volver a revisarlas en la Fase 4)
function escalaDePrueba(bool $senalesBajan = true): EscalaDeConfianza
{
    return new EscalaDeConfianza(['senales_bajan' => $senalesBajan] + require __DIR__.'/../../../config/confianza.php');
}

// Señales en el orden: temporada local, temporada visita, últimos local, últimos visita, H2H. Cada una [pasaron, partidos]
function senalesDePrueba(array ...$pares): array
{
    $claves = ['temporada_local', 'temporada_visita', 'ultimos_local', 'ultimos_visita', 'h2h'];

    return array_combine(array_slice($claves, 0, count($pares)),
        array_map(fn (array $p) => ['pasaron' => $p[0], 'partidos' => $p[1]], $pares));
}

it('da el nivel por probabilidad en cada límite', function () {
    $nivel = fn (float $p) => escalaDePrueba()->porProbabilidad($p);

    expect($nivel(0.75))->toBe(Nivel::Alta)
        ->and($nivel(0.7499))->toBe(Nivel::MediaAlta)
        ->and($nivel(0.65))->toBe(Nivel::MediaAlta)
        ->and($nivel(0.55))->toBe(Nivel::Media)
        ->and($nivel(0.5499))->toBe(Nivel::Baja);
});

it('lee cada señal comparada con la probabilidad del modelo', function () {
    // p = 80 %: a favor desde 75 %, en contra hasta 65 %
    $r = escalaDePrueba()->evaluar(0.80, senalesDePrueba([15, 20], [7, 10], [13, 20], [4, 4], [3, 3]));

    expect(array_map(fn (array $s) => $s[2], $r['senales']))->toBe([
        'temporada_local' => 'favor', 'temporada_visita' => 'neutral', 'ultimos_local' => 'contra',
        // 4 partidos no bastan para "últimos 5"; 3 sí bastan para el H2H
        'ultimos_visita' => null, 'h2h' => 'favor',
    ]);
});

it('sin ninguna señal con muestra suficiente no pasa de Media-alta, aunque ninguna esté en contra', function () {
    // Todas pasaron siempre, pero con muy pocos partidos
    $r = escalaDePrueba()->evaluar(0.85, senalesDePrueba([4, 4], [3, 3], [4, 4], [2, 2], [2, 2]));

    expect($r['nivel'])->toBe(Nivel::MediaAlta)
        ->and($r['motivos'])->toBe(['sin_muestra'])
        // Igual si la opción no tiene patrones
        ->and(escalaDePrueba()->evaluar(0.85, null)['nivel'])->toBe(Nivel::MediaAlta);
});

it('aplica las reglas de las señales', function () {
    $e = escalaDePrueba();
    // p = 80 %: 9 de 10 es a favor, 7 de 10 neutral, 5 de 10 en contra
    [$si, $medio, $no] = [[9, 10], [7, 10], [5, 10]];

    // Ninguna en contra: Alta (las neutrales no bajan)
    expect($e->evaluar(0.80, senalesDePrueba($medio, $medio, $medio))['nivel'])->toBe(Nivel::Alta)
        // Más de la mitad a favor: Media-alta
        ->and($e->evaluar(0.80, senalesDePrueba($si, $si, $si, $si, $no))['nivel'])->toBe(Nivel::MediaAlta)
        // Alguna en contra: Media
        ->and($e->evaluar(0.80, senalesDePrueba($si, $medio, $si, $no, $medio))['nivel'])->toBe(Nivel::Media)
        // Más en contra que a favor: Baja
        ->and($e->evaluar(0.80, senalesDePrueba($si, $no, $no, $medio, $medio))['nivel'])->toBe(Nivel::Baja)
        ->and($e->evaluar(0.80, senalesDePrueba($si, $medio, $si, $no, $medio))['motivos'])->toBe(['en_contra:ultimos_visita']);
});

it('las señales nunca suben el nivel y por debajo de 55 % es Baja', function () {
    $todas = senalesDePrueba([10, 10], [10, 10], [5, 5], [5, 5], [5, 5]);

    expect(escalaDePrueba()->evaluar(0.60, $todas))->toMatchArray(['nivel' => Nivel::Media, 'motivos' => []])
        ->and(escalaDePrueba()->evaluar(0.54, $todas))->toBe(['nivel' => Nivel::Baja, 'senales' => null, 'motivos' => []]);
});

it('aplica cada tope', function () {
    $e = escalaDePrueba();
    $bien = senalesDePrueba([10, 10], [10, 10], [5, 5], [5, 5], [5, 5]);
    $nivel = fn (string $mercado, bool $copa = false, array $faltan = [], bool $menor = false, string $opcion = 'mas_2.5') => $e->evaluar(0.90, $bien, $e->topes($mercado, $opcion, $copa, $faltan, $menor));

    // En liga, no saber las bajas no bloquea
    expect($nivel('goles', faltan: ['lesionados', 'alineaciones', 'arbitro'])['nivel'])->toBe(Nivel::Alta)
        ->and($nivel('goles', copa: true, faltan: ['alineaciones']))->toMatchArray(['nivel' => Nivel::Media, 'motivos' => ['tope:copa']])
        // Con las alineaciones, la copa ya no tiene tope
        ->and($nivel('goles', copa: true)['nivel'])->toBe(Nivel::Alta)
        ->and($nivel('goles', faltan: ['pocos_partidos']))->toMatchArray(['nivel' => Nivel::MediaAlta, 'motivos' => ['tope:pocos_partidos']])
        ->and($nivel('goles', faltan: ['liga_poco_fiable'])['nivel'])->toBe(Nivel::MediaAlta)
        ->and($nivel('goles', faltan: ['copa_sin_calibrar'])['nivel'])->toBe(Nivel::MediaAlta)
        ->and($nivel('goles', menor: true)['motivos'])->toBe(['tope:competicion'])
        ->and($nivel('corners_total')['motivos'])->toBe(['tope:corners'])
        ->and($nivel('tarjetas_ambos')['nivel'])->toBe(Nivel::Media)
        ->and($nivel('goleador_local')['motivos'])->toBe(['tope:goleador'])
        // Remates sigue las reglas normales
        ->and($nivel('remates_total')['nivel'])->toBe(Nivel::Alta);
});

// Versión 2.6.1 (Fase 4, paso 8 y precauciones de los pasos 3, 4 y 10)
it('deja subir de Media solo los lados de córners y tarjetas que cumplieron la regla', function () {
    $e = escalaDePrueba();
    $tope = fn (string $mercado, string $opcion) => array_keys($e->topes($mercado, $opcion, false, []));

    // Pueden subir
    foreach ([['corners_local', 'mas_4.5'], ['corners_visita', 'mas_3.5'], ['corners_visita', 'menos_5.5'], ['corners_quien_mas', 'local'],
        ['tarjetas_local', 'mas_0.5'], ['tarjetas_local', 'menos_2.5'], ['tarjetas_visita', 'mas_1.5'], ['tarjetas_visita', 'menos_0.5'],
        ['tarjetas_total', 'menos_4.5']] as [$mercado, $opcion]) {
        expect($tope($mercado, $opcion))->toBe([], "{$mercado} {$opcion}");
    }

    // Siguen en Media
    foreach ([['corners_total', 'mas_9.5'], ['corners_total', 'menos_10.5'], ['corners_local', 'menos_4.5'], ['corners_quien_mas', 'visita'],
        ['corners_quien_mas', 'iguales'], ['tarjetas_total', 'mas_3.5'], ['tarjetas_ambos', 'si'], ['tarjetas_ambos', 'no'],
        ['tarjetas_quien_mas', 'visita'], ['tarjetas_quien_mas', 'local']] as [$mercado, $opcion]) {
        expect($tope($mercado, $opcion))->toBe([str_starts_with($mercado, 'corners') ? 'corners' : 'tarjetas'], "{$mercado} {$opcion}");
    }

    // Precaución: ambos marcan (los dos lados) y "menos de 2.5"; las demás líneas de goles, sin tope
    expect($tope('ambos_marcan', 'si'))->toBe(['precaucion'])
        ->and($tope('ambos_marcan', 'no'))->toBe(['precaucion'])
        ->and($tope('goles', 'menos_2.5'))->toBe(['precaucion'])
        ->and($tope('goles', 'mas_2.5'))->toBe([])
        ->and($tope('goles', 'menos_3.5'))->toBe([])
        ->and($tope('goles_local', 'menos_2.5'))->toBe([])
        ->and($tope('goleador_local', 'Jugador'))->toBe(['goleador']);
});

it('el marcador exacto y el doblete no llevan nivel', function () {
    expect(EscalaDeConfianza::llevaNivel('marcador'))->toBeFalse()
        ->and(EscalaDeConfianza::llevaNivel('doblete_local'))->toBeFalse()
        ->and(EscalaDeConfianza::llevaNivel('goleador_visita'))->toBeTrue()
        ->and(EscalaDeConfianza::llevaNivel('1x2'))->toBeTrue();
});

it('con la escala en uso (versión A) las señales se leen pero no bajan el nivel', function () {
    $r = escalaDePrueba(false)->evaluar(0.80, senalesDePrueba([5, 10], [5, 10], [1, 5], [1, 5], [0, 3]));

    expect((require __DIR__.'/../../../config/confianza.php')['senales_bajan'])->toBeFalse()
        ->and($r['nivel'])->toBe(Nivel::Alta)
        ->and($r['motivos'])->toBe([])
        ->and($r['senales']['h2h'])->toBe([0, 3, 'contra'])
        // Sin muestra tampoco baja
        ->and(escalaDePrueba(false)->evaluar(0.85, null)['nivel'])->toBe(Nivel::Alta)
        // Los topes sí
        ->and(escalaDePrueba(false)->evaluar(0.85, null, ['copa' => Nivel::Media])['nivel'])->toBe(Nivel::Media);
});
