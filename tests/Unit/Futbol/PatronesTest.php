<?php

use App\Futbol\Patrones\DetectorDePatrones;
use App\Futbol\Patrones\Eventos;
use App\Futbol\Patrones\LoNormal;
use App\Futbol\Patrones\MuestraDePatrones;
use App\Futbol\Patrones\PartidoDelEquipo;

const PATRONES_CONFIG = ['ventanas' => [5, 10, 20], 'h2h' => 10, 'racha' => ['minimo' => 0.8, 'partidos' => 5], 'mostrar' => 8, 'ultimos' => 5];
const PATRONES_LINEAS = ['corners' => ['total' => [9.5], 'equipo' => [4.5]]];

// Lista de partidos del más reciente al más antiguo: [casa, goles propios, goles rival, córners propios, córners rival]
function historiaDePrueba(array $partidos, int $desde = 1_700_000_000): array
{
    return array_map(fn (int $i) => new PartidoDelEquipo($desde - $i * 86400, ...array_slice($partidos[$i], 0, 3),
        estadisticas: isset($partidos[$i][3]) ? ['corners' => [$partidos[$i][3], $partidos[$i][4]]] : []), array_keys($partidos));
}

function detectorDePrueba(array $local, array $visita = [], array $h2h = [], ?int $inicioLocal = null, ?int $inicioVisita = null): DetectorDePatrones
{
    return new DetectorDePatrones(new MuestraDePatrones(historiaDePrueba($local), historiaDePrueba($visita), historiaDePrueba($h2h), $inicioLocal, $inicioVisita), PATRONES_CONFIG, PATRONES_LINEAS);
}

it('cuenta los últimos N separando casa y fuera', function () {
    // 3 en casa (2 ganados) y 3 fuera (ninguno ganado)
    $d = detectorDePrueba([[true, 2, 0], [false, 0, 1], [true, 1, 0], [false, 1, 1], [true, 0, 2], [false, 0, 3]]);

    expect($d->frecuencia('gana', 'local', 'casa'))->toBe(['pasaron' => 2, 'partidos' => 3])
        ->and($d->frecuencia('gana', 'local', 'fuera'))->toBe(['pasaron' => 0, 'partidos' => 3])
        ->and($d->frecuencia('gana', 'local', 'todos', 2))->toBe(['pasaron' => 1, 'partidos' => 2])
        ->and($d->frecuencia('no_existe', 'local', 'todos'))->toBeNull();
});

it('lee una opción de mercado desde cada equipo', function () {
    expect(Eventos::deMercado('1x2', 'local', true))->toBe('gana')
        ->and(Eventos::deMercado('1x2', 'local', false))->toBe('pierde')
        ->and(Eventos::deMercado('doble_oportunidad', 'x2', false))->toBe('no_pierde')
        ->and(Eventos::deMercado('goles_local', 'marca', false))->toBe('recibe')
        ->and(Eventos::deMercado('goles_visita', 'mas_1.5', true))->toBe('recibe_mas_1.5')
        // Las opciones contrarias
        ->and(Eventos::deMercado('goles_local', 'no_marca', false))->toBe('cero')
        ->and(Eventos::deMercado('goles_visita', 'no_marca', true))->toBe('cero')
        ->and(Eventos::deMercado('goles_visita', 'no_marca', false))->toBe('no_marca')
        ->and(Eventos::deMercado('goles_local', 'menos_1.5', false))->toBe('recibe_menos_1.5')
        ->and(Eventos::deMercado('tarjetas_ambos', 'no', true))->toBe('tarjetas_no_ambos')
        ->and(Eventos::deMercado('goles', 'menos_2.5', false))->toBe('total_menos_2.5')
        ->and(Eventos::deMercado('corners_local', 'mas_4.5', false))->toBe('corners_rival_mas_4.5')
        ->and(Eventos::deMercado('corners_quien_mas', 'visita', true))->toBe('corners_menos_que_rival')
        ->and(Eventos::deMercado('remates_a_puerta_total', 'mas_7.5', true))->toBe('remates_a_puerta_total_mas_7.5')
        ->and(Eventos::deMercado('marcador', '1-0', true))->toBeNull();
});

it('arma las señales: "gana el local" es "perdió" en la historia del visitante', function () {
    // La temporada empezó antes del tercer partido de cada lista
    $inicio = 1_700_000_000 - 2 * 86400 - 3600;
    // Local: ganó sus 2 partidos en casa de esta temporada; los anteriores (temporada pasada) los perdió
    $local = [[true, 2, 0], [false, 0, 0], [true, 1, 0], [true, 0, 1], [true, 0, 4], [true, 0, 4]];
    // Visitante: perdió 2 de sus 3 partidos fuera de esta temporada (el otro, empate)
    $visita = [[false, 0, 1], [false, 2, 2], [false, 1, 2], [false, 0, 5]];
    // H2H visto desde el local: ganó 1 de 3
    $h2h = [[true, 1, 0], [false, 0, 0], [true, 0, 2]];

    $s = detectorDePrueba($local, $visita, $h2h, $inicio, $inicio)->senales('1x2', 'local');

    expect($s['temporada_local'])->toBe(['pasaron' => 2, 'partidos' => 2])
        ->and($s['temporada_visita'])->toBe(['pasaron' => 2, 'partidos' => 3])
        ->and($s['ultimos_local'])->toBe(['pasaron' => 2, 'partidos' => 5])
        ->and($s['ultimos_visita'])->toBe(['pasaron' => 3, 'partidos' => 4])
        ->and($s['h2h'])->toBe(['pasaron' => 1, 'partidos' => 3])
        ->and(detectorDePrueba($local)->senales('marcador', '1-0'))->toBeNull();
});

it('sin inicio de temporada, la señal de temporada queda vacía', function () {
    expect(detectorDePrueba([[true, 1, 0]])->senales('1x2', 'local')['temporada_local'])->toBe(['pasaron' => 0, 'partidos' => 0]);
});

it('salta los partidos sin el dato y sigue contando hasta llenar la ventana', function () {
    // El segundo partido no tiene córners
    $d = detectorDePrueba([[true, 1, 0, 6, 3], [true, 1, 0], [true, 1, 0, 2, 3], [true, 1, 0, 5, 5]]);

    expect($d->frecuencia('corners_propios_mas_4.5', 'local', 'todos', 2))->toBe(['pasaron' => 1, 'partidos' => 2])
        ->and($d->frecuencia('corners_total_mas_9.5', 'local', 'todos'))->toBe(['pasaron' => 1, 'partidos' => 3]);
});

it('lista rachas fuertes y de cada familia deja solo la más exigente', function () {
    // Marcó en los 6 (y 2 o más en 5 de 6): queda "marcó 2 o más", no "marcó".
    // Más de 2.5 goles en 5 de 6: queda esa línea, no la de 1.5.
    $d = detectorDePrueba([[true, 2, 1], [true, 3, 1], [true, 2, 2], [true, 2, 0], [true, 1, 2], [true, 4, 2]]);
    $rachas = $d->rachas();
    $eventos = array_column(array_filter($rachas, fn ($r) => $r['sujeto'] === 'local'), 'evento');

    expect($eventos)->toContain('marca_mas_1.5')
        ->not->toContain('marca')
        ->and($eventos)->toContain('total_mas_2.5')
        ->not->toContain('total_mas_1.5')
        ->and(collect($rachas)->firstWhere('evento', 'marca_mas_1.5'))
        ->toMatchArray(['condicion' => 'casa', 'pasaron' => 5, 'partidos' => 6]);
});

it('no da racha con menos de 5 partidos ni por debajo del 80 %', function () {
    $pocos = detectorDePrueba([[true, 1, 0], [true, 1, 0], [true, 1, 0], [true, 1, 0]]);
    $flojo = detectorDePrueba([[true, 1, 0], [true, 1, 0], [true, 0, 0], [true, 1, 0], [true, 0, 1]]);

    expect($pocos->rachas())->toBe([])
        ->and(array_column($flojo->rachas(), 'evento'))->not->toContain('marca')
        ->and(array_column($flojo->rachas(), 'evento'))->not->toContain('gana');
});

it('guarda la muestra y la recupera igual', function () {
    $m = new MuestraDePatrones(historiaDePrueba([[true, 1, 0, 5, 4], [false, 0, 2]]), historiaDePrueba([[false, 3, 3]]), [], 123, null);
    $copia = MuestraDePatrones::desdeArreglo(json_decode(json_encode($m->aArreglo()), true));

    expect($copia)->toEqual($m);
});

it('compara las rachas con lo esperado y deja solo las que lo superan por 15 puntos', function () {
    // Marcó en los 6 en casa y 2 o más en 5 de 6
    $d = detectorDePrueba([[true, 2, 1], [true, 3, 1], [true, 2, 2], [true, 2, 0], [true, 1, 2], [true, 4, 2]]);
    $esperado = ['marca' => 0.90, 'marca_mas_1.5' => 0.50];

    $rachas = $d->rachasSobre(fn (array $r) => $r['sujeto'] === 'local' ? ($esperado[$r['evento']] ?? null) : null, 0.15, 8);

    // "Marcó" (100 % contra 90 %) no llega; "2 o más" (5 de 6 contra 50 %) sí. Sin referencia, no se muestra.
    expect(array_column($rachas, 'evento'))->toBe(['marca_mas_1.5'])
        ->and($rachas[0]['sobre'])->toEqualWithDelta(5 / 6 - 0.5, 1e-9)
        ->and($rachas[0]['referencia'])->toBe(0.50);
});

it('calcula lo normal en la liga desde el local y desde el visitante', function () {
    // 4 partidos vistos desde el local: el local ganó 3
    $partidos = historiaDePrueba([[true, 2, 0], [true, 1, 0], [true, 0, 1], [true, 3, 1]]);
    $normal = LoNormal::calcular($partidos, Eventos::catalogo(PATRONES_LINEAS), 4);

    expect($normal['partidos'])->toBe(4)
        ->and($normal['local']['gana'])->toBe(0.75)
        ->and($normal['visita']['gana'])->toBe(0.25)
        ->and($normal['local']['total_mas_2.5'])->toBe(0.25)
        // Sin córners en estos partidos: no se calcula
        ->and($normal['local'])->not->toHaveKey('corners_total_mas_9.5')
        // Con un mínimo mayor que los partidos, nada
        ->and(LoNormal::calcular($partidos, Eventos::catalogo(PATRONES_LINEAS), 5)['local'])->toBe([]);
});
