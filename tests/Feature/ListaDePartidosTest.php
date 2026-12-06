<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Team;
use App\Models\User;
use App\Services\Presentacion\CabeceraDelPartido;
use App\Services\Presentacion\ConfianzaDelPartido;
use App\Services\Presentacion\NombreDeOpcion;
use App\Services\Presentacion\ResumenDelPartido;
use App\Services\Presentacion\TiposDeMercado;

// Dos partidos por jugar con pronósticos armados a mano: [mercado, opción, probabilidad, nivel, lo normal]
beforeEach(function () {
    $this->travelTo('2026-12-01 12:00');
    $liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $temporada = $liga->seasons()->create(['year' => 2026, 'current' => true]);
    $equipo = fn (string $n) => Team::create(['name' => $n, 'country' => 'Spain']);

    $this->partido = function (string $local, string $visita, string $hora, array $opciones) use ($temporada, $equipo) {
        $f = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $equipo($local)->id,
            'away_team_id' => $equipo($visita)->id, 'kickoff_at' => $hora, 'status' => 'NS']);
        $p = Prediction::create(['fixture_id' => $f->id, 'model_version' => config('modelo.version'), 'fingerprint' => 'x', 'model' => 'liga',
            'data_until' => now(), 'expected_home' => 1.5, 'expected_away' => 1.0, 'missing' => ['lesionados'], 'details' => []]);

        foreach ($opciones as [$mercado, $opcion, $prob, $nivel, $normal]) {
            $p->markets()->create(['market' => $mercado, 'selection' => $opcion, 'probability' => $prob, 'confidence' => $nivel, 'usual' => $normal]);
        }

        return $f;
    };

    ($this->partido)('Barcelona', 'Celta', '2026-12-02 20:00', [
        ['1x2', 'local', 0.78, 'alta', 0.45],
        ['1x2', 'empate', 0.14, 'baja', 0.27],
        ['1x2', 'visita', 0.08, 'baja', 0.28],
        ['doble_oportunidad', '1x', 0.92, 'alta', 0.72],
        // Remates: ocultos con "Todos", se ven con su filtro
        ['remates_total', 'mas_20.5', 0.90, 'alta', 0.60],
        ['goles', 'mas_1.5', 0.80, 'alta', 0.75],
        // Casi segura: en la liga pasa casi siempre
        ['goles_visita', 'menos_2.5', 0.95, 'alta', 0.93],
        ['goles_visita', 'marca', 0.66, 'media_alta', 0.70],
        ['corners_total', 'mas_8.5', 0.70, 'media', 0.65],
        ['marcador', '2-0', 0.12, null, null],
    ]);
    ($this->partido)('Getafe', 'Alaves', '2026-12-02 18:00', [
        ['goles', 'menos_3.5', 0.82, 'alta', 0.78],
        ['1x2', 'local', 0.45, 'baja', 0.45],
        ['1x2', 'empate', 0.30, 'baja', 0.27],
        ['1x2', 'visita', 0.25, 'baja', 0.28],
    ]);

    $this->usuario = User::factory()->create();
});

it('muestra en cada tarjeta las 2 mejores de Bet365, ordenando por nivel y después sobre lo normal', function () {
    $this->actingAs($this->usuario)->get('/dashboard')
        ->assertOk()
        // Los partidos van por hora: Getafe (18:00) antes que Barcelona (20:00). Dentro de cada tarjeta, las opciones
        // por nivel y sobre lo normal. Solo las 2 mejores de Bet365; lo de un solo equipo, plegado en "Otros datos (N)"
        ->assertSeeInOrder(['Getafe – Alaves', 'Menos de 3.5', '+4 sobre lo normal',
            'Barcelona – Celta', 'Resultado final', 'Barcelona', '+33 sobre lo normal', 'Doble oportunidad',
            'Barcelona o Empate', 'Pierdes solo si gana Celta', '+20 sobre lo normal', 'Otros datos (1)', 'Celta · Anotará'])
        // La tercera de Bet365 (más de 1.5) no cabe en la tarjeta
        ->assertDontSee('Más de 1.5')
        // Casi segura oculta por defecto; nivel mínimo Media-alta por defecto (córners es Media)
        ->assertDontSee('Celta · Goles Más/Menos de')
        ->assertDontSee('En Bet365')
        ->assertDontSee('Marcador correcto')->assertDontSee('>2-0<', false)
        ->assertSee('Sin datos de bajas');
});

it('filtra por tipo de mercado, por nivel y muestra las casi seguras si se pide', function () {
    $this->actingAs($this->usuario)->get('/dashboard?tipo=por_equipo&casi=0')
        ->assertOk()
        // Con las casi seguras a la vista, la mejor de "goles por equipo" es la de mayor nivel (Alta), aunque esté casi en lo normal
        ->assertSeeInOrder(['Celta · Goles Más/Menos de', 'Menos de 2.5'])
        ->assertSee('(casi segura)')
        ->assertDontSee('+33 sobre lo normal');

    // Córners totales: con la línea como la escribe Bet365
    $this->actingAs($this->usuario)->get('/dashboard?nivel=media&tipo=corners')
        ->assertSeeInOrder(['Tiros de esquina', 'Más de 8.5 (9 o más)', 'Bet365: 8.5 · alternativos: Más de 8'])
        ->assertDontSee('Más de 1.5');

    $this->actingAs($this->usuario)->get('/dashboard?tipo=ambos')
        ->assertSee('Ninguna opción con estos filtros');
});

it('la vista de opciones junta todos los partidos en un solo orden', function () {
    $this->actingAs($this->usuario)->get('/dashboard?vista=opciones')
        ->assertOk()
        ->assertSeeInOrder(['+33 sobre lo normal', 'Barcelona o Empate', 'Más de 1.5', 'Menos de 3.5', 'Celta · Anotará']);

    // Un partido ya empezado no entra en la vista de opciones
    $this->travelTo('2026-12-02 19:00');
    $this->actingAs($this->usuario)->get('/dashboard?vista=opciones')
        ->assertDontSee('Menos de 3.5')
        ->assertSee('+33 sobre lo normal');
});

it('dice arriba de cada tarjeta quién es el favorito, la barra 1 / X / 2 y los goles esperados', function () {
    $this->actingAs($this->usuario)->get('/dashboard')
        ->assertOk()
        ->assertSeeInOrder(['Barcelona – Celta', 'Favorito: Barcelona (78 %)', '78 %', '14 %', '8 %',
            'Goles', '1.5 – 1.0', '+33 sobre lo normal'])
        // Nadie pasa del 45 %
        ->assertSeeInOrder(['Getafe – Alaves', 'Partido parejo']);

    // La barra se ve aunque el filtro deje fuera al Ganador
    $this->actingAs($this->usuario)->get('/dashboard?tipo=por_equipo')
        ->assertSee('Favorito: Barcelona (78 %)')
        ->assertSeeInOrder(['78 %', '14 %', '8 %'])
        ->assertDontSee('+33 sobre lo normal');
});

it('oculta los remates con "Todos" y los muestra con su filtro', function () {
    $this->actingAs($this->usuario)->get('/dashboard')->assertDontSee('Más de 20.5');
    $this->actingAs($this->usuario)->get('/dashboard?vista=opciones')->assertDontSee('Más de 20.5');
    $this->actingAs($this->usuario)->get('/dashboard?tipo=remates')->assertSeeInOrder(['Remates', 'Más de 20.5']);
});

it('escribe los goles esperados con una frase corta', function () {
    expect(CabeceraDelPartido::goles(2.1, 1.2)['frase'])->toBe('partido de muchos goles')
        ->and(CabeceraDelPartido::goles(1.2, 0.9)['frase'])->toBe('partido de pocos goles')
        ->and(CabeceraDelPartido::goles(1.5, 1.0)['frase'])->toBe('goles en lo normal')
        ->and(CabeceraDelPartido::favorito(['local' => 0.40, 'empate' => 0.20, 'visita' => 0.40], 'A', 'B'))->toBeNull()
        ->and(CabeceraDelPartido::favorito(['local' => 0.30, 'empate' => 0.20, 'visita' => 0.50], 'A', 'B'))
        ->toBe(['equipo' => 'B', 'probabilidad' => 0.50]);
});

it('escribe la doble oportunidad como Bet365, sin "Gana cualquiera"', function () {
    expect(NombreDeOpcion::texto('doble_oportunidad', '1x', 'Barcelona', 'Celta'))->toBe('Doble oportunidad: Barcelona o Empate')
        ->and(NombreDeOpcion::texto('doble_oportunidad', 'x2', 'Barcelona', 'Celta'))->toBe('Doble oportunidad: Empate o Celta')
        ->and(NombreDeOpcion::texto('doble_oportunidad', '12', 'Barcelona', 'Celta'))->toBe('Doble oportunidad: Barcelona o Celta');
});

it('un partido terminado lleva la insignia "Final" y cada opción su ✓ o ✗', function () {
    $barcelona = Fixture::whereHas('homeTeam', fn ($q) => $q->where('name', 'Barcelona'))->sole();
    $barcelona->update(['status' => 'FT', 'home_goals' => 2, 'away_goals' => 0]);
    $mercados = $barcelona->predictions()->sole()->markets();
    (clone $mercados)->where('market', '1x2')->where('selection', 'local')->update(['outcome' => 'acierto']);
    (clone $mercados)->where('market', 'doble_oportunidad')->update(['outcome' => 'fallo']);
    $this->travelTo('2026-12-02 23:00');

    $this->actingAs($this->usuario)->get('/dashboard')
        ->assertOk()
        ->assertSeeInOrder(['Final: 2-0', 'Barcelona – Celta', '+33 sobre lo normal', '✓', 'acertó', 'Barcelona o Empate', '✗', 'falló'])
        // Ya jugado: sin el aviso de bajas (Getafe, por jugar, sí lo lleva y va antes por la hora)
        ->assertSeeInOrder(['Getafe – Alaves', 'Sin datos de bajas', 'Barcelona – Celta'])
        ->assertSeeTextInOrder(['Sin datos de bajas', 'Final: 2-0']);
    expect(substr_count($this->actingAs($this->usuario)->get('/dashboard')->getContent(), 'Sin datos de bajas'))->toBe(1);
});

it('pone primero lo que se apuesta en Bet365 y después "Otros datos" (lo de un solo equipo)', function () {
    $this->actingAs($this->usuario)->get('/dashboard')
        ->assertOk()
        // "Celta · Anotará" tiene más "sobre lo normal" que algunas de Bet365, pero va después, en Otros datos
        ->assertSeeInOrder(['Getafe – Alaves', 'Barcelona – Celta', 'Resultado final', 'Doble oportunidad',
            'Otros datos (1)', 'Bet365 ofrece una sola línea por equipo (la elige la casa): revisa si coincide.', 'Celta · Anotará']);

    $this->actingAs($this->usuario)->get('/dashboard?vista=opciones')
        ->assertSeeInOrder(['+33 sobre lo normal', 'Barcelona o Empate', 'Más de 1.5', 'Menos de 3.5', 'Otros datos', 'Celta · Anotará']);
});

it('muestra los córners y las tarjetas esperados guardados, y no el "Mayor número" de córners', function () {
    $barcelona = Fixture::whereHas('homeTeam', fn ($q) => $q->where('name', 'Barcelona'))->sole();
    $p = $barcelona->predictions()->sole();
    $p->update(['details' => ['conteos' => ['corners' => ['local' => 7.08, 'visita' => 3.2], 'tarjetas' => ['local' => 1.9, 'visita' => 2.36]]]]);
    $p->markets()->create(['market' => 'corners_quien_mas', 'selection' => 'local', 'probability' => 0.80, 'confidence' => 'alta', 'usual' => 0.45]);

    // Tres cuadros: goles, córners y tarjetas esperados (local – visita)
    $respuesta = $this->actingAs($this->usuario)->get('/dashboard?nivel=media')
        ->assertOk()
        ->assertSeeInOrder(['Getafe – Alaves', 'Barcelona – Celta', 'Goles', '2.5', '(1.5 – 1.0)', 'Córners', '10.3', '(7.1 – 3.2)',
            'Tarjetas', '4.3', '(1.9 – 2.4)']);

    // Getafe no tiene conteos guardados: sin esos cuadros
    expect(substr_count($respuesta->getContent(), '7.1 – 3.2'))->toBe(1)
        ->and(substr_count($respuesta->getContent(), '>Córners<'))->toBe(1);

    // Con el filtro de córners, la mejor es la del total: "Mayor número" no va en la tarjeta
    $this->actingAs($this->usuario)->get('/dashboard?nivel=media&tipo=corners')
        ->assertDontSee('Tiros de esquina · Mayor número')
        ->assertSee('Más de 8.5 (9 o más)');

    // En el resumen del reporte, las mismas frases (el resumen también usa más de 2.5 y ambos marcan)
    $p->markets()->create(['market' => 'goles', 'selection' => 'mas_2.5', 'probability' => 0.55, 'confidence' => 'media', 'usual' => 0.50]);
    $p->markets()->create(['market' => 'ambos_marcan', 'selection' => 'si', 'probability' => 0.45, 'confidence' => 'baja', 'usual' => 0.50]);
    $frases = (new ResumenDelPartido)->frases($p->fresh(), ['local' => [], 'visita' => []], 'Barcelona', 'Celta');
    expect($frases)->toContain('Córners esperados: Barcelona 7.1 – Celta 3.2 (total 10.3).')
        ->toContain('Tarjetas esperadas: Barcelona 1.9 – Celta 2.4 (total 4.3).');
});

it('el reporte separa lo que se apuesta en Bet365 de "Otros datos", y el "Mayor número" de córners sigue', function () {
    $barcelona = Fixture::whereHas('homeTeam', fn ($q) => $q->where('name', 'Barcelona'))->sole();
    $p = $barcelona->predictions()->sole();
    $p->markets()->create(['market' => 'corners_quien_mas', 'selection' => 'local', 'probability' => 0.80, 'confidence' => 'alta', 'usual' => 0.45]);
    $p->markets()->create(['market' => 'corners_local', 'selection' => 'mas_4.5', 'probability' => 0.70, 'confidence' => 'media', 'usual' => 0.50]);

    $p->update(['details' => ['conteos' => ['corners' => ['local' => 7.08, 'visita' => 3.2]]]]);

    // Un recuadro por mercado: el nombre va una sola vez, arriba, con lo esperado cuando lo hay
    $cajas = (new ConfianzaDelPartido($p->fresh('markets'), 'Barcelona', 'Celta'))->porMercado();
    $nombres = fn (array $parte) => array_column($parte, 'nombre');
    $esperados = fn (array $parte) => array_column($parte, 'esperados', 'nombre');

    // Orden fijo de las cajas de Bet365 (presentacion.en_bet365), con los "Mayor número" al final
    expect($nombres($cajas['bet365']))->toBe(['Resultado final', 'Doble oportunidad', 'Goles · Más/Menos de',
        'Tiros de esquina', 'Remates', 'Tiros de esquina · Mayor número'])
        ->and($esperados($cajas['bet365']))->toMatchArray(['Goles · Más/Menos de' => '2.5', 'Tiros de esquina' => '10.3',
            'Tiros de esquina · Mayor número' => '7.1 – 3.2', 'Resultado final' => null])
        ->and($nombres($cajas['otros']))->toBe(['Celta · Goles Más/Menos de', 'Celta · Anotará', 'Barcelona · Tiros de esquina'])
        ->and($esperados($cajas['otros']))->toMatchArray(['Barcelona · Tiros de esquina' => '7.1', 'Celta · Goles Más/Menos de' => '1.0'])
        // Cada fila sabe qué opción es, para el botón "+" de Mi fold
        ->and($cajas['bet365'][0]['opciones'][0]['valor'])->toBe('1x2|local');
});

it('clasifica cada mercado: en Bet365 o en "Otros datos"', function () {
    foreach (['1x2', 'doble_oportunidad', 'goles', 'ambos_marcan', 'corners_total', 'tarjetas_total', 'remates_total',
        'remates_a_puerta_total', 'corners_quien_mas', 'tarjetas_quien_mas', 'remates_quien_mas', 'remates_a_puerta_quien_mas',
        'tarjetas_ambos', 'goleador_local', 'goleador_visita', 'marcador'] as $mercado) {
        expect(TiposDeMercado::enBet365($mercado))->toBeTrue($mercado);
    }

    foreach (['goles_local', 'goles_visita', 'corners_local', 'corners_visita', 'tarjetas_local', 'tarjetas_visita',
        'remates_local', 'remates_visita', 'remates_a_puerta_local', 'remates_a_puerta_visita', 'doblete_local', 'doblete_visita'] as $mercado) {
        expect(TiposDeMercado::enBet365($mercado))->toBeFalse($mercado);
    }
});

it('"Hoy y mañana" llega hasta el fin de mañana', function () {
    ($this->partido)('Sevilla', 'Betis', '2026-12-03 20:00', [['1x2', 'local', 0.80, 'alta', 0.45]]);

    $this->actingAs($this->usuario)->get('/dashboard?dias=2')
        ->assertOk()->assertSee('Hoy y mañana')->assertSee('Barcelona – Celta')->assertDontSee('Sevilla – Betis');
    $this->actingAs($this->usuario)->get('/dashboard?dias=7')->assertSee('Sevilla – Betis');
});

it('ordena las cajas de "Lo que hay en Bet365" como en Bet365, con los "Mayor número" al final', function () {
    $barcelona = Fixture::whereHas('homeTeam', fn ($q) => $q->where('name', 'Barcelona'))->sole();
    $p = $barcelona->predictions()->sole();
    $p->update(['details' => ['conteos' => ['remates_a_puerta' => ['local' => 5.0, 'visita' => 3.24]]]]);

    foreach ([['remates_quien_mas', 'local'], ['tarjetas_quien_mas', 'visita'], ['goleador_local', 'jugador'],
        ['remates_a_puerta_total', 'mas_6.5'], ['tarjetas_ambos', 'si'], ['tarjetas_total', 'mas_3.5'],
        ['ambos_marcan', 'si'], ['corners_quien_mas', 'local'], ['remates_a_puerta_quien_mas', 'local']] as [$mercado, $opcion]) {
        $p->markets()->create(['market' => $mercado, 'selection' => $opcion, 'probability' => 0.70, 'confidence' => 'media', 'usual' => 0.50]);
    }

    $cajas = (new ConfianzaDelPartido($p->fresh('markets'), 'Barcelona', 'Celta'))->porMercado()['bet365'];

    expect(array_column($cajas, 'nombre'))->toBe(['Resultado final', 'Doble oportunidad', 'Goles · Más/Menos de',
        'Ambos equipos anotarán', 'Tiros de esquina', 'Tarjetas', 'Ambos equipos recibirán tarjetas', 'Remates al arco',
        'Remates', 'Anotará en cualquier momento', 'Tiros de esquina · Mayor número', 'Tarjetas · Mayor número',
        'Remates al arco · Mayor número', 'Remates · Mayor número'])
        // Los remates al arco también dicen cuántos se esperan
        ->and(array_column($cajas, 'esperados', 'nombre')['Remates al arco'])->toBe('8.2');
});
