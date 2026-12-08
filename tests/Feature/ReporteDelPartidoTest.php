<?php

use App\Jobs\CalcularPronostico;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\OddsReference;
use App\Models\Prediction;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;

// Liga de 4 equipos con una temporada y media jugada y un partido por jugar, ya pronosticado
beforeEach(function () {
    $this->travelTo('2026-12-01 12:00');
    $this->liga = Competition::create(['name' => 'Premier League', 'country' => 'England', 'type' => 'liga', 'csv_code' => 'E0', 'active' => true]);
    $this->equipos = collect(['Arsenal', 'Chelsea', 'Everton', 'Leeds'])->map(fn ($n) => Team::create(['name' => $n, 'csv_name' => $n, 'country' => 'England']));

    foreach ([2025 => '2025-08-15', 2026 => '2026-08-15'] as $anio => $inicio) {
        $this->temporada = $this->liga->seasons()->create(['year' => $anio, 'current' => $anio === 2026, 'starts_on' => $inicio, 'ends_on' => ($anio + 1).'-05-30']);
        $dia = 0;

        foreach ($this->equipos as $local) {
            foreach ($this->equipos as $visita) {
                if ($local->isNot($visita)) {
                    Fixture::create(['season_id' => $this->temporada->id, 'home_team_id' => $local->id, 'away_team_id' => $visita->id,
                        'kickoff_at' => Carbon::parse($inicio)->addDays(7 * $dia++), 'status' => 'FT', 'referee' => 'M Oliver',
                        'home_goals' => $local->name === 'Arsenal' ? 3 : 1, 'away_goals' => $dia % 2]);
                }
            }
        }
    }

    $this->partido = Fixture::create(['season_id' => $this->temporada->id, 'home_team_id' => $this->equipos[0]->id,
        'away_team_id' => $this->equipos[1]->id, 'kickoff_at' => '2026-12-02 20:00', 'status' => 'NS']);
    OddsReference::create(['fixture_id' => $this->partido->id, 'bookmaker' => 'Bet365', 'market' => '1x2', 'selection' => 'local', 'odd' => 1.73, 'source' => 'csv']);
    $this->artisan('pronosticos:generar')->assertSuccessful();

    $this->usuario = User::factory()->create();
    $this->admin = User::factory()->create(['email' => 'admin@example.com']);
    $this->admin->forceFill(['role' => User::ADMIN])->save();
});

it('pide sesión para ver la lista y el reporte', function () {
    $this->get('/dashboard')->assertRedirect('/login');
    $this->get("/partidos/{$this->partido->id}")->assertRedirect('/login');
});

it('lista los próximos partidos con su pronóstico, en hora local y sin cuotas', function () {
    $this->actingAs($this->usuario)->get('/dashboard')
        ->assertOk()
        // 20:00 UTC = 14:00 en El Salvador
        ->assertSeeInOrder(['Premier League', '14:00', 'Arsenal – Chelsea', 'Sin datos de bajas'])
        // Nombra a Bet365 (qué se puede apostar allí), pero nunca muestra su cuota
        ->assertDontSee('Cuota Bet365')
        ->assertDontSee('1.73');
});

it('muestra el reporte con la cuota Bet365 solo como referencia, en su recuadro', function () {
    $this->actingAs($this->usuario)->get("/partidos/{$this->partido->id}")
        ->assertOk()
        // Cabecera; izquierda (resumen, bajas, cómo llegan); centro (confianza); derecha (números y cuotas); más datos
        ->assertSeeInOrder(['Arsenal', 'vs', 'Chelsea', 'Resultado a los 90 minutos', 'Lo que se espera',
            'En resumen', 'El modelo ve favorito a Arsenal', 'Sin datos de bajas: revisa Sofascore', 'Cómo llegan',
            // En el celular, "Lo que se espera" va justo arriba de las opciones
            'Lo que se espera', 'Cuántos se esperan en promedio', 'Confianza por mercado', 'Lo que hay en Bet365', 'Otros datos (', 'Resultado final',
            'Goles · Más/Menos de', 'Marcador más probable',
            'Cuotas de referencia', 'Solo para medir después. El modelo no las usa.', '1.73',
            'Más datos del partido', 'En la tabla', 'Tiros de esquina', 'Goleadores', 'Patrones (información)', 'Datos que faltan', 'Alineaciones'])
        // Solo se muestra: ni comparador ni opinión
        ->assertDontSee('Comparar una cuota')
        ->assertDontSee('la cuota')
        // Sin córners en estos datos
        ->assertSee('Sin datos.')
        // El formulario del árbitro es solo del administrador
        ->assertDontSee('Árbitro (administrador)')
        // Las de nivel Baja, escondidas detrás de un botón
        ->assertSee('Ver también las de nivel Baja (');
});

it('cada opción del reporte tiene su "+" para Mi fold y vuelve al reporte', function () {
    $this->actingAs($this->usuario)->get("/partidos/{$this->partido->id}")
        ->assertSee('Agregar a Mi fold: Resultado final: Arsenal')
        ->assertSee('name="volver_al_reporte"', false);

    $this->actingAs($this->usuario)->post(route('apuestas.fold.agregar', $this->partido), ['opcion' => '1x2|local', 'volver_al_reporte' => 1])
        ->assertRedirect(route('partidos.show', $this->partido))
        ->assertSessionHas('aviso', 'Agregada al fold: Resultado final: Arsenal. Mi fold: 1.');

    // Partido ya empezado: sin el botón
    $this->travelTo('2026-12-02 21:00');
    $this->actingAs($this->usuario)->get("/partidos/{$this->partido->id}")->assertDontSee('Agregar a Mi fold');
});

it('"Lo que se espera" muestra lo guardado en el pronóstico y solo las filas con dato', function () {
    $p = Prediction::sole();
    $sinConteos = $this->actingAs($this->usuario)->get("/partidos/{$this->partido->id}")->getContent();

    // Sin conteos (como en las copas): solo la fila de goles
    expect($sinConteos)->toContain('>Goles</td>')
        ->not->toContain('>Córners</td>')
        ->not->toContain('>Remates al arco</td>');

    $p->update(['details' => [...$p->details, 'conteos' => ['corners' => ['local' => 5.31, 'visita' => 5.2],
        'tarjetas' => ['local' => 2.0, 'visita' => 2.7], 'remates' => ['local' => 13.4, 'visita' => 11.0],
        'remates_a_puerta' => ['local' => 4.6, 'visita' => 3.9]]]]);
    $goles = number_format($p->expected_home + $p->expected_away, 1);

    $this->actingAs($this->usuario)->get("/partidos/{$this->partido->id}")
        ->assertSeeInOrder(['Lo que se espera', 'Total', 'Arsenal', 'Chelsea',
            'Goles', $goles, 'Córners', '10.5', '5.3', '5.2', 'Tarjetas', '4.7', '2.0', '2.7',
            'Remates', '24.4', '13.4', '11.0', 'Remates al arco', '8.5', '4.6', '3.9',
            'Cuántos se esperan en promedio. El % de cada opción dice qué tan seguro es pasar esa línea.']);
});

it('muestra el rango completo de líneas, sin nivel en las que el modelo no guarda, y no guarda nada', function () {
    $filas = Prediction::sole()->markets()->count();

    $this->actingAs($this->usuario)->get("/partidos/{$this->partido->id}")
        ->assertOk()
        ->assertSeeInOrder(['Más datos del partido', 'Goles · todas las líneas',
            'Las líneas sin nivel son solo para ver el rango: el modelo no las ha probado.',
            'Total del partido', '0.5', 'sin nivel', '1.5', '2.5', '3.5', '4.5', 'sin nivel', '5.5',
            // 6 líneas: en el celular se ven 5 y un botón
            'Ver todas las líneas (6)', 'Arsenal', 'Chelsea']);

    expect(Prediction::sole()->markets()->count())->toBe($filas);
});

it('la cuota no cambia el pronóstico', function () {
    $antes = Prediction::sole()->markets()->orderBy('id')->pluck('probability')->all();
    OddsReference::query()->update(['odd' => 9.5]);

    $this->artisan('pronosticos:generar')->assertSuccessful();

    expect(Prediction::sole()->markets()->orderBy('id')->pluck('probability')->all())->toBe($antes);
});

it('por jugar muestra solo la versión vigente; empezado, la más alta guardada antes del inicio', function () {
    $vigente = $this->partido->predictions()->with('markets')->sole();
    // Copia del pronóstico con otra versión, otra hora de guardado y otros goles esperados del local
    $copia = function (string $version, string $guardado, float $local) use ($vigente) {
        $p = $vigente->replicate()->fill(['model_version' => $version, 'expected_home' => $local]);
        $p->forceFill(['created_at' => $guardado, 'updated_at' => $guardado])->save();

        foreach ($vigente->markets as $m) {
            $p->markets()->create($m->only(['market', 'selection', 'probability', 'confidence', 'usual']));
        }
    };
    $goles = fn (float $x) => sprintf('Goles esperados: Arsenal %.1f', $x);

    // Una versión vieja guardada después: no se muestra
    $copia('2.0', '2026-12-01 12:30', 4.4);
    $this->actingAs($this->usuario)->get("/partidos/{$this->partido->id}")->assertOk()
        ->assertSee($goles($vigente->expected_home))->assertDontSee($goles(4.4));

    // Ya jugado: una versión más alta guardada después del inicio tampoco cuenta
    $copia('9.9', '2026-12-02 21:00', 3.3);
    $this->travelTo('2026-12-03 12:00');
    $this->partido->update(['status' => 'FT', 'home_goals' => 1, 'away_goals' => 0]);
    $this->actingAs($this->usuario)->get("/partidos/{$this->partido->id}")->assertOk()
        ->assertSee($goles($vigente->expected_home))->assertDontSee($goles(4.4))->assertDontSee($goles(3.3));
});

it('explica por qué no hay pronóstico', function () {
    Prediction::query()->delete();

    $this->actingAs($this->usuario)->get("/partidos/{$this->partido->id}")
        ->assertOk()->assertSee('Pronóstico en camino')->assertSee('Cuotas de referencia')->assertSee('1.73');
});

it('el administrador elige el árbitro de la lista y se recalcula', function () {
    $ruta = "/partidos/{$this->partido->id}/arbitro";
    $this->actingAs($this->usuario)->patch($ruta, ['arbitro' => 'M Oliver'])->assertForbidden();

    $this->actingAs($this->admin)->patch($ruta, ['arbitro' => 'Michael Oliver'])->assertSessionHasErrors('arbitro');
    expect($this->partido->fresh()->referee)->toBeNull();

    Queue::fake();
    $this->actingAs($this->admin)->patch($ruta, ['arbitro' => 'M Oliver'])->assertSessionHas('aviso');
    expect($this->partido->fresh()->referee)->toBe('M Oliver');
    Queue::assertPushed(CalcularPronostico::class, fn ($j) => $j->partidoId === $this->partido->id);

    // Ya empezado, no se puede cambiar
    $this->travelTo('2026-12-02 21:00');
    $this->actingAs($this->admin)->patch($ruta, ['arbitro' => null])->assertForbidden();
});

it('el administrador ingresa un partido a mano y se pronostica', function () {
    $datos = ['competicion' => $this->liga->id, 'local' => "Everton #{$this->equipos[2]->id}",
        'visita' => "Leeds #{$this->equipos[3]->id}", 'fecha' => '2026-12-03T13:00'];

    $this->actingAs($this->usuario)->get('/admin/partidos/nuevo')->assertForbidden();
    $this->actingAs($this->usuario)->post('/admin/partidos', $datos)->assertForbidden();
    $this->actingAs($this->admin)->get('/admin/partidos/nuevo')->assertOk()->assertSee('Everton #');

    // La cola de pruebas se ejecuta al momento
    $this->actingAs($this->admin)->post('/admin/partidos', $datos)->assertSessionHas('aviso');
    $nuevo = Fixture::where('home_team_id', $this->equipos[2]->id)->where('status', 'NS')->sole();
    expect($nuevo->kickoff_at->format('Y-m-d H:i'))->toBe('2026-12-03 19:00')
        ->and($nuevo->predictions()->count())->toBe(1);

    $this->actingAs($this->admin)->post('/admin/partidos', [...$datos, 'local' => 'Everton'])->assertSessionHasErrors('local');
    $this->actingAs($this->admin)->post('/admin/partidos', [...$datos, 'goles_local' => 1, 'goles_visita' => 0])->assertSessionHasErrors('goles_local');
});

it('ingresar sin marcador no borra un resultado ya guardado', function () {
    $jugado = Fixture::where('season_id', $this->temporada->id)->where('status', 'FT')->orderByDesc('kickoff_at')->first();
    $fecha = $jugado->kickoff_at->copy()->setTimezone('America/El_Salvador')->format('Y-m-d\TH:i');

    $this->actingAs($this->admin)->post('/admin/partidos', ['competicion' => $this->liga->id,
        'local' => "X #{$jugado->home_team_id}", 'visita' => "Y #{$jugado->away_team_id}", 'fecha' => $fecha])->assertSessionHas('aviso');

    expect($jugado->fresh()->only(['status', 'home_goals']))->toBe(['status' => 'FT', 'home_goals' => $jugado->home_goals]);
});

it('una página de liga no cambia con los ajustes de copa; solo "Datos que faltan" cuenta las bajas marcadas', function () {
    $ver = fn () => $this->actingAs($this->usuario)->get("/partidos/{$this->partido->id}")->assertOk()->getContent();
    $html = $ver();

    // Mismas tres columnas, sin la fila de copa ni la línea que junta los conteos
    expect($html)->toContain('grid gap-4 xl:grid-cols-[320px_minmax(0,1fr)_330px] xl:items-start"')
        ->not->toContain('xl:grid-rows-[auto_1fr]')->not->toContain('xl:row-span-2')
        ->not->toContain('data-copa-abajo')->not->toContain('data-conteos-sin-datos')
        ->not->toContain('data-referencia-ligas')->not->toContain('sin datos de copa')
        ->not->toContain('data-en-esta-copa')->not->toContain('data-conteos-copa')->not->toContain('Más de 1.5 goles:')
        // Cada conteo sigue con su tarjeta ("Sin datos." en estos datos) y "Esta temporada" en su lugar
        ->and(substr_count($html, 'Sin datos.'))->toBeGreaterThanOrEqual(4)
        ->and($html)->toContain('Tiros de esquina</h3>')->toContain('Tarjetas (amarillas y rojas)</h3>')
        ->toContain('Remates</h3>')->toContain('Remates al arco</h3>')->toContain('Esta temporada')
        ->toContain('<li>Lesionados y sancionados</li>');

    // Con 2 bajas marcadas a mano
    foreach (['Saka', 'Rice'] as $jugador) {
        $this->partido->absences()->create(['team_id' => $this->equipos[0]->id, 'player_name' => $jugador, 'position' => 'ataque', 'impact' => 'bajo']);
    }
    expect($ver())->toContain('<li>Lesionados y sancionados (marcadas a mano: 2)</li>')
        ->not->toContain('No cuenta las bajas marcadas.');
});
