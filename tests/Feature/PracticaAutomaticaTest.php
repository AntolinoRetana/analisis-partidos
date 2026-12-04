<?php

use App\Evaluacion\PracticaAutomatica;
use App\Evaluacion\ResumenDePracticaAutomatica;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\OddsReference;
use App\Models\Prediction;
use App\Models\Team;
use App\Models\User;
use App\Services\Presentacion\CuotasDeReferencia;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

// Fase 5, paso 6: práctica automática. Hoy es lunes 7 de diciembre; los partidos fueron el domingo 6.
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-07 12:00', 'UTC'));
    $liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $temporada = $liga->seasons()->create(['year' => 2026]);
    $equipos = collect(range(1, 12))->map(fn ($i) => Team::create(['name' => "Equipo {$i}"]));
    $n = 0;

    // Un partido con sus pronósticos: [versión, guardado, [[mercado, opción, probabilidad, nivel, resultado], ...]]
    $this->partido = function (string $inicio, array $pronosticos, string $estado = 'FT') use ($temporada, $equipos, &$n) {
        $f = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $equipos[$n++]->id, 'away_team_id' => $equipos[$n++]->id,
            'kickoff_at' => Carbon::parse($inicio, 'UTC'), 'status' => $estado]);

        foreach ($pronosticos as [$version, $guardado, $opciones]) {
            $p = Prediction::create(['fixture_id' => $f->id, 'model_version' => $version, 'fingerprint' => 'x', 'model' => 'liga',
                'data_until' => '2026-12-01', 'expected_home' => 1.5, 'expected_away' => 1.1, 'missing' => [], 'details' => []]);
            DB::table('predictions')->where('id', $p->id)->update(['updated_at' => Carbon::parse($guardado, 'UTC')]);

            foreach ($opciones as [$m, $o, $prob, $nivel, $resultado]) {
                $p->markets()->create(['market' => $m, 'selection' => $o, 'probability' => $prob, 'confidence' => $nivel, 'outcome' => $resultado, 'usual' => 0.45]);
            }
        }

        return $f;
    };
    $cuota = fn (Fixture $f, string $m, string $o, float $c, string $momento = 'antes') => OddsReference::create(
        ['fixture_id' => $f->id, 'bookmaker' => 'Bet365', 'market' => $m, 'selection' => $o, 'odd' => $c, 'source' => 'csv', 'moment' => $momento]);

    // 1. Varias versiones guardadas antes del inicio: vale la última de la 2.6.1 en adelante. La 2.6 es anterior y la
    // 2.3 es de desarrollo (aunque se guardó después)
    $this->uno = ($this->partido)('2026-12-06 15:00', [
        ['2.6', '2026-12-03 10:00', [['1x2', 'visita', 0.70, 'media_alta', 'fallo']]],
        ['2.3', '2026-12-05 12:00', [['1x2', 'visita', 0.71, 'media_alta', 'fallo']]],
        ['2.6.1', '2026-12-05 10:00', [
            ['1x2', 'local', 0.62, 'media', 'acierto'],
            ['1x2', 'empate', 0.22, 'baja', 'fallo'],
            ['goles', 'mas_2.5', 0.58, 'media', 'fallo'],
            ['goles', 'menos_2.5', 0.42, 'baja', 'acierto'],
            ['goles', 'mas_1.5', 0.80, 'alta', 'acierto'],
            ['corners_local', 'mas_4.5', 0.70, 'media_alta', 'acierto'],
        ]],
    ]);
    $cuota($this->uno, '1x2', 'local', 1.80);
    $cuota($this->uno, '1x2', 'local', 1.70, 'cierre');
    $cuota($this->uno, 'goles_2.5', 'mas', 1.95, 'cierre');
    // Una cuota enorme en una opción Baja no hace que se apueste
    $cuota($this->uno, '1x2', 'empate', 50.0);

    // 2. La 2.10 se tocó después del inicio: no se mira; vale la 2.6.1. Sin cuota.
    $this->dos = ($this->partido)('2026-12-06 18:00', [
        ['2.6.1', '2026-12-05 09:00', [['1x2', 'local', 0.78, 'alta', 'acierto']]],
        ['2.10', '2026-12-06 19:00', [['1x2', 'visita', 0.80, 'alta', 'fallo']]],
    ]);

    // 3. Anulado: devuelve la unidad
    $this->tres = ($this->partido)('2026-12-06 20:00', [['2.6.1', '2026-12-05 09:00', [['1x2', 'local', 0.68, 'media_alta', 'anulada']]]], 'CANC');
    $cuota($this->tres, '1x2', 'local', 2.0);

    // 4. Aún sin marcar, 5. antes de esta temporada y 6. por jugar: no entran
    ($this->partido)('2026-12-06 22:00', [['2.6.1', '2026-12-05 09:00', [['1x2', 'local', 0.66, 'media_alta', null]]]]);
    ($this->partido)('2026-05-10 15:00', [['2.6', '2026-05-09 09:00', [['1x2', 'local', 0.80, 'alta', 'acierto']]]]);
    ($this->partido)('2026-12-08 15:00', [['2.6.1', '2026-12-07 09:00', [['1x2', 'local', 0.80, 'alta', null]]]], 'NS');
});

$elegidas = fn () => DB::table('practica_automatica')->orderBy('fixture_id')->orderBy('market')->get()
    ->map(fn ($r) => [$r->fixture_id, $r->market, $r->selection, $r->model_version, $r->outcome,
        $r->odd === null ? null : (float) $r->odd, $r->odd_moment, $r->profit === null ? null : (float) $r->profit])->all();

it('apuesta 1 unidad a cada opción Media o más del último pronóstico antes del inicio', function () use ($elegidas) {
    expect(app(PracticaAutomatica::class)->registrar())->toBe(['opciones' => 4, 'nuevas' => 4, 'sin_cuota' => 1])
        ->and($elegidas())->toBe([
            // La de antes del partido; si falta, la de cierre (anotada)
            [$this->uno->id, '1x2', 'local', '2.6.1', 'acierto', 1.8, 'antes', 0.8],
            [$this->uno->id, 'goles', 'mas_2.5', '2.6.1', 'fallo', 1.95, 'cierre', -1.0],
            [$this->dos->id, '1x2', 'local', '2.6.1', 'acierto', null, null, null],
            [$this->tres->id, '1x2', 'local', '2.6.1', 'anulada', 2.0, 'antes', 0.0],
        ]);
});

it('no duplica nada si corre dos veces', function () use ($elegidas) {
    $practica = app(PracticaAutomatica::class);
    $practica->registrar();
    $antes = $elegidas();

    expect($practica->registrar())->toBe(['opciones' => 4, 'nuevas' => 0, 'sin_cuota' => 1])
        ->and($elegidas())->toBe($antes);
});

it('la cuota nunca decide qué se apuesta', function () {
    $practica = app(PracticaAutomatica::class);
    $conCuotas = $practica->elegir(now());

    // Sin ninguna cuota (o con otras) se eligen exactamente las mismas opciones
    OddsReference::query()->delete();
    expect($practica->elegir(now()))->toBe($conCuotas)
        ->and(collect($conCuotas)->pluck('selection')->all())->not->toContain('empate');

    // La clase elige antes de leer cuotas: elegir() no toca odds_reference
    $codigo = file_get_contents(app_path('Evaluacion/PracticaAutomatica.php'));
    preg_match('/public function elegir\(.*?\n    }\n/s', $codigo, $m);
    expect($m[0])->not->toMatch('/OddsReference|odds_reference|cuota|\bodds?\b/i');
});

it('resume por mercado y por nivel, y avisa que hay pocos datos', function () {
    expect(Artisan::call('practica:automatica'))->toBe(0)
        ->and(Artisan::output())->toContain('Práctica automática: 4 opciones (4 nuevas), 1 sin cuota.')
        // 2 apuestas en un partido: 1 acierto (+0.80) y 1 fallo (−1); la anulada y la sin cuota no cuentan
        ->toMatch('/Total +\| 2 +\| 1 \(50\.0 %\) +\| -0\.20 u +\| -10\.0 % +\| Todavía pocos datos para concluir \(2 de 200 apuestas\)/')
        ->toMatch('/Ganador \(1X2\) +\| 1 +\| 1 \(100\.0 %\) +\| \+0\.80 u/')
        ->toMatch('/Nivel Alta +\| 0 .* Sin apuestas todavía/')
        ->toContain('Sin cuota (no cuentan): 1. Con la cuota de cierre (faltaba la de antes): 1.');

    // Solo ver: no registra nada nuevo
    DB::table('practica_automatica')->delete();
    expect(Artisan::call('practica:automatica', ['--ver' => true]))->toBe(0)
        ->and(Artisan::output())->toMatch('/Total +\| 0 .* Sin apuestas todavía/')
        ->and(DB::table('practica_automatica')->count())->toBe(0);
});

it('con suficientes apuestas dice si gana, pierde o no se distingue de cero', function () {
    $f = ['apuestas' => 300, 'pocos' => false, 'roi' => -0.05, 'margen' => 0.04];
    expect(ResumenDePracticaAutomatica::lectura($f, 200))->toBe('Pierde, con margen')
        ->and(ResumenDePracticaAutomatica::lectura(['roi' => 0.05] + $f, 200))->toBe('Gana, con margen')
        ->and(ResumenDePracticaAutomatica::lectura(['roi' => 0.01] + $f, 200))->toBe('No se distingue de cero');
});

it('muestra la página a cualquier usuario', function () {
    app(PracticaAutomatica::class)->registrar();

    $this->actingAs(User::factory()->create())->get(route('apuestas.automatica'))->assertOk()
        ->assertSeeText('Práctica automática')
        ->assertSeeText('2 apuestas · 1 acierto (50.0 %)')
        ->assertSeeText('ROI −10.0 %')
        ->assertSeeText('−0.20 u')
        ->assertSeeText('Todavía pocos datos para concluir (2 de 200 apuestas)')
        ->assertSeeText('Sin cuota: 1');
});

it('el reporte muestra la cuota de antes del partido y, si falta, la de cierre', function () {
    expect(collect(app(CuotasDeReferencia::class)->de($this->uno))->pluck('cuota', 'nombre')->all())
        ->toBe(['Gana el local' => 1.8, 'Empate' => 50.0, 'Más de 2.5 goles' => 1.95]);
});
