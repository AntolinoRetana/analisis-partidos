<?php

use App\Futbol\Confianza\Nivel;
use App\Futbol\Pronostico\Pronosticador;
use App\Models\Absence;
use App\Models\AbsenceDoubt;
use App\Models\ApiResponse;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Scorer;
use App\Models\SquadPlayer;
use App\Models\Team;
use App\Models\TeamAlias;
use App\Models\User;
use App\Services\Equipos\Plantillas;
use App\Services\Historial\TablasDelHistorial;
use App\Services\Presentacion\JugadoresDeLaBaja;
use App\Services\Pronosticos\GuardadorDePronosticos;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

// Liga de 6 equipos con dos temporadas jugadas y un partido por jugar, con su pronóstico sin bajas
beforeEach(function () {
    $this->travelTo('2026-12-01 12:00');
    $liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $equipos = collect(range(1, 6))->map(fn ($i) => Team::create(['name' => "Equipo {$i}", 'csv_name' => "Equipo {$i}", 'country' => 'Spain']));

    foreach ([2025 => '2025-08-15', 2026 => '2026-08-15'] as $anio => $inicio) {
        $temporada = $liga->seasons()->create(['year' => $anio, 'current' => $anio === 2026]);
        $dia = 0;

        foreach ($equipos as $local) {
            foreach ($equipos as $visita) {
                if ($local->is($visita) || ($anio === 2026 && $dia >= 12)) {
                    continue;
                }

                $f = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $local->id, 'away_team_id' => $visita->id,
                    'kickoff_at' => Carbon::parse($inicio)->addDays(4 * $dia++), 'status' => 'FT',
                    'home_goals' => $local->id === $equipos[0]->id ? 3 : 1, 'away_goals' => $dia % 2]);
                $f->stats()->create(['team_id' => $local->id, 'corners' => 6, 'yellow_cards' => 2, 'red_cards' => 0]);
                $f->stats()->create(['team_id' => $visita->id, 'corners' => 4, 'yellow_cards' => 2, 'red_cards' => 0]);
            }
        }
    }

    $this->partido = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $equipos[0]->id,
        'away_team_id' => $equipos[1]->id, 'kickoff_at' => '2026-12-03 21:00', 'status' => 'NS']);

    // Goleador: 8 G de 12 G+A del equipo (66.7 %); Segundo: 2 G + 2 A
    foreach ([['Goleador', 8, null], ['Segundo', 2, 2]] as $i => [$nombre, $goles, $asistencias]) {
        Scorer::create(['season_id' => $temporada->id, 'team_id' => $equipos[0]->id, 'player_id' => $i + 1,
            'player_name' => $nombre, 'goals' => $goles, 'assists' => $asistencias, 'played' => 6, 'fetched_at' => now()]);
    }

    $ahora = now()->startOfMinute();
    app(GuardadorDePronosticos::class)->guardar($this->partido, app(Pronosticador::class)->pronosticar($this->partido->load('season.competition'), $ahora->getTimestamp()), $ahora);
    $this->sinBajas = Prediction::with('markets')->first();
    $this->sinBajasPorOpcion = $this->sinBajas->markets->keyBy(fn ($m) => "{$m->market}|{$m->selection}");

    $this->admin = User::factory()->create();
    $this->admin->forceFill(['role' => User::ADMIN])->save();
    $this->marcar = fn (array $datos) => $this->actingAs($this->admin)->post("/partidos/{$this->partido->id}/bajas", $datos);
});

it('una baja clave baja los goles, quita al jugador del goleador, baja un nivel todo y guarda la probabilidad sin la baja', function () {
    ($this->marcar)(['equipo' => 'local', 'jugador' => 'Goleador', 'puesto' => 'ataque', 'impacto' => ''])->assertSessionHasNoErrors();

    $p = Prediction::with('markets')->first();
    $opcion = fn (string $m, string $o) => $p->markets->first(fn ($x) => $x->market === $m && $x->selection === $o);
    $antes = fn (string $m, string $o) => $this->sinBajasPorOpcion["{$m}|{$o}"];

    // 66.7 % × 0.5 = 33 %: tope de 30 %
    expect($p->absences)->toBe('con_bajas')
        ->and($p->expected_home)->toEqualWithDelta($this->sinBajas->expected_home * 0.70, 0.002)
        ->and($p->expected_away)->toBe($this->sinBajas->expected_away)
        ->and($opcion('1x2', 'local')->probability)->toBeLessThan($antes('1x2', 'local')->probability)
        ->and($opcion('1x2', 'local')->probability_base)->toBe($antes('1x2', 'local')->probability)
        // Córners: no cambian ni guardan probabilidad sin bajas
        ->and($opcion('corners_total', 'mas_9.5')->probability)->toBe($antes('corners_total', 'mas_9.5')->probability)
        ->and($opcion('corners_total', 'mas_9.5')->probability_base)->toBeNull()
        // El goleador sale; el compañero hace una parte mayor de los goles que quedan
        ->and($opcion('goleador_local', 'Goleador'))->toBeNull()
        ->and($opcion('doblete_local', 'Goleador'))->toBeNull()
        ->and($opcion('goleador_local', 'Segundo')->probability)->toBeGreaterThan($antes('goleador_local', 'Segundo')->probability)
        ->and($opcion('goleador_local', 'Segundo')->probability_base)->toBe($antes('goleador_local', 'Segundo')->probability)
        ->and($p->details['bajas']['clave'])->toBe(['Goleador']);

    // Todas las opciones con nivel bajan uno respecto de su nivel con la nueva probabilidad (córners: misma probabilidad)
    $corners = $opcion('corners_total', 'mas_9.5');
    $nivelAntes = Nivel::from($antes('corners_total', 'mas_9.5')->confidence);
    expect($corners->confidence)->toBe($nivelAntes->unoMenos()->value);

    if ($nivelAntes !== Nivel::Baja) {
        expect($corners->reasons)->toContain('baja_clave');
    }

    $this->actingAs($this->admin)->get("/partidos/{$this->partido->id}")->assertOk()
        ->assertSee('Goleador')->assertSee('CLAVE')->assertSee('Baja clave: la confianza');
});

it('un defensa de impacto alto sube los goles del rival y no se marca sin impacto', function () {
    ($this->marcar)(['equipo' => 'visita', 'jugador' => 'Central', 'confirmar' => 1, 'puesto' => 'defensa'])->assertSessionHasErrors('impacto');
    // Atacante que no está en la tabla de goleadores: también hay que elegir el impacto
    ($this->marcar)(['equipo' => 'local', 'jugador' => 'Mediocampista', 'confirmar' => 1, 'puesto' => 'ataque'])->assertSessionHasErrors('impacto');
    expect(Absence::count())->toBe(0);

    ($this->marcar)(['equipo' => 'visita', 'jugador' => 'Central', 'confirmar' => 1, 'puesto' => 'defensa', 'impacto' => 'alto'])->assertSessionHasNoErrors();
    $p = Prediction::first();

    expect($p->expected_home)->toEqualWithDelta($this->sinBajas->expected_home * 1.12, 0.002)
        ->and($p->expected_away)->toBe($this->sinBajas->expected_away);
});

it('una baja de impacto bajo no es clave: la confianza no baja por ella', function () {
    ($this->marcar)(['equipo' => 'local', 'jugador' => 'Mediocampista', 'confirmar' => 1, 'puesto' => 'ataque', 'impacto' => 'bajo'])->assertSessionHasNoErrors();
    $p = Prediction::with('markets')->first();

    expect($p->expected_home)->toEqualWithDelta($this->sinBajas->expected_home * 0.97, 0.002)
        ->and($p->details['bajas']['clave'])->toBe([])
        ->and($p->markets->filter(fn ($m) => in_array('baja_clave', $m->reasons ?? [], true)))->toBeEmpty();
});

it('quitar la baja vuelve al pronóstico sin bajas', function () {
    ($this->marcar)(['equipo' => 'local', 'jugador' => 'Goleador', 'puesto' => 'ataque']);
    $baja = Absence::first();
    $this->actingAs($this->admin)->delete("/partidos/{$this->partido->id}/bajas/{$baja->id}")->assertSessionHasNoErrors();

    $p = Prediction::with('markets')->first();

    expect($p->absences)->toBe('sin_revisar')
        ->and($p->expected_home)->toBe($this->sinBajas->expected_home)
        ->and($p->markets->whereNotNull('probability_base'))->toBeEmpty();
});

it('"Bajas revisadas" cambia el aviso y no cambia ninguna probabilidad', function () {
    $this->actingAs($this->admin)->get("/partidos/{$this->partido->id}")->assertSee('Sin datos de bajas');
    $this->actingAs($this->admin)->post("/partidos/{$this->partido->id}/bajas-revisadas")->assertSessionHasNoErrors();

    $p = Prediction::with('markets')->first();

    expect($p->absences)->toBe('revisadas')
        ->and($p->markets->pluck('probability')->all())->toBe($this->sinBajas->markets->pluck('probability')->all());

    $this->actingAs($this->admin)->get("/partidos/{$this->partido->id}")->assertSee('Bajas revisadas: sin novedades')->assertDontSee('Sin datos de bajas');

    // El recálculo de la mañana lo mantiene
    $ahora = now()->startOfMinute();
    app(GuardadorDePronosticos::class)->guardar($this->partido, app(Pronosticador::class)->pronosticar($this->partido->fresh('season.competition'), $ahora->getTimestamp()), $ahora);
    expect(Prediction::first()->absences)->toBe('revisadas');
});

it('después del inicio las bajas no se pueden cambiar', function () {
    $this->travelTo('2026-12-03 21:00');

    ($this->marcar)(['equipo' => 'visita', 'jugador' => 'Central', 'confirmar' => 1, 'puesto' => 'defensa', 'impacto' => 'alto'])->assertForbidden();
    $this->actingAs($this->admin)->post("/partidos/{$this->partido->id}/bajas-revisadas")->assertForbidden();

    expect(Absence::count())->toBe(0)->and(Prediction::first()->absences)->toBe('sin_revisar');
});

it('solo el administrador marca bajas', function () {
    $this->actingAs(User::factory()->create())->post("/partidos/{$this->partido->id}/bajas",
        ['equipo' => 'visita', 'jugador' => 'Central', 'confirmar' => 1, 'puesto' => 'defensa', 'impacto' => 'alto'])->assertForbidden();

    expect(Absence::count())->toBe(0);
});

it('si el pronóstico no se puede recalcular, la baja no se guarda', function () {
    $falla = Mockery::mock(GuardadorDePronosticos::class);
    $falla->shouldReceive('guardar')->andThrow(new RuntimeException('El partido ya empezó: su pronóstico no se cambia.'));
    app()->instance(GuardadorDePronosticos::class, $falla);

    ($this->marcar)(['equipo' => 'visita', 'jugador' => 'Central', 'confirmar' => 1, 'puesto' => 'defensa', 'impacto' => 'alto'])->assertSessionHasErrors('bajas');

    expect(Absence::count())->toBe(0);
});

it('el historial compara con ajuste contra sin ajuste y revisados contra no revisados', function () {
    $fila = fn (int $partido, float $p, int $paso, ?float $sin, string $bajas) => ['partido' => $partido, 'p' => $p, 'paso' => $paso,
        'sin_bajas' => $sin, 'bajas' => $bajas, 'nivel' => 'alta', 'usual' => null, 'mercado' => 'goles', 'version' => '2.4', 'liga' => 'La Liga'];
    $filas = [$fila(1, 0.6, 0, 0.8, 'con_bajas'), $fila(2, 0.7, 1, 0.6, 'con_bajas'), $fila(3, 0.8, 1, null, 'revisadas'), $fila(4, 0.8, 0, null, 'sin_revisar')];
    $t = new TablasDelHistorial([0, 0.10, 0.20], 30);

    $ajuste = $t->ajustePorBajas($filas);
    $revision = $t->porRevision($filas);

    expect($ajuste['opciones'])->toBe(2)
        ->and($ajuste['modelo'])->toEqualWithDelta((0.36 + 0.09) / 2, 1e-9)
        ->and($ajuste['normal'])->toEqualWithDelta((0.64 + 0.16) / 2, 1e-9)
        ->and($revision['con_bajas']['opciones'])->toBe(2)
        ->and($revision['revisadas']['paso'])->toEqual(1)
        ->and($revision['sin_revisar']['paso'])->toEqual(0);
});

// Plantillas (2026-12-06): elegir al jugador de una lista. Solo cambia cómo se elige; el cálculo es el mismo.
function plantillaDePrueba(int $equipo, array $jugadores): void
{
    foreach ($jugadores as [$id, $nombre, $pos]) {
        SquadPlayer::create(['team_id' => $equipo, 'source_id' => $id, 'name' => $nombre, 'position' => $pos, 'fetched_at' => now()]);
    }
}

it('elegir un jugador de la plantilla da el mismo pronóstico que escribir su nombre exacto', function () {
    $local = $this->partido->home_team_id;
    // En la plantilla se llama distinto que en la tabla de goleadores: se guarda el nombre de la tabla (mismo id)
    plantillaDePrueba($local, [[1, 'El Goleador', 'DEL'], [2, 'Segundo', 'MED'], [50, 'Portero Uno', 'POR']]);
    $foto = fn () => Prediction::with('markets')->latest('id')->first()->markets
        ->mapWithKeys(fn ($m) => ["{$m->market}|{$m->selection}" => [$m->probability, $m->confidence]])->all();

    ($this->marcar)(['equipo' => 'local', 'jugador' => 'El Goleador', 'jugador_id' => 1, 'puesto' => 'ataque'])->assertSessionHasNoErrors();
    expect(Absence::sole()->player_name)->toBe('Goleador');
    $deLaLista = $foto();

    $this->actingAs($this->admin)->delete("/partidos/{$this->partido->id}/bajas/".Absence::sole()->id);
    ($this->marcar)(['equipo' => 'local', 'jugador' => 'Goleador', 'puesto' => 'ataque'])->assertSessionHasNoErrors();

    expect($foto())->toBe($deLaLista)->and($deLaLista)->not->toBe($this->sinBajasPorOpcion->map(fn ($m) => [$m->probability, $m->confidence])->all());

    // Un jugador que no es de ese equipo no se acepta
    ($this->marcar)(['equipo' => 'visita', 'jugador' => 'El Goleador', 'jugador_id' => 1, 'puesto' => 'ataque'])
        ->assertSessionHasErrors(['jugador' => 'Ese jugador no está en la plantilla del equipo.']);
});

it('"Duda" solo se muestra: no cambia el pronóstico ni lo recalcula', function () {
    $antes = Prediction::count();
    ($this->marcar)(['equipo' => 'local', 'jugador' => 'Goleador', 'marca' => 'duda', 'puesto' => 'ataque'])
        ->assertSessionHas('aviso', 'Goleador en duda: solo se muestra, el pronóstico no cambia.');

    $p = Prediction::with('markets')->latest('id')->first();
    expect(Prediction::count())->toBe($antes)->and(Absence::count())->toBe(0)
        ->and(AbsenceDoubt::sole()->player_name)->toBe('Goleador')
        ->and($p->markets->mapWithKeys(fn ($m) => ["{$m->market}|{$m->selection}" => $m->probability])->all())
        ->toBe($this->sinBajasPorOpcion->map->probability->all());

    // Se ve como chip ámbar en el reporte y en la tarjeta de la lista
    $this->actingAs($this->admin)->get("/partidos/{$this->partido->id}")->assertSee('Goleador ⚠️');
    $this->actingAs($this->admin)->get('/dashboard')->assertSee('Goleador ⚠️');

    // Si después se marca de baja, deja de estar en duda
    ($this->marcar)(['equipo' => 'local', 'jugador' => 'Goleador', 'puesto' => 'ataque'])->assertSessionHasNoErrors();
    expect(AbsenceDoubt::count())->toBe(0);
    $this->actingAs($this->admin)->get('/dashboard')->assertSee('Goleador ❌');

    // El pronóstico no lee dudas ni plantillas
    foreach (File::allFiles(app_path('Futbol')) as $archivo) {
        expect($archivo->getContents())->not->toMatch('/AbsenceDoubt|absence_doubts|SquadPlayer|squad_players|JugadoresDeLaBaja/');
    }
});

it('con plantilla sale el buscador y "Ver plantilla"; sin plantilla, el campo de texto de siempre', function () {
    $this->actingAs($this->admin)->get("/partidos/{$this->partido->id}")
        ->assertSee('list="jugadores-local"', false)->assertDontSee('Ver plantilla');

    plantillaDePrueba($this->partido->home_team_id, [[1, 'Goleador', 'DEL'], [50, 'Portero Uno', 'POR'], [51, 'Central Uno', 'DEF']]);
    $this->actingAs($this->admin)->get("/partidos/{$this->partido->id}")
        ->assertSee('Ver plantilla (3)')->assertSee('Porteros (1)')->assertSee('66.7 % G+A')
        ->assertDontSee('list="jugadores-local"', false)->assertSee('list="jugadores-visita"', false);
});

it('un nombre escrito que no está en la tabla de goleadores no se guarda en silencio: sugiere el más parecido', function () {
    ($this->marcar)(['equipo' => 'local', 'jugador' => 'goleadór', 'puesto' => 'ataque'])
        ->assertSessionHasErrors(['jugador' => 'No está en la tabla de goleadores. ¿Quisiste decir Goleador?'])
        ->assertSessionHas('sugerencia', ['lado' => 'local', 'escrito' => 'goleadór', 'nombre' => 'Goleador']);
    expect(Absence::count())->toBe(0);

    // "Usar Goleador": cuenta por su parte, igual que escribirlo bien
    ($this->marcar)(['equipo' => 'local', 'jugador' => 'goleadór', 'usar' => 'Goleador', 'puesto' => 'ataque'])->assertSessionHasNoErrors();
    expect(Absence::sole()->player_name)->toBe('Goleador');

    expect(JugadoresDeLaBaja::sugerencia('kane', ['Harry Kane', 'Alphonso Davies']))->toBe('Harry Kane')
        ->and(JugadoresDeLaBaja::sugerencia('Muller', ['Thomas Müller', 'Harry Kane']))->toBe('Thomas Müller')
        ->and(JugadoresDeLaBaja::sugerencia('Zzzz', ['Harry Kane']))->toBeNull();
});

it('la descarga de plantillas guarda solo nombre, posición y equipo, sigue los fichajes y avisa de una baja que se fue', function () {
    [$local, $visita] = [$this->partido->home_team_id, $this->partido->away_team_id];
    TeamAlias::create(['source' => 'football_data_org', 'external_id' => '10', 'name' => 'Equipo 1 FC', 'team_id' => $local, 'status' => 'auto']);
    TeamAlias::create(['source' => 'football_data_org', 'external_id' => '20', 'name' => 'Equipo 2 FC', 'team_id' => $visita, 'status' => 'auto']);
    $jugador = fn (int $id, string $pos) => ['id' => $id, 'name' => "Jugador {$id}", 'position' => $pos, 'dateOfBirth' => '2000-01-01', 'nationality' => 'Spain'];
    $plantilla = fn (int $desde, int $n) => array_map(fn ($i) => $jugador($i, ['Goalkeeper', 'Defence', 'Midfield', 'Offence', 'Centre-Back', ''][$i % 6]), range($desde, $desde + $n - 1));
    $respuesta = ['teams' => [
        ['id' => 10, 'name' => 'Equipo 1 FC', 'squad' => $plantilla(100, 12)],
        ['id' => 20, 'name' => 'Equipo 2 FC', 'squad' => $plantilla(200, 12)],
        ['id' => 30, 'name' => 'Sin Emparejar FC', 'squad' => $plantilla(300, 12)],
        ['id' => 10, 'name' => 'Equipo 1 FC', 'squad' => []],
    ]];
    $r = app(Plantillas::class)->guardar($respuesta);

    expect([$r['equipos'], $r['jugadores'], $r['sin_emparejar'], $r['incompletas']])->toBe([2, 24, ['Sin Emparejar FC'], ['Equipo 1 FC']])
        ->and(SquadPlayer::where('team_id', $local)->count())->toBe(12)
        ->and(SquadPlayer::where('source_id', 100)->first()->only(['name', 'position', 'shirt_number']))->toBe(['name' => 'Jugador 100', 'position' => 'DEF', 'shirt_number' => null])
        ->and(SquadPlayer::whereIn('source_id', [101, 102, 103, 104, 105])->orderBy('source_id')->pluck('position')->all())
        ->toBe([null, 'POR', 'DEF', 'MED', 'DEL'])
        ->and(Schema::getColumnListing('squad_players'))->not->toContain('date_of_birth')->not->toContain('nationality');

    // Baja de un jugador de la plantilla; en enero se va al otro equipo
    ($this->marcar)(['equipo' => 'local', 'jugador' => 'Jugador 101', 'jugador_id' => 101, 'puesto' => 'defensa', 'impacto' => 'medio'])->assertSessionHasNoErrors();
    $enero = ['teams' => [
        ['id' => 10, 'name' => 'Equipo 1 FC', 'squad' => array_values(array_filter($plantilla(100, 12), fn ($j) => $j['id'] !== 101))],
        ['id' => 20, 'name' => 'Equipo 2 FC', 'squad' => [...$plantilla(200, 12), $jugador(101, 'Defence')]],
    ]];
    $r = app(Plantillas::class)->guardar($enero);
    expect($r['cambiaron'])->toBe(1)->and(SquadPlayer::where('source_id', 101)->value('team_id'))->toBe($visita)
        ->and(Plantillas::fueraDeLaPlantilla()->pluck('jugador')->all())->toBe(['Jugador 101'])
        // La baja sigue contando: solo se avisa
        ->and(Absence::sole()->player_name)->toBe('Jugador 101');
    $this->actingAs($this->admin)->get("/partidos/{$this->partido->id}")->assertSee('Jugador 101 ya no está en la plantilla de su equipo');
});

it('plantillas:actualizar hace una consulta por competición, no guarda la respuesta cruda y no repite las de hoy', function () {
    config(['services.football_data_org.key' => 'clave-de-prueba', 'fuentes.plantillas.codigos' => ['CL', 'PL']]);
    Http::fake(['*/competitions/*/teams' => Http::response(['teams' => []])]);

    $this->artisan('plantillas:actualizar')->assertSuccessful()->expectsOutputToContain('CL: 0 equipos');
    $this->artisan('plantillas:actualizar')->assertSuccessful()->expectsOutputToContain('PL: ya se descargó hoy.');

    Http::assertSentCount(2);
    expect(ApiResponse::where('key', 'like', '%teams%')->count())->toBe(0)
        ->and(DB::table('api_usage')->where('api', 'football-data-org')->value('requests'))->toBe(2);
});

// Varias bajas en el mismo partido (2026-12-07): cada una es su propia fila y el ajuste las suma
it('dos bajas del mismo equipo (de la plantilla y escrita a mano) quedan las dos y el ajuste las suma con su tope', function () {
    $local = $this->partido->home_team_id;
    plantillaDePrueba($local, [[1, 'Goleador', 'DEL'], [2, 'Segundo', 'MED']]);

    // Segundo (de la lista): 4 de 12 G+A × 0.5 = 16.7 %; Mediocampista (a mano), impacto medio: 7 %
    ($this->marcar)(['equipo' => 'local', 'jugador' => 'Segundo', 'jugador_id' => 2, 'puesto' => 'ataque'])->assertSessionHasNoErrors();
    ($this->marcar)(['equipo' => 'local', 'jugador' => 'Mediocampista', 'confirmar' => 1, 'puesto' => 'ataque', 'impacto' => 'medio'])->assertSessionHasNoErrors();

    $p = Prediction::first();
    expect(Absence::orderBy('id')->pluck('player_name')->all())->toBe(['Segundo', 'Mediocampista'])
        ->and(collect($p->details['bajas']['jugadores'])->pluck('nombre')->all())->toBe(['Segundo', 'Mediocampista'])
        ->and($p->expected_home)->toEqualWithDelta($this->sinBajas->expected_home * (1 - 4 / 12 * 0.5 - 0.07), 0.002);

    // Con el goleador también: 33.3 + 16.7 + 7 = 57 %, el tope deja 30 %
    ($this->marcar)(['equipo' => 'local', 'jugador' => 'Goleador', 'jugador_id' => 1, 'puesto' => 'ataque'])->assertSessionHasNoErrors();
    expect(Absence::count())->toBe(3)
        ->and(Prediction::first()->expected_home)->toEqualWithDelta($this->sinBajas->expected_home * 0.70, 0.002);

    // Los dos chips en el reporte y en la tarjeta de la lista
    $this->actingAs($this->admin)->get("/partidos/{$this->partido->id}")->assertSeeInOrder(['Segundo ❌', 'Mediocampista ❌', 'Goleador ❌']);
    $this->actingAs($this->admin)->get('/dashboard')->assertSeeInOrder(['Segundo ❌', 'Mediocampista ❌', 'Goleador ❌']);
});

it('una baja en cada equipo: cada una cambia los goles de su lado', function () {
    ($this->marcar)(['equipo' => 'local', 'jugador' => 'Segundo', 'puesto' => 'ataque'])->assertSessionHasNoErrors();
    ($this->marcar)(['equipo' => 'visita', 'jugador' => 'Central', 'confirmar' => 1, 'puesto' => 'defensa', 'impacto' => 'alto'])->assertSessionHasNoErrors();

    $p = Prediction::first();
    // Local: −16.7 % de ataque y ×1.12 por el defensa que le falta al rival
    expect(Absence::count())->toBe(2)
        ->and($p->expected_home)->toEqualWithDelta($this->sinBajas->expected_home * (1 - 4 / 12 * 0.5) * 1.12, 0.002)
        ->and($p->expected_away)->toBe($this->sinBajas->expected_away);
});

it('una baja y una duda del mismo equipo conviven, y la duda no entra al cálculo', function () {
    ($this->marcar)(['equipo' => 'local', 'jugador' => 'Segundo', 'puesto' => 'ataque'])->assertSessionHasNoErrors();
    $conLaBaja = Prediction::first()->expected_home;
    ($this->marcar)(['equipo' => 'local', 'jugador' => 'Goleador', 'marca' => 'duda', 'puesto' => 'ataque'])->assertSessionHasNoErrors();

    expect(Absence::sole()->player_name)->toBe('Segundo')
        ->and(AbsenceDoubt::sole()->player_name)->toBe('Goleador')
        ->and(Prediction::first()->expected_home)->toBe($conLaBaja);
    $this->actingAs($this->admin)->get("/partidos/{$this->partido->id}")->assertSeeInOrder(['Segundo ❌', 'Goleador ⚠️']);
});

it('quitar una baja no borra las otras', function () {
    ($this->marcar)(['equipo' => 'local', 'jugador' => 'Segundo', 'puesto' => 'ataque']);
    ($this->marcar)(['equipo' => 'local', 'jugador' => 'Mediocampista', 'confirmar' => 1, 'puesto' => 'ataque', 'impacto' => 'medio']);
    ($this->marcar)(['equipo' => 'local', 'jugador' => 'Goleador', 'marca' => 'duda', 'puesto' => 'ataque']);
    $segundo = Absence::where('player_name', 'Segundo')->sole();

    $this->actingAs($this->admin)->from("/partidos/{$this->partido->id}")
        ->delete("/partidos/{$this->partido->id}/bajas/{$segundo->id}")
        ->assertRedirect("/partidos/{$this->partido->id}#bajas");

    expect(Absence::pluck('player_name')->all())->toBe(['Mediocampista'])
        ->and(AbsenceDoubt::sole()->player_name)->toBe('Goleador')
        ->and(Prediction::first()->expected_home)->toEqualWithDelta($this->sinBajas->expected_home * 0.93, 0.002);
});

it('una baja que no se guarda deja las de antes igual y avisa en la tarjeta de Bajas', function () {
    ($this->marcar)(['equipo' => 'local', 'jugador' => 'Segundo', 'puesto' => 'ataque'])->assertSessionHasNoErrors();
    // Atacante fuera de la tabla de goleadores sin impacto: no se guarda
    $this->actingAs($this->admin)->from("/partidos/{$this->partido->id}")
        ->post("/partidos/{$this->partido->id}/bajas", ['equipo' => 'local', 'jugador' => 'Mediocampista', 'confirmar' => 1, 'puesto' => 'ataque'])
        ->assertRedirect("/partidos/{$this->partido->id}#bajas")->assertSessionHasErrors('impacto');

    expect(Absence::sole()->player_name)->toBe('Segundo');
    $this->actingAs($this->admin)->get("/partidos/{$this->partido->id}")
        ->assertSee('id="bajas"', false)->assertSee('Segundo ❌')
        ->assertSee('confirm(', false);
});
