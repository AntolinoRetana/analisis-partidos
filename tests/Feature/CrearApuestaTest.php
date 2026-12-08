<?php

use App\Apuestas\AnotadorDeApuestas;
use App\Apuestas\EstadisticasDeApuestas;
use App\Apuestas\LineaLibre;
use App\Apuestas\LiquidadorDeApuestas;
use App\Futbol\Conteos\MercadosDeConteo;
use App\Models\Bet;
use App\Models\BetLeg;
use App\Models\BetSelection;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\FixtureStat;
use App\Models\Prediction;
use App\Models\Team;
use App\Models\User;
use App\Telegram\ResultadosDeApuestas;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Crear apuesta (2026-12-06): patas de un partido con varias condiciones, líneas libres, liquidación con los números
// reales, "Corregir número" y estadísticas por condición y por margen. Viernes 4 de diciembre; partidos el domingo 6.
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-04 18:00', 'UTC'));
    $liga = Competition::create(['name' => 'Premier League', 'country' => 'England', 'type' => 'liga', 'csv_code' => 'E0', 'active' => true]);
    $temporada = $liga->seasons()->create(['year' => 2026]);
    $equipos = collect(['Arsenal', 'Tottenham', 'Leeds', 'Wolves', 'Everton', 'Fulham'])->map(fn ($n) => Team::create(['name' => $n]));
    // Esperados guardados: córners 6.1 + 3.5 = 9.6; tarjetas 2.0 + 2.2; remates 15 + 9; al arco 5 + 3
    $conteos = ['corners' => ['local' => 6.1, 'visita' => 3.5], 'tarjetas' => ['local' => 2.0, 'visita' => 2.2],
        'remates' => ['local' => 15.0, 'visita' => 9.0], 'remates_a_puerta' => ['local' => 5.0, 'visita' => 3.0]];
    $this->partidos = collect(range(0, 2))->map(function ($i) use ($temporada, $equipos) {
        return Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $equipos[2 * $i]->id, 'away_team_id' => $equipos[2 * $i + 1]->id,
            'kickoff_at' => Carbon::parse('2026-12-06 15:00', 'UTC')->addHours($i), 'status' => 'NS']);
    });
    $this->pronosticos = $this->partidos->map(function (Fixture $f) use ($conteos) {
        $p = Prediction::create(['fixture_id' => $f->id, 'model_version' => config('modelo.version'), 'fingerprint' => 'x', 'model' => 'liga',
            'data_until' => '2026-12-04', 'expected_home' => 1.8, 'expected_away' => 0.9, 'missing' => [], 'details' => ['conteos' => $conteos]]);
        foreach ([['1x2', 'local', 0.6, 'media'], ['goles', 'mas_1.5', 0.78, 'alta'], ['goles', 'menos_1.5', 0.22, 'baja'],
            ['corners_total', 'mas_9.5', 0.52, 'baja']] as [$m, $o, $prob, $nivel]) {
            $p->markets()->create(['market' => $m, 'selection' => $o, 'probability' => $prob, 'confidence' => $nivel, 'usual' => 0.5]);
        }

        return $p;
    });

    $this->yo = User::factory()->create();
    $this->yo->betSettings()->create(['valid_from' => '2026-12-01', 'bankroll' => 500, 'real_bankroll' => 1000]);
    $this->anotador = app(AnotadorDeApuestas::class);
    $this->liquidador = app(LiquidadorDeApuestas::class);
    // Las 4 condiciones de la prueba: goles Más de 1.5 (la guarda el modelo), córners Más de 6, tarjetas Menos de 5 y
    // remates Más de 20 (líneas libres)
    $this->cuatro = [
        ['dato' => 'goles', 'lado' => 'mas', 'linea' => 1.5],
        ['dato' => 'corners', 'lado' => 'mas', 'linea' => 6],
        ['dato' => 'tarjetas', 'lado' => 'menos', 'linea' => 5],
        ['dato' => 'remates', 'lado' => 'mas', 'linea' => 20],
    ];
    // Termina un partido con su marcador y sus números (por equipo: córners, amarillas, rojas, remates, al arco)
    $this->terminar = function (int $i, int $gl, int $gv, ?array $local = null, ?array $visita = null, string $estado = 'FT') {
        $f = $this->partidos[$i];
        $f->update(['status' => $estado, 'home_goals' => $gl, 'away_goals' => $gv]);

        foreach ([[$f->home_team_id, $local], [$f->away_team_id, $visita]] as [$equipo, $n]) {
            if ($n) {
                FixtureStat::create(['fixture_id' => $f->id, 'team_id' => $equipo, 'corners' => $n[0], 'yellow_cards' => $n[1],
                    'red_cards' => $n[2], 'shots' => $n[3], 'shots_on_target' => $n[4]]);
            }
        }
    };
    $this->crear = fn (string $modo, array $patas, float $cuanto = 1) => $this->anotador->anotar($this->yo, $modo, $patas, $cuanto);
});

it('calcula la probabilidad de cualquier línea: "Más de 6" es 7 o más y "Menos de 6" es 5 o menos', function () {
    $p = $this->pronosticos[0];
    $m = new MercadosDeConteo(6.1, 3.5, config('modelo.conteos.corners.dispersion'));

    expect(LineaLibre::calcular($p, 'corners', 'mas', 6)['p'])->toEqualWithDelta($m->totalMasDe(6.5), 1e-9)
        ->and(LineaLibre::calcular($p, 'corners', 'menos', 6)['p'])->toEqualWithDelta(1 - $m->totalMasDe(5.5), 1e-9)
        ->and(LineaLibre::calcular($p, 'corners', 'mas', 9.5)['p'])->toEqualWithDelta($m->totalMasDe(9.5), 1e-9)
        ->and(LineaLibre::calcular($p, 'corners', 'mas', 6)['esperado'])->toEqualWithDelta(9.6, 1e-9)
        ->and(LineaLibre::gana('mas', 6, 6))->toBeFalse()
        ->and(LineaLibre::gana('mas', 6, 7))->toBeTrue()
        ->and(LineaLibre::gana('menos', 6, 6))->toBeFalse()
        ->and(LineaLibre::gana('menos', 6, 5))->toBeTrue()
        ->and(LineaLibre::error('corners', 'menos', 0))->toBe('"Menos de 0" no puede pasar.')
        ->and(LineaLibre::error('corners', 'mas', 6.3))->not->toBeNull()
        // La tabla de la página da lo mismo
        ->and(LineaLibre::tabla($p)['corners']['mas']['6'])->toEqualWithDelta(round($m->totalMasDe(6.5), 4), 1e-9)
        ->and(LineaLibre::tabla($p)['corners']['menos']['6'])->toEqualWithDelta(round(1 - $m->totalMasDe(5.5), 4), 1e-9);

    // Sin esperados (copas: solo goles), sin dato del modelo
    $p->update(['details' => []]);
    expect(LineaLibre::calcular($p->fresh(), 'corners', 'mas', 6))->toBeNull()
        ->and(LineaLibre::calcular($p->fresh(), 'goles', 'mas', 2))->not->toBeNull();
});

it('crea una apuesta de 4 condiciones desde la página: una pata, su cuota, el esperado y la probabilidad de cada línea', function () {
    $this->actingAs($this->yo)->get(route('partidos.show', $this->partidos[0]))->assertOk()->assertSee('Crear apuesta');
    $this->actingAs($this->yo)->get(route('apuestas.crear', $this->partidos[0]))->assertOk()
        ->assertSee('Crear apuesta')->assertSee('Anotar apuesta')->assertSee('Agregar a Mi fold');

    $condiciones = array_map(fn ($c) => ['dato' => $c['dato'], 'lado' => $c['lado'], 'linea' => (string) $c['linea']], $this->cuatro);
    $this->actingAs($this->yo)->post(route('apuestas.crear.guardar', $this->partidos[0]),
        ['accion' => 'anotar', 'condiciones' => $condiciones, 'modo' => 'practica', 'cuota' => '3.4', 'unidades' => '1'])
        ->assertRedirect(route('apuestas.index', ['modo' => 'practica']))->assertSessionHas('aviso', 'Apuesta de práctica anotada.');

    $b = Bet::de($this->yo)->sole();
    $pata = $b->legs->sole();
    $c = $pata->conditions;
    expect([$b->odd, $b->stake, $pata->odd, $pata->fixture_id])->toBe([3.4, 5.0, 3.4, $this->partidos[0]->id])
        ->and($c)->toHaveCount(4)
        ->and($c->pluck('free_line')->all())->toBe([false, true, true, true])
        // Goles Más de 1.5 se enlaza con la opción guardada (con su nivel); las demás, sin nivel
        ->and($c->pluck('confidence')->all())->toBe(['alta', null, null, null])
        ->and($c->pluck('market')->all())->toBe(['goles', 'corners_total', 'tarjetas_total', 'remates_total'])
        ->and($c->pluck('selection')->all())->toBe(['mas_1.5', 'mas_6', 'menos_5', 'mas_20'])
        ->and($c[0]->probability)->toBe(0.78)
        ->and($c[1]->probability)->toEqualWithDelta(LineaLibre::calcular($this->pronosticos[0], 'corners', 'mas', 6)['p'], 1e-9)
        ->and($c->pluck('expected')->map(fn ($x) => round($x, 1))->all())->toBe([2.7, 9.6, 4.2, 24.0])
        ->and($c->pluck('odd')->all())->toBe([null, null, null, null])
        ->and($b->esCrearApuesta())->toBeTrue()->and($b->conLineasLibres())->toBeTrue()->and($b->esFold())->toBeFalse();
});

it('liquida una pata de 4 condiciones con los números reales: "Más de 6" con 6 córners es perdida', function () {
    $b = ($this->crear)('practica', [['pronostico' => $this->pronosticos[0], 'cuota' => 3.4, 'condiciones' => $this->cuatro]]);
    $b2 = ($this->crear)('practica', [['pronostico' => $this->pronosticos[1], 'cuota' => 3.4, 'condiciones' => $this->cuatro]]);

    // Partido 0: 2-0, 11 córners, 3 tarjetas, 24 remates: todas ganan. Partido 1: 6 córners justos
    ($this->terminar)(0, 2, 0, [7, 1, 0, 14, 5], [4, 2, 0, 10, 3]);
    ($this->terminar)(1, 2, 0, [4, 1, 0, 14, 5], [2, 2, 0, 10, 3]);
    $this->pronosticos[0]->markets()->update(['outcome' => 'acierto']);
    $this->pronosticos[1]->markets()->update(['outcome' => 'acierto']);
    $this->liquidador->liquidarTodas();

    $b->refresh();
    expect($b->selections->pluck('outcome')->all())->toBe(['ganada', 'ganada', 'ganada', 'ganada'])
        ->and($b->selections->pluck('actual')->all())->toBe([2, 11, 3, 24])
        ->and($b->legs->sole()->outcome)->toBe('ganada')
        ->and([$b->status, $b->profit])->toBe(['ganada', 12.0]);

    $b2->refresh();
    expect($b2->selections->pluck('outcome')->all())->toBe(['ganada', 'perdida', 'ganada', 'ganada'])
        ->and($b2->selections[1]->actual)->toBe(6)
        ->and([$b2->legs->sole()->outcome, $b2->status, $b2->profit])->toBe(['perdida', 'perdida', -5.0]);
});

it('sin los números (el CSV llega después) la condición espera; un partido cancelado la anula', function () {
    $b = ($this->crear)('practica', [['pronostico' => $this->pronosticos[0], 'cuota' => 2.0, 'condiciones' => [$this->cuatro[1]]]]);
    ($this->terminar)(0, 1, 1);
    $this->liquidador->liquidarTodas();
    expect($b->fresh()->status)->toBe('pendiente')
        ->and(LiquidadorDeApuestas::puedeEscribirNumero($b->selections->sole()))->toBeTrue()
        // Todavía dentro de los días de espera: no se pide al usuario
        ->and($this->liquidador->esperaAlUsuario($b->selections->sole()))->toBeFalse();

    $c = ($this->crear)('practica', [['pronostico' => $this->pronosticos[1], 'cuota' => 2.0, 'condiciones' => [$this->cuatro[1]]]]);
    $this->partidos[1]->update(['status' => 'CANC']);
    $this->liquidador->liquidarTodas();
    expect([$c->fresh()->status, $c->fresh()->profit])->toBe(['anulada', 0.0]);
});

it('fold de patas: una pata perdida pierde el boleto; una condición anulada deja la pata al usuario con la cuota nueva', function () {
    $boleto = ($this->crear)('real', [
        ['pronostico' => $this->pronosticos[0], 'cuota' => 3.0, 'condiciones' => [$this->cuatro[0], $this->cuatro[1]]],
        ['pronostico' => $this->pronosticos[1], 'mercado' => '1x2', 'opcion' => 'local', 'cuota' => 1.8],
    ], 10);
    expect($boleto->esFold())->toBeTrue()->and($boleto->odd)->toBe(5.4);

    ($this->terminar)(0, 2, 0, [7, 1, 0, 14, 5], [4, 2, 0, 10, 3]);
    ($this->terminar)(1, 0, 1);
    $this->pronosticos[0]->markets()->update(['outcome' => 'acierto']);
    $this->pronosticos[1]->markets()->where('market', '1x2')->update(['outcome' => 'fallo']);
    $this->liquidador->liquidarTodas();
    $boleto->refresh();
    expect($boleto->legs->pluck('outcome')->all())->toBe(['ganada', 'perdida'])
        ->and([$boleto->status, $boleto->profit])->toBe(['perdida', -10.0]);

    // Otra pata: goles ganada y la condición de córners anulada a mano → la pata la marca el usuario
    $otra = ($this->crear)('real', [['pronostico' => $this->pronosticos[2], 'cuota' => 3.0, 'condiciones' => [$this->cuatro[0], $this->cuatro[1]]]], 10);
    ($this->terminar)(2, 2, 1);
    $this->pronosticos[2]->markets()->update(['outcome' => 'acierto']);
    $this->travelTo(Carbon::parse('2026-12-25 12:00', 'UTC'));
    $this->liquidador->liquidarTodas();
    $corners = $otra->fresh()->selections[1];
    expect($this->liquidador->esperaAlUsuario($corners))->toBeTrue();
    $this->liquidador->marcarAMano($corners, 'anulada');

    $pata = $otra->fresh()->legs->sole();
    expect($this->liquidador->pataAMano($pata))->toBeTrue()->and($otra->fresh()->status)->toBe('pendiente');
    expect(fn () => $this->liquidador->marcarPata($pata, 'ganada'))->toThrow(ValidationException::class);

    // Bet365 pagó la pata con cuota 1.6 (solo goles): esa es la que cuenta
    $this->actingAs($this->yo)->patch(route('apuestas.pata', $pata), ['resultado' => 'ganada', 'cuota' => '1.6'])
        ->assertSessionHas('aviso', 'Resultado de la pata guardado.');
    $otra->refresh();
    expect([$otra->legs->sole()->outcome, $otra->legs->sole()->settled_odd, $otra->status, $otra->profit])->toBe(['ganada', 1.6, 'ganada', 6.0]);
});

it('corregir un número que cambia una condición de perdida a ganada vuelve a liquidar la apuesta', function () {
    $b = ($this->crear)('practica', [['pronostico' => $this->pronosticos[0], 'cuota' => 2.5, 'condiciones' => [$this->cuatro[0], $this->cuatro[1]]]]);
    ($this->terminar)(0, 2, 0, [4, 1, 0, 14, 5], [2, 2, 0, 10, 3]);
    $this->pronosticos[0]->markets()->update(['outcome' => 'acierto']);
    $this->liquidador->liquidarTodas();
    expect([$b->fresh()->status, $b->fresh()->profit])->toBe(['perdida', -5.0]);

    // Bet365 contó 7 córners (la fuente, 6)
    $corners = $b->fresh()->selections[1];
    $this->actingAs($this->yo)->get(route('apuestas.index'))->assertSee('Corregir número')->assertSee('hubo');
    $this->actingAs($this->yo)->patch(route('apuestas.corregir', $corners), ['numero' => 7])
        ->assertSessionHas('aviso', 'Número guardado: la apuesta se volvió a liquidar.');

    $corners->refresh();
    $b->refresh();
    expect([$corners->actual, $corners->actual_source, $corners->corrected, $corners->outcome])->toBe([7, 6, true, 'ganada'])
        ->and([$b->legs->sole()->outcome, $b->status, $b->profit])->toBe(['ganada', 'ganada', 7.5]);

    $this->actingAs($this->yo)->get(route('apuestas.index'))->assertSee('corregido a mano (la fuente decía 6)');

    // Y de vuelta: corregir a 6 la deja perdida otra vez
    $this->liquidador->corregir($corners, 6);
    expect([$b->fresh()->status, $b->fresh()->profit, $corners->fresh()->corrected])->toBe(['perdida', -5.0, false]);

    // Las de opciones del modelo no se corrigen
    expect(fn () => $this->liquidador->corregir($b->fresh()->selections[0], 3))->toThrow(ValidationException::class);
});

it('en práctica permite líneas libres (sin nivel) pero no opciones Baja del modelo', function () {
    $b = ($this->crear)('practica', [['pronostico' => $this->pronosticos[0], 'cuota' => 1.9, 'condiciones' => [$this->cuatro[1]]]]);
    expect($b->selections->sole()->free_line)->toBeTrue()->and($b->dentroDelSistema())->toBeFalse();

    // Córners Más de 9.5 la guarda el modelo con nivel Baja: en práctica, no
    expect(fn () => ($this->crear)('practica', [['pronostico' => $this->pronosticos[1], 'cuota' => 1.9,
        'condiciones' => [['dato' => 'corners', 'lado' => 'mas', 'linea' => 9.5]]]]))
        ->toThrow(ValidationException::class, 'En práctica solo se anotan opciones de nivel Media o más.');

    // Dos patas del mismo partido no; la misma condición dos veces tampoco
    expect(fn () => ($this->crear)('practica', [
        ['pronostico' => $this->pronosticos[1], 'cuota' => 1.9, 'condiciones' => [$this->cuatro[1]]],
        ['pronostico' => $this->pronosticos[1], 'cuota' => 1.9, 'condiciones' => [$this->cuatro[2]]],
    ]))->toThrow(ValidationException::class, 'Un fold no puede tener dos patas del mismo partido: junta sus condiciones en una sola.')
        ->and(fn () => ($this->crear)('practica', [['pronostico' => $this->pronosticos[1], 'cuota' => 1.9, 'condiciones' => [$this->cuatro[1], $this->cuatro[1]]]]))
        ->toThrow(ValidationException::class, 'La misma condición está dos veces en el partido.');
});

it('Mi fold acepta patas de Crear apuesta y las anota con su cuota', function () {
    $condiciones = fn (array $cs) => array_map(fn ($c) => ['dato' => $c['dato'], 'lado' => $c['lado'], 'linea' => (string) $c['linea']], $cs);
    $this->actingAs($this->yo)->post(route('apuestas.crear.guardar', $this->partidos[0]), ['accion' => 'fold', 'condiciones' => $condiciones([$this->cuatro[1]])])
        ->assertRedirect(route('apuestas.fold'))->assertSessionHas('aviso', 'Agregada a Mi fold como una pata de 1 condición.');
    // El mismo partido otra vez: se suma a su pata
    $this->actingAs($this->yo)->post(route('apuestas.crear.guardar', $this->partidos[0]), ['accion' => 'fold', 'condiciones' => $condiciones([$this->cuatro[2], $this->cuatro[3]])])
        ->assertSessionHas('aviso', 'Sumada a la pata de este partido en Mi fold. Vuelve a escribir su cuota.');
    $this->actingAs($this->yo)->post(route('apuestas.fold.agregar', $this->partidos[1]), ['opcion' => '1x2|local']);

    $this->actingAs($this->yo)->get(route('apuestas.fold'))->assertOk()
        ->assertSeeInOrder(['Crear apuesta (3)', 'Córners: Más de 6', 'Sin nivel', 'esperado 9.6', 'Tarjetas: Menos de 5', 'Remates: Más de 20', 'Cuota Bet365 de la pata', 'Resultado final: Leeds']);

    $claves = collect(session('fold'))->pluck('clave');
    $this->actingAs($this->yo)->post(route('apuestas.fold.anotar'), ['modo' => 'practica', 'unidades' => '1', 'cuotas' => [$claves[0] => '4.2', $claves[1] => '1.8']])
        ->assertSessionHasNoErrors();

    $b = Bet::de($this->yo)->sole();
    expect($b->legs->map(fn (BetLeg $l) => [$l->odd, $l->conditions->count()])->all())->toBe([[4.2, 3], [1.8, 1]])
        ->and($b->odd)->toBe(7.56)
        ->and(session('fold'))->toBeNull();
});

it('las apuestas de antes quedan iguales después de migrar: cada selección es su propia pata, con su cuota', function () {
    $migracion = require database_path('migrations/2026_12_06_000200_create_bet_legs.php');
    $migracion->down();

    // Como estaban antes: un fold de 2 ganado (una marcada a mano) y una sencilla pendiente
    $fold = DB::table('bets')->insertGetId(['user_id' => $this->yo->id, 'mode' => 'practica', 'units' => 1, 'unit_value' => 5, 'stake' => 5,
        'odd' => 2.16, 'status' => 'ganada', 'profit' => 5.8, 'placed_at' => '2026-12-01 10:00', 'settled_at' => '2026-12-03 10:00',
        'created_at' => '2026-12-01 10:00', 'updated_at' => '2026-12-03 10:00']);
    $sola = DB::table('bets')->insertGetId(['user_id' => $this->yo->id, 'mode' => 'real', 'units' => 1, 'unit_value' => 10, 'stake' => 10,
        'odd' => 1.8, 'status' => 'pendiente', 'placed_at' => '2026-12-04 10:00', 'created_at' => '2026-12-04 10:00', 'updated_at' => '2026-12-04 10:00']);
    foreach ([[$fold, 0, 1.2, 'ganada', false], [$fold, 1, 1.8, 'ganada', true], [$sola, 2, 1.8, null, false]] as [$bet, $i, $cuota, $resultado, $mano]) {
        DB::table('bet_selections')->insert(['bet_id' => $bet, 'fixture_id' => $this->partidos[$i]->id, 'prediction_id' => $this->pronosticos[$i]->id,
            'market' => '1x2', 'selection' => 'local', 'probability' => 0.6, 'confidence' => 'media', 'model_version' => '2.6.1',
            'odd' => $cuota, 'outcome' => $resultado, 'manual' => $mano, 'created_at' => '2026-12-01 10:00', 'updated_at' => '2026-12-01 10:00']);
    }
    $antes = DB::table('bets')->orderBy('id')->get()->map(fn ($b) => (array) $b)->all();

    $migracion->up();

    expect(DB::table('bets')->orderBy('id')->get()->map(fn ($b) => (array) $b)->all())->toBe($antes)
        ->and(BetLeg::count())->toBe(3)
        ->and(BetSelection::whereNull('bet_leg_id')->count())->toBe(0);
    $f = Bet::find($fold);
    expect($f->legs->map(fn (BetLeg $l) => [$l->fixture_id, $l->odd, $l->outcome, $l->manual])->all())
        ->toBe([[$this->partidos[0]->id, 1.2, 'ganada', false], [$this->partidos[1]->id, 1.8, 'ganada', true]])
        ->and($f->legs->map(fn (BetLeg $l) => $l->conditions->count())->all())->toBe([1, 1])
        ->and($f->esFold())->toBeTrue()->and($f->esSencilla())->toBeFalse()->and($f->esCrearApuesta())->toBeFalse();

    // Liquidar otra vez no cambia nada de lo ya liquidado
    $this->liquidador->liquidarTodas();
    expect(DB::table('bets')->where('id', $fold)->first()->profit)->toEqual(5.8)
        ->and(Bet::find($sola)->status)->toBe('pendiente');
    $this->actingAs($this->yo)->get(route('apuestas.index', ['modo' => 'practica']))->assertOk()->assertSee('Fold de 2')->assertSee('marcada a mano');
});

it('estadísticas por condición, por margen, en su propio grupo y con las correcciones', function () {
    // Tres Crear apuesta de práctica en el mismo partido: córners Más de 6 (3.6 a favor), Más de 9 (0.6) y Más de 11 (en contra)
    foreach ([6, 9, 11] as $i => $linea) {
        ($this->crear)('practica', [['pronostico' => $this->pronosticos[$i], 'cuota' => 2.0, 'condiciones' => [
            $this->cuatro[0], ['dato' => 'corners', 'lado' => 'mas', 'linea' => $linea]]]]);
    }
    foreach ([0, 1, 2] as $i) {
        ($this->terminar)($i, 2, 1, [6, 1, 0, 14, 5], [4, 2, 0, 10, 3]);
        $this->pronosticos[$i]->markets()->update(['outcome' => 'acierto']);
    }
    $this->liquidador->liquidarTodas();
    // 10 córners: gana 6 y 9, pierde 11. Bet365 dijo 12 en el tercero: se corrige
    $this->liquidador->corregir(Bet::orderBy('id')->get()[2]->selections[1], 12);

    $e = app(EstadisticasDeApuestas::class)->practica($this->yo);
    expect($e['por_condicion']['Goles totales'])->toMatchArray(['condiciones' => 3, 'acertadas' => 3, 'sin_nivel' => 0])
        ->and($e['por_condicion']['Córners'])->toMatchArray(['condiciones' => 3, 'acertadas' => 3, 'sin_nivel' => 3])
        ->and(array_keys($e['por_margen']['Córners']))->toBe(['alto', 'bajo', 'contra'])
        ->and($e['por_margen']['Córners']['alto']['condiciones'])->toBe(1)
        ->and($e['correcciones'])->toBe(['total' => 1, 'por_mercado' => ['Córners' => 1]])
        // En su propio grupo, fuera de las sencillas, los folds y la comparación con el fantasma
        ->and($e['crear_apuesta']['apuestas'])->toBe(3)
        ->and($e['lineas_libres']['apuestas'])->toBe(3)
        ->and($e['sencillas']['apuestas'])->toBe(0)
        ->and($e['folds']['apuestas'])->toBe(0)
        ->and($e['contra_fantasma']['tuyas']['apuestas'])->toBe(0);

    $this->actingAs($this->yo)->get(route('apuestas.estadisticas'))->assertOk()
        ->assertSee('Aciertos por condición')->assertSee('3 de 3 (100.0 %)')
        ->assertSee('Por margen entre la línea y el esperado')->assertSee('2 o más a favor')->assertSee('En contra (la línea pasa lo esperado)')
        ->assertSee('Correcciones: 1 (córners 1)')
        ->assertSee('Crear apuesta (varias condiciones en un partido)');
});

it('Telegram muestra cada pata y sus condiciones con el número real, sin cuotas', function () {
    $b = ($this->crear)('practica', [
        ['pronostico' => $this->pronosticos[0], 'cuota' => 3.0, 'condiciones' => [$this->cuatro[0], $this->cuatro[1]]],
        ['pronostico' => $this->pronosticos[1], 'mercado' => '1x2', 'opcion' => 'local', 'cuota' => 1.8],
    ]);
    ($this->terminar)(0, 2, 0, [7, 1, 0, 14, 5], [4, 2, 0, 10, 3]);
    ($this->terminar)(1, 2, 0);
    $this->pronosticos[0]->markets()->update(['outcome' => 'acierto']);
    $this->pronosticos[1]->markets()->update(['outcome' => 'acierto']);
    $this->liquidador->liquidarTodas();

    $texto = ResultadosDeApuestas::texto(Bet::with('legs.conditions.fixture.homeTeam', 'legs.conditions.fixture.awayTeam')->whereKey($b->id)->get());
    expect($texto)->toBe(implode("\n", [
        '🏁 <b>Resultados de tus apuestas</b>',
        '',
        '🧪 <b>Práctica</b> · 1 ✅',
        '✅ <b>Fold de 2</b> · 2 de 2',
        '   ✅ Arsenal 2-0 Tottenham · Crear apuesta (2)',
        '      ✅ Goles: Más de 1.5 · hubo 2',
        '      ✅ Córners: Más de 6 · hubo 11',
        '   ✅ Leeds 2-0 Wolves · Resultado final: Leeds',
    ]))->not->toContain('3.0')->not->toContain('1.8')->not->toContain('5.4');

    // Crear apuesta sola: el partido y las condiciones debajo
    $sola = ($this->crear)('practica', [['pronostico' => $this->pronosticos[2], 'cuota' => 3.0, 'condiciones' => [$this->cuatro[0], $this->cuatro[2]]]]);
    ($this->terminar)(2, 1, 0, [3, 4, 0, 9, 2], [3, 2, 0, 8, 2]);
    $this->pronosticos[2]->markets()->update(['outcome' => 'fallo']);
    $this->liquidador->liquidarTodas();
    expect(ResultadosDeApuestas::texto(Bet::whereKey($sola->id)->get()))->toContain(implode("\n", [
        '❌ <b>Everton 1-0 Fulham</b> · Crear apuesta (2)',
        '   ❌ Goles: Más de 1.5 · hubo 1',
        '   ❌ Tarjetas: Menos de 5 · hubo 6',
    ]));
});

it('las páginas de anotar marcan 1 unidad por defecto', function () {
    foreach ([route('apuestas.crear', $this->partidos[0]), route('apuestas.anotar', $this->partidos[0])] as $url) {
        $this->actingAs($this->yo)->get($url)->assertSee('name="unidades" value="1" checked', false);
    }
});
