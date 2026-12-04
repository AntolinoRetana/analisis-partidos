<?php

use App\Apuestas\EstadisticasDeApuestas;
use App\Evaluacion\AvanceHaciaDineroReal;
use App\Evaluacion\PracticaAutomatica;
use App\Evaluacion\ResumenDePracticaAutomatica;
use App\Models\Bet;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\OddsReference;
use App\Models\Prediction;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// Fase 5, paso 7. Hoy es lunes 14 de diciembre; los partidos fueron el sábado 12.
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-14 12:00', 'UTC'));
    $temporada = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true])
        ->seasons()->create(['year' => 2026]);
    $equipos = collect(range(1, 8))->map(fn ($i) => Team::create(['name' => "Equipo {$i}"]));

    // [versión, [[mercado, opción, probabilidad, nivel, resultado, lo normal], ...], cuotas [[mercado, opción, cuota]]]
    $partidos = [
        ['2.6.1', [['1x2', 'local', 0.72, 'media_alta', 'acierto', 0.45], ['goles', 'mas_2.5', 0.66, 'media_alta', 'fallo', 0.5],
            ['goles', 'mas_1.5', 0.78, 'alta', 'acierto', 0.7]], [['1x2', 'local', 1.5], ['goles_2.5', 'mas', 1.9]]],
        ['2.6.1', [['1x2', 'local', 0.80, 'alta', 'fallo', 0.45], ['goles', 'menos_2.5', 0.58, 'media', 'acierto', 0.5]],
            [['1x2', 'local', 1.3], ['goles_2.5', 'menos', 2.0]]],
        ['2.6.1', [['1x2', 'visita', 0.60, 'media', 'acierto', 0.3]], [['1x2', 'visita', 2.5]]],
        // Versión de desarrollo: no cuenta
        ['2.3', [['1x2', 'local', 0.90, 'alta', 'fallo', 0.45]], [['1x2', 'local', 1.1]]],
    ];

    $this->partidos = [];
    $this->pronosticos = [];

    foreach ($partidos as $i => [$version, $opciones, $cuotas]) {
        $f = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $equipos[2 * $i]->id, 'away_team_id' => $equipos[2 * $i + 1]->id,
            'kickoff_at' => Carbon::parse('2026-12-12 15:00', 'UTC'), 'status' => 'FT', 'home_goals' => 1, 'away_goals' => 0]);
        $p = Prediction::create(['fixture_id' => $f->id, 'model_version' => $version, 'fingerprint' => 'x', 'model' => 'liga',
            'data_until' => '2026-12-11', 'expected_home' => 1.5, 'expected_away' => 1.0, 'missing' => [], 'details' => []]);
        DB::table('predictions')->where('id', $p->id)->update(['updated_at' => Carbon::parse('2026-12-11 10:00', 'UTC')]);

        foreach ($opciones as [$m, $o, $prob, $nivel, $resultado, $usual]) {
            $p->markets()->create(['market' => $m, 'selection' => $o, 'probability' => $prob, 'confidence' => $nivel, 'outcome' => $resultado, 'usual' => $usual]);
        }

        foreach ($cuotas as [$m, $o, $c]) {
            OddsReference::create(['fixture_id' => $f->id, 'bookmaker' => 'Bet365', 'market' => $m, 'selection' => $o, 'odd' => $c, 'source' => 'csv']);
        }

        $this->partidos[] = $f;
        $this->pronosticos[] = $p;
    }

    // Fantasma: local del 1 (+0.5), más de 2.5 del 1 (−1), local del 2 (−1), menos de 2.5 del 2 (+1), visita del 3 (+1.5)
    app(PracticaAutomatica::class)->registrar();

    // Apuestas del usuario: [modo, unidades, valor de la unidad, monto, estado, ganancia, [[partido, mercado, opción, prob., nivel], ...]]
    $this->yo = User::factory()->create();
    $apostar = function (string $modo, float $unidades, float $unidad, float $monto, string $estado, float $ganancia, array $selecciones) {
        $b = Bet::create(['user_id' => $this->yo->id, 'mode' => $modo, 'units' => $unidades, 'unit_value' => $unidad, 'stake' => $monto,
            'odd' => 2.0, 'status' => $estado, 'profit' => $ganancia, 'placed_at' => Carbon::parse('2026-12-11 12:00', 'UTC'),
            'settled_at' => Carbon::parse('2026-12-13 12:00', 'UTC')]);

        foreach ($selecciones as [$i, $m, $o, $prob, $nivel]) {
            $b->selections()->create(['fixture_id' => $i === null ? null : $this->partidos[$i]->id, 'prediction_id' => $prob === null ? null : $this->pronosticos[$i]->id,
                'market' => $m, 'selection' => $o, 'description' => $m === null ? 'Boca - River, gana Boca' : null, 'probability' => $prob,
                'confidence' => $nivel, 'odd' => 2.0, 'outcome' => $estado]);
        }
    };

    // Práctica: sencilla ganada (+0.5 u), fold de 2 ganado (+4 u), fold de 3 perdido (−0.5 u), sencilla anulada
    $apostar('practica', 1, 5, 5, 'ganada', 2.5, [[0, '1x2', 'local', 0.72, 'media_alta']]);
    $apostar('practica', 1, 5, 5, 'ganada', 20, [[1, 'goles', 'menos_2.5', 0.58, 'media'], [2, '1x2', 'visita', 0.60, 'media']]);
    $apostar('practica', 0.5, 5, 2.5, 'perdida', -2.5, [[0, 'goles', 'mas_2.5', 0.7, 'media_alta'], [1, '1x2', 'local', 0.7, 'alta'], [2, '1x2', 'visita', 0.7, 'media']]);
    $apostar('practica', 1, 5, 5, 'anulada', 0, [[0, 'goles', 'mas_1.5', 0.78, 'alta']]);
    // Real: dentro del sistema (+$10) y fuera, sin pronóstico (−$10)
    $apostar('real', 2, 10, 20, 'ganada', 10, [[0, '1x2', 'local', 0.72, 'media_alta']]);
    $apostar('real', 1, 10, 10, 'perdida', -10, [[null, null, null, null, null]]);
});

it('mide la práctica: total, sencillas contra folds, folds por tamaño, por mercado y nivel', function () {
    $p = app(EstadisticasDeApuestas::class)->practica($this->yo);

    // 3 apuestas (la anulada no cuenta): +0.5 + 4 − 0.5 = +4 u en 2.5 u apostadas
    expect($p['total'])->toMatchArray(['apuestas' => 3, 'ganadas' => 2, 'ganancia' => 4.0, 'apostado' => 2.5, 'pocos' => true])
        ->and($p['total']['roi'])->toEqualWithDelta(1.6, 1e-9)
        // Lo que decía el sistema: en un fold, el producto (0.58 × 0.60 y 0.7³)
        ->and($p['total']['dijo'])->toEqualWithDelta((0.72 + 0.58 * 0.60 + 0.7 ** 3) / 3, 1e-9)
        ->and($p['total']['paso'])->toEqualWithDelta(2 / 3, 1e-9)
        ->and([$p['sencillas']['apuestas'], $p['sencillas']['ganancia'], $p['folds']['apuestas'], $p['folds']['ganancia']])->toBe([1, 0.5, 2, 3.5])
        ->and(array_map(fn ($f) => $f['ganancia'], $p['por_tamano']))->toBe([2 => 4.0, 3 => -0.5])
        ->and(array_map(fn ($f) => $f['apuestas'], $p['por_tipo']))->toBe(['Ganador' => 1, 'Goles totales' => 0])
        ->and(array_map(fn ($f) => $f['apuestas'], $p['por_nivel']))->toBe(['Alta' => 0, 'Media-alta' => 1]);
});

it('compara solo tus sencillas con el fantasma en las mismas semanas', function () {
    $c = app(EstadisticasDeApuestas::class)->practica($this->yo)['contra_fantasma'];

    // Fantasma de esa semana: 5 apuestas, +1 u (ROI +20 %); tus sencillas: 1 jugada, +0.5 u (los folds van aparte)
    expect($c['semanas'])->toBe(1)
        ->and([$c['tuyas']['apuestas'], $c['tuyas']['ganancia']])->toBe([1, 0.5])
        ->and([$c['fantasma']['apuestas'], $c['fantasma']['ganancia']])->toBe([5, 1.0])
        ->and($c['diferencia'])->toEqualWithDelta(0.5 - 0.2, 1e-9)
        ->and($c['lectura'])->toBe('Todavía pocos datos para comparar');

    // En semanas sin apuestas tuyas, el fantasma no cuenta
    Fixture::query()->update(['kickoff_at' => Carbon::parse('2026-11-28 15:00', 'UTC')]);
    $apuestas = Bet::where('user_id', $this->yo->id)->where('mode', 'practica')->whereNotNull('settled_at')->with('selections.fixture')->get();
    $apuestas->each(fn (Bet $b) => $b->selections->each(fn ($s) => $s->fixture->kickoff_at = Carbon::parse('2026-12-12 15:00', 'UTC')));
    expect(app(EstadisticasDeApuestas::class)->contraElFantasma($apuestas)['fantasma']['apuestas'])->toBe(0);
});

it('da los meses, la racha perdedora y la peor caída con el mismo cálculo de los exámenes', function () {
    $e = app(EstadisticasDeApuestas::class);
    $p = $e->practica($this->yo);

    // Práctica en orden: +0.5, +4, −0.5 u. Sin ajustes, banca de 100 u (1 % por apuesta)
    expect(array_keys($p['meses']))->toBe(['2026-12'])
        ->and($p['meses']['2026-12']['apuestas'])->toBe(3)
        ->and($p['rachas'])->toMatchArray(['racha' => 1, 'rachas5' => 0, 'caida' => 0.5])
        ->and($p['rachas']['caida_pct'])->toEqualWithDelta(0.5 / 104.5, 1e-9);

    // Con 2 % por apuesta, la banca es de 50 unidades
    $this->yo->betSettings()->create(['valid_from' => '2026-12-01', 'bankroll' => 500, 'stake_percent' => 2]);
    expect($e->practica($this->yo)['rachas']['caida_pct'])->toEqualWithDelta(0.5 / 54.5, 1e-9);

    // Real sin banca real: la caída en dinero, sin %
    expect($e->real($this->yo)['rachas'])->toMatchArray(['racha' => 1, 'caida' => 10.0, 'caida_pct' => null]);

    // Fantasma en orden de partido y mercado: +0.5, −1, −1, +1, +1.5 → 2 perdidas seguidas y caída de 2 u
    $f = app(ResumenDePracticaAutomatica::class)->resumen();
    expect($f['rachas'])->toMatchArray(['racha' => 2, 'rachas5' => 0, 'caida' => 2.0])
        ->and($f['meses']['2026-12']['ganancia'])->toBe(1.0)
        ->and(ResumenDePracticaAutomatica::nombreDelMes('2026-12'))->toBe('diciembre de 2026');
});

it('separa el registro real dentro y fuera del sistema', function () {
    $r = app(EstadisticasDeApuestas::class)->real($this->yo);

    expect([$r['total']['apuestas'], $r['total']['ganancia'], $r['total']['apostado']])->toBe([2, 0.0, 30.0])
        ->and([$r['dentro']['apuestas'], $r['dentro']['ganancia'], $r['fuera']['apuestas'], $r['fuera']['ganancia']])->toBe([1, 10.0, 1, -10.0])
        // Sin pronóstico no hay "dijo"
        ->and([$r['fuera']['dijo'], $r['dentro']['dijo']])->toBe([null, 0.72]);
});

it('mide el avance hacia dinero_real con Alta y Media-alta, en vivo desde la 2.6.1', function () {
    $avance = app(AvanceHaciaDineroReal::class)->avance(now());
    $estados = fn (array $tipo) => array_map(fn ($c) => $c['estado'], $tipo['condiciones']);

    // Ganador: local del 1 (Media-alta, +0.5) y local del 2 (Alta, −1); la visita del 3 es Media y la 2.3 no cuenta
    expect($avance['ganador']['apuestas'])->toBe(2)
        ->and($avance['goles']['apuestas'])->toBe(1)
        // Con menos de 200 apuestas, nada se da por cumplido
        ->and($estados($avance['ganador']))->toBe(['normal' => 'faltan', 'calibrado' => 'faltan', 'ganancia' => 'faltan', 'apuestas' => 'faltan'])
        ->and($avance['ganador']['condiciones']['apuestas']['texto'])->toBe('2 de 200')
        // Brier: (0.28² + 0.8²) / 2 contra (0.55² + 0.45²) / 2. Calibración: dijo 76 %, pasó 50 %
        ->and($avance['ganador']['condiciones']['normal']['texto'])->toBe('Brier 0.3592 contra 0.2525 de lo normal (2 opciones)')
        ->and($avance['ganador']['condiciones']['calibrado']['texto'])->toBe('Dijo 76.0 %, pasó 50.0 % (-26.0 puntos, 2 opciones)')
        ->and($avance['ganador']['condiciones']['ganancia']['texto'])->toBe('-0.50 u')
        // Goles: todas las líneas para lo normal y la calibración (más de 1.5 y más de 2.5)
        ->and($avance['goles']['condiciones']['calibrado']['texto'])->toContain('2 opciones');

    // Con suficientes apuestas, cada condición da ✓ o ✗
    config(['examenes.reglas.dinero_real.apuestas_minimas' => 2]);
    $avance = app(AvanceHaciaDineroReal::class)->avance(now());
    expect($estados($avance['ganador']))->toBe(['normal' => 'no', 'calibrado' => 'no', 'ganancia' => 'no', 'apuestas' => 'si'])
        ->and($avance['ganador']['cumple'])->toBeFalse()
        ->and($estados($avance['goles'])['apuestas'])->toBe('faltan');
});

it('muestra la página de estadísticas, con lo de cada usuario por separado', function () {
    $this->actingAs($this->yo)->get(route('apuestas.estadisticas'))->assertOk()
        ->assertSeeText('La decisión se toma en junio de 2027. Revisión de mitad de temporada: fines de enero de 2027.')
        ->assertSeeText('Avance hacia dinero real')
        ->assertSeeText('2 de 200')
        ->assertSeeText('faltan datos')
        ->assertSeeText('Apostador fantasma (el sistema solo)')
        ->assertSeeText('Tus elecciones contra el fantasma')
        ->assertSeeText('Todavía pocos datos para comparar')
        ->assertSeeText('+4.00 u')
        ->assertSeeText('El sistema decía')
        ->assertSeeText('Folds de 3')
        ->assertSeeText('No cuenta para decidir si el sistema sirve')
        ->assertSeeText('Fuera del sistema (alguna Baja o sin pronóstico)')
        ->assertSeeText('Todavía pocos datos para concluir (3 de 200 apuestas)')
        ->assertSeeText('Diciembre de 2026: 3 apuestas · +4.00 u')
        ->assertSeeText('Racha perdedora más larga: 2 apuestas seguidas')
        ->assertSeeText('En los exámenes, una racha de 6 a 9 perdidas seguidas fue normal')
        ->assertSeeText('Los folds van aparte')
        ->assertDontSeeText('Por ahora cumple');

    // Otro usuario ve el fantasma y el avance, pero no mis apuestas
    $this->actingAs(User::factory()->create())->get(route('apuestas.estadisticas'))->assertOk()
        ->assertSeeText('2 de 200')
        ->assertDontSeeText('+4.00 u')
        ->assertDontSeeText('Folds de 3');
});
