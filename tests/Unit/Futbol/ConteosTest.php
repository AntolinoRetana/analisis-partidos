<?php

use App\Futbol\Conteos\BinomialNegativa;
use App\Futbol\Conteos\FactorDeArbitro;
use App\Futbol\Conteos\MercadosDeConteo;
use App\Futbol\Fuerza\AjusteDeFuerzas;
use App\Futbol\Fuerza\Parametros;
use App\Futbol\Fuerza\PartidoJugado;
use App\Futbol\Goles\Poisson;

function momentos(array $dist): array
{
    $media = $var = 0.0;

    foreach ($dist as $k => $p) {
        $media += $k * $p;
    }

    foreach ($dist as $k => $p) {
        $var += ($k - $media) ** 2 * $p;
    }

    return [array_sum($dist), $media, $var];
}

it('la binomial negativa tiene la media y la variación esperadas', function () {
    // media 5, dispersión 10: varianza = 5 + 25/10 = 7.5
    [$suma, $media, $var] = momentos(BinomialNegativa::distribucion(5.0, 10.0));

    expect($suma)->toEqualWithDelta(1.0, 1e-10)
        ->and($media)->toEqualWithDelta(5.0, 1e-8)
        ->and($var)->toEqualWithDelta(7.5, 1e-6);
});

it('sin dispersión es Poisson puro', function () {
    $nb = BinomialNegativa::distribucion(4.2, null);

    foreach ([0, 3, 7] as $k) {
        expect($nb[$k])->toEqualWithDelta(Poisson::probabilidad(4.2, $k), 1e-12);
    }
});

it('el logaritmo coincide con la distribución', function (?float $d) {
    $dist = BinomialNegativa::distribucion(4.7, $d);

    foreach ([0, 1, 4, 12] as $k) {
        expect(exp(BinomialNegativa::logProbabilidad(4.7, $d, $k)))->toEqualWithDelta($dist[$k], 1e-12);
    }
})->with([[3.0], [10.5], [null]]);

it('el total de dos Poisson independientes es Poisson de la suma', function () {
    $m = new MercadosDeConteo(5.4, 3.9, null);
    $total = array_sum(array_slice(Poisson::distribucion(9.3), 0, 10));

    expect($m->totalMasDe(9.5))->toEqualWithDelta(1 - $total, 1e-10)
        ->and(array_sum($m->quienMas()))->toEqualWithDelta(1.0, 1e-10)
        ->and($m->ambosAlMenosUno())->toEqualWithDelta((1 - exp(-5.4)) * (1 - exp(-3.9)), 1e-12);
});

it('más variación reparte la probabilidad hacia los extremos', function () {
    $poisson = new MercadosDeConteo(5.0, 5.0, null);
    $variable = new MercadosDeConteo(5.0, 5.0, 3.0);

    expect($variable->totalMasDe(14.5))->toBeGreaterThan($poisson->totalMasDe(14.5))
        ->and(1 - $variable->totalMasDe(5.5))->toBeGreaterThan(1 - $poisson->totalMasDe(5.5));
});

it('rechaza líneas sin .5 y medias imposibles', function () {
    expect(fn () => (new MercadosDeConteo(5.0, 4.0, 10.0))->totalMasDe(9.0))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new MercadosDeConteo(0.0, 4.0, 10.0))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new MercadosDeConteo(5.0, 4.0, -1.0))->toThrow(InvalidArgumentException::class);
});

function conTarjetas(int $dia, int $local, int $visita, int $tl, int $tv, ?string $arbitro): PartidoJugado
{
    return new PartidoJugado($dia * 86400, 2023, $local, $visita, 1, 1, estadisticas: ['tarjetas' => [$tl, $tv]], arbitro: $arbitro);
}

it('el árbitro que saca más tarjetas sube el factor, acercado a la media', function () {
    // Promedio general 4 por partido; el estricto saca 8
    $partidos = [];

    foreach (range(1, 20) as $i) {
        $partidos[] = conTarjetas($i, 1, 2, 1, 1, 'Normal');
        $partidos[] = conTarjetas($i, 3, 4, 2, 2, 'Otro');
    }

    foreach (range(21, 30) as $i) {
        $partidos[] = conTarjetas($i, 1, 2, 4, 4, 'Estricto');
    }

    $poco = FactorDeArbitro::calcular($partidos, 'estricto', 1000 * 86400, 1.0);
    $mucho = FactorDeArbitro::calcular($partidos, 'Estricto', 1000 * 86400, 50.0);

    expect($poco['partidos'])->toBe(10)
        ->and($poco['factor'])->toBeGreaterThan($mucho['factor'])
        ->and($mucho['factor'])->toBeGreaterThan(1.0)
        ->and(FactorDeArbitro::calcular($partidos, 'Nuevo', 1000 * 86400, 10.0))->toBe(['factor' => 1.0, 'partidos' => 0])
        // Partidos posteriores al corte no cuentan
        ->and(FactorDeArbitro::calcular($partidos, 'Estricto', 21 * 86400, 1.0)['partidos'])->toBe(0);
});

it('ajusta fuerzas de cualquier conteo', function () {
    // El local siempre saca 6 córners y la visita 3; los goles no importan
    $partidos = [];

    foreach (range(1, 40) as $i) {
        $partidos[] = new PartidoJugado($i * 86400, 2023, $i % 4 + 1, ($i + 1) % 4 + 1, 0, 0, estadisticas: ['corners' => [6, 3]]);
    }

    $p = new Parametros(vidaMedia: 10000, refuerzo: 1.0, recientes: 5, acercar: 1.0, ascendido: 0.0, rho: 0.0);
    [$l, $v] = (new AjusteDeFuerzas)->ajustar($partidos, 1000 * 86400, $p, dato: 'corners')->golesEsperados(1, 2);

    expect($l)->toEqualWithDelta(6.0, 0.01)->and($v)->toEqualWithDelta(3.0, 0.01);
});
