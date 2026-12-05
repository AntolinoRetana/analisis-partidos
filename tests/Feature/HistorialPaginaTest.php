<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Team;
use App\Models\User;
use App\Services\Presentacion\ResumenDelHistorial;
use Illuminate\Support\Carbon;

// Rediseño de /historial: solo presentación, con las mismas cuentas (PronosticoVigente y el candado)
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-10 12:00', 'UTC'));
    $this->liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'active' => true]);
    $temporada = $this->liga->seasons()->create(['year' => 2026, 'current' => true]);
    $this->usuario = User::factory()->create();

    // Partido jugado (o por marcar) con su pronóstico guardado el día antes: [mercado, opción, probabilidad, nivel, resultado]
    $this->partido = function (string $local, string $visita, string $inicio, array $opciones, string $version = '2.6.1', ?array $final = [2, 0]) use ($temporada) {
        $f = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => Team::firstOrCreate(['name' => $local])->id,
            'away_team_id' => Team::firstOrCreate(['name' => $visita])->id, 'kickoff_at' => Carbon::parse($inicio, 'UTC'),
            'status' => $final ? 'FT' : 'NS', 'home_goals' => $final[0] ?? null, 'away_goals' => $final[1] ?? null]);
        $p = Prediction::create(['fixture_id' => $f->id, 'model_version' => $version, 'fingerprint' => 'x', 'model' => 'liga',
            'data_until' => '2026-12-01', 'expected_home' => 1.5, 'expected_away' => 1.0, 'missing' => [], 'details' => []]);
        $p->forceFill(['updated_at' => Carbon::parse($inicio, 'UTC')->subDay()])->save();

        foreach ($opciones as [$m, $o, $prob, $nivel, $resultado]) {
            $p->markets()->create(['market' => $m, 'selection' => $o, 'probability' => $prob, 'confidence' => $nivel, 'outcome' => $resultado, 'usual' => 0.5]);
        }

        return $f;
    };
});

it('colorea la diferencia: turquesa igual o arriba, ámbar hasta 5 abajo, rojo más abajo y "pocos datos" con menos de 30', function () {
    $filas = fn (int $n, int $aciertos, float $p) => array_map(fn ($i) => ['paso' => $i < $aciertos ? 1 : 0, 'p' => $p], range(0, $n - 1));

    expect(ResumenDelHistorial::aciertos($filas(40, 32, 0.8)))->toMatchArray(['opciones' => 40, 'acerto' => 32, 'diferencia' => 0.0, 'estado' => 'bien'])
        ->and(ResumenDelHistorial::aciertos($filas(40, 26, 0.7))['estado'])->toBe('abajo')        // 65 contra 70: 5 abajo
        ->and(ResumenDelHistorial::aciertos($filas(40, 25, 0.7))['estado'])->toBe('muy_abajo')    // 62.5 contra 70
        ->and(ResumenDelHistorial::aciertos($filas(29, 10, 0.9))['estado'])->toBe('pocos')
        ->and(ResumenDelHistorial::aciertos([]))->toBeNull();
});

it('arriba responde si le atina: cuadros, tablas por nivel y por mercado y últimos partidos', function () {
    // 40 opciones Alta de 1X2 (acierta 34 de 40 con 80 %): 85 % real contra 80 %
    foreach (range(1, 40) as $i) {
        ($this->partido)("Local {$i}", "Visita {$i}", '2026-12-0'.(1 + $i % 8).' 15:00', [['1x2', 'local', 0.8, 'alta', $i <= 34 ? 'acierto' : 'fallo']]);
    }

    // El último partido: Media-alta acertada, córners esperando el CSV y una Baja que no se ve por defecto
    $ultimo = ($this->partido)('Sevilla', 'Betis', '2026-12-09 20:00', [
        ['goles', 'mas_2.5', 0.7, 'media_alta', 'fallo'],
        ['corners_local', 'mas_4.5', 0.66, 'media_alta', null],
        ['ambos_marcan', 'si', 0.52, 'baja', 'acierto'],
    ]);
    // La versión vieja del mismo partido, guardada antes: no cuenta (PronosticoVigente)
    $viejo = Prediction::create(['fixture_id' => $ultimo->id, 'model_version' => '2.0', 'fingerprint' => 'x', 'model' => 'liga',
        'data_until' => '2026-12-01', 'expected_home' => 1, 'expected_away' => 1, 'missing' => [], 'details' => []]);
    $viejo->forceFill(['updated_at' => '2026-12-09 08:00'])->save();
    $viejo->markets()->create(['market' => '1x2', 'selection' => 'visita', 'probability' => 0.9, 'confidence' => 'alta', 'outcome' => 'fallo', 'usual' => 0.3]);

    $r = $this->actingAs($this->usuario)->get('/historial')->assertOk();

    // 1. Cuadros: 41 marcadas (Media o más), Alta 85 % contra 80 %, Media-alta con pocos datos, avance del fantasma
    $r->assertSeeTextInOrder(['Opciones marcadas', '41', 'con ✓ o ✗ · Media o más · Temporada',
        'Acierto en Alta', '85.0 %', 'el modelo esperaba 80.0 %', '40 opciones',
        'Acierto en Media-alta', '0.0 %', 'el modelo esperaba 70.0 %', '1 opciones · pocos datos',
        'Avance hacia dinero real', 'Ganador', '0 de 200', 'Goles totales', '0 de 200', 'Se decide en junio de 2027.',
        'Si el % real se parece al que esperaba el modelo, el modelo está bien medido.'])
        // 2. Filtros, 3. por nivel, 4. por mercado (nombres de Bet365, de más a menos opciones), 5. últimos partidos
        ->assertSeeTextInOrder(['Temporada', 'Liga:', 'Mercado:', 'Nivel:', 'Por nivel', 'Opciones', 'Acertó', '% real', '% esperado', 'Diferencia',
            'Alta', '40', '34', '85.0 %', '80.0 %', '+5.0', 'Media-alta', '1', '0', '0.0 %', '70.0 %', '−70.0', 'pocos datos',
            'Por mercado', 'Resultado final', '40', 'Goles · Más/Menos de', '1',
            'Últimos partidos', 'Mié. 9/12 14:00 · La Liga', 'Final: 2-0', 'Sevilla – Betis', 'Más de 2.5', '✗',
            'esperando córners y tarjetas (llegan 1 o 2 días después)'])
        ->assertSee(route('partidos.show', $ultimo))
        // La Baja y la versión vieja no se ven
        ->assertDontSeeText('Ambos equipos anotarán · Sí')
        // 6. Lo de antes, plegado; "Fuera de tiempo" visible aunque esté vacío
        ->assertSeeTextInOrder(['Más detalles', 'Total', 'Versión 2.6.1', 'Por nivel de confianza', 'Sobre lo normal',
            'Modelo contra lo normal (Brier)', 'Ajuste por bajas', 'Revisión de bajas', 'Por tipo de mercado', 'Por liga',
            'Por versión del modelo', 'Últimas corregidas', 'Fuera de tiempo', 'Ninguno.']);

    // Diferencia en turquesa (igual o arriba) y en gris con pocos datos; ⏳ en la opción de córners que espera el CSV
    expect($r->getContent())->toMatch('/text-acento">\s*<span class="whitespace-nowrap">\+5\.0/')
        ->toMatch('/text-secundario">\s*<span class="whitespace-nowrap">−70\.0<\/span>\s*<span class="block[^"]*">pocos datos/')
        ->toMatch('/Tiros de esquina: Más de 4\.5.*?⏳<span class="sr-only"> esperando/s');
});

it('filtra por periodo, liga, mercado y nivel', function () {
    ($this->partido)('Viejo', 'Rival', '2026-11-20 15:00', [['1x2', 'local', 0.8, 'alta', 'acierto']]);
    ($this->partido)('Nuevo', 'Rival', '2026-12-08 15:00', [['1x2', 'local', 0.8, 'alta', 'fallo'], ['goles', 'mas_1.5', 0.52, 'baja', 'acierto']]);
    $ver = fn (string $q) => $this->actingAs($this->usuario)->get("/historial{$q}")->assertOk();

    // Temporada: los dos; 7 días: solo el nuevo
    $ver('')->assertSeeText('Viejo – Rival')->assertSeeTextInOrder(['Opciones marcadas', '2']);
    $ver('?periodo=7')->assertDontSeeText('Viejo – Rival')->assertSeeTextInOrder(['Opciones marcadas', '1', '7 días']);
    // Nivel: por defecto sin Baja; "Todos" la suma
    $ver('?periodo=7&nivel=todos')->assertSeeTextInOrder(['Opciones marcadas', '2', 'Todos'])->assertSeeText('Más de 1.5');
    // Mercado: solo goles
    $ver('?nivel=todos&tipo=goles')->assertSeeTextInOrder(['Opciones marcadas', '1'])->assertSeeTextInOrder(['Por mercado', 'Goles · Más/Menos de']);
    // Liga: otra liga sin partidos
    $otra = Competition::create(['name' => 'Premier League', 'country' => 'England', 'type' => 'liga', 'active' => true]);
    $ver("?competicion={$otra->id}")->assertSeeText('Todavía no hay partidos jugados con pronóstico en este periodo.');
});

it('últimos partidos: orden de la lista (nivel y sobre lo normal) y casi seguras escondidas, sin cambiar los números', function () {
    // Misma Media-alta: la de más "sobre lo normal" va primero aunque tenga menos %. La casi segura (lo normal 90 %) se esconde.
    $f = ($this->partido)('Sevilla', 'Betis', '2026-12-09 20:00', []);
    $p = $f->predictions()->first();
    foreach ([['goles', 'menos_3.5', 0.72, 0.70], ['1x2', 'local', 0.68, 0.45], ['doble_oportunidad', '1x', 0.95, 0.90], ['goles', 'mas_1.5', 0.80, 0.70]] as [$m, $o, $prob, $usual]) {
        $p->markets()->create(['market' => $m, 'selection' => $o, 'probability' => $prob, 'confidence' => $prob >= 0.75 ? 'alta' : 'media_alta', 'outcome' => 'acierto', 'usual' => $usual]);
    }

    $r = $this->actingAs($this->usuario)->get('/historial')->assertOk()
        ->assertSeeTextInOrder(['Últimos partidos', 'Ocultar casi seguras', 'Sevilla – Betis', 'Más de 1.5', 'Sevilla', '68 %', 'Menos de 3.5']);
    // Solo en las tarjetas (en "Más detalles", las últimas corregidas siguen mostrando todo)
    $tarjetas = fn ($r) => str($r->getContent())->after('>Últimos partidos<')->before('>Más detalles<')->toString();
    expect($tarjetas($r))->not->toContain('Sevilla o Empate');
    // Los números de arriba cuentan la casi segura igual
    $r->assertSeeTextInOrder(['Opciones marcadas', '4']);

    $todas = $this->actingAs($this->usuario)->get('/historial?casi=0')->assertOk()->assertSeeTextInOrder(['Opciones marcadas', '4']);
    expect($tarjetas($todas))->toMatch('/Sevilla – Betis.*Más de 1\.5.*Sevilla o Empate.*Sevilla.*68 %.*Menos de 3\.5/s');
});
