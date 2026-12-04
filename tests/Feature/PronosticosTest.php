<?php

use App\Futbol\Patrones\DetectorDePatrones;
use App\Futbol\Patrones\MuestraDePatrones;
use App\Futbol\Pronostico\Pronosticador;
use App\Futbol\Pronostico\VersionDelModelo;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\FixtureStat;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\Scorer;
use App\Models\Team;
use App\Services\Operacion\EjecutorDeTareas;
use App\Services\Operacion\TareasProgramadas;
use App\Services\Pronosticos\GuardadorDePronosticos;
use Illuminate\Support\Carbon;

// Liga activa de 6 equipos con dos temporadas jugadas (con córners) y un partido por jugar
beforeEach(function () {
    $this->travelTo('2026-12-01 12:00');
    $this->liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $this->equipos = collect(range(1, 6))->map(fn ($i) => Team::create(['name' => "Equipo {$i}", 'csv_name' => "Equipo {$i}", 'country' => 'Spain']));

    foreach ([2025 => '2025-08-15', 2026 => '2026-08-15'] as $anio => $inicio) {
        $this->temporadas[$anio] = $this->liga->seasons()->create(['year' => $anio, 'current' => $anio === 2026]);
        $dia = 0;

        foreach ($this->equipos as $local) {
            foreach ($this->equipos as $visita) {
                if ($local->is($visita) || ($anio === 2026 && $dia >= 12)) {
                    continue;
                }

                $f = Fixture::create([
                    'season_id' => $this->temporadas[$anio]->id, 'home_team_id' => $local->id, 'away_team_id' => $visita->id,
                    'kickoff_at' => Carbon::parse($inicio)->addDays(4 * $dia++), 'status' => 'FT',
                    // El equipo 1 es el más goleador
                    'home_goals' => $local->id === $this->equipos[0]->id ? 3 : 1, 'away_goals' => $dia % 2,
                ]);
                $f->stats()->create(['team_id' => $local->id, 'corners' => 6, 'yellow_cards' => 2, 'red_cards' => 0]);
                $f->stats()->create(['team_id' => $visita->id, 'corners' => 4, 'yellow_cards' => 2, 'red_cards' => 0]);
            }
        }
    }

    $this->partido = Fixture::create([
        'season_id' => $this->temporadas[2026]->id, 'home_team_id' => $this->equipos[0]->id, 'away_team_id' => $this->equipos[1]->id,
        'kickoff_at' => '2026-12-03 21:00', 'status' => 'NS',
    ]);
    Scorer::create(['season_id' => $this->temporadas[2026]->id, 'team_id' => $this->equipos[0]->id, 'player_id' => 9,
        'player_name' => 'Goleador', 'goals' => 8, 'played' => 6, 'fetched_at' => now()]);
});

test('calcula todos los mercados y anota los datos que faltan', function () {
    $p = app(Pronosticador::class)->pronosticar($this->partido->load('season.competition'), now()->getTimestamp());

    expect($p->modelo)->toBe('liga')
        ->and($p->probabilidad('1x2', 'local') + $p->probabilidad('1x2', 'empate') + $p->probabilidad('1x2', 'visita'))->toEqualWithDelta(1.0, 1e-6)
        ->and($p->probabilidad('1x2', 'local'))->toBeGreaterThan($p->probabilidad('1x2', 'visita'))
        ->and($p->probabilidad('goles', 'mas_2.5') + $p->probabilidad('goles', 'menos_2.5'))->toEqualWithDelta(1.0, 1e-6)
        ->and($p->probabilidad('corners_total', 'mas_9.5'))->not->toBeNull()
        ->and($p->probabilidad('goleador_local', 'Goleador'))->toBeGreaterThan(0.3)
        // Sin remates en los datos, sin goleadores del visitante; nunca hay lesionados ni alineaciones
        ->and($p->faltan)->toContain('remates', 'remates_a_puerta', 'goleadores', 'lesionados', 'alineaciones')
        // Desde la 2.6.1 el árbitro no entra en las tarjetas: no saberlo ya no es un dato que falta
        ->and($p->faltan)->not->toContain('arbitro')
        // Con varios valores, not->toContain pasa si falta uno solo: se revisan de a uno
        ->and($p->faltan)->not->toContain('corners')
        ->and($p->faltan)->not->toContain('tarjetas')
        // Cada equipo juega 10 partidos por temporada: menos de 10 en el último año
        ->and($p->faltan)->toContain('pocos_partidos');

    // Patrones: la muestra del local y sus rachas (el equipo 1 marca 3 en todos sus partidos de casa)
    $patrones = DetectorDePatrones::desdeConfig(MuestraDePatrones::desdeArreglo($p->detalles['patrones']));
    expect($patrones->frecuencia('marca_mas_2.5', 'local', 'casa', 5))->toBe(['pasaron' => 5, 'partidos' => 5])
        ->and($p->detalles['rachas'])->not->toBeEmpty();
});

test('guarda el pronóstico y lo reemplaza hasta que empieza el partido', function () {
    $this->artisan('pronosticos:generar')->expectsOutputToContain('1 pronósticos guardados')->assertSuccessful();
    $filas = PredictionMarket::count();
    $this->artisan('pronosticos:generar')->assertSuccessful();

    $p = Prediction::sole();
    expect(PredictionMarket::count())->toBe($filas)
        ->and($p->model_version)->toBe(config('modelo.version'))
        ->and($p->fingerprint)->toBe(VersionDelModelo::huella())
        ->and($p->data_until->format('Y-m-d H:i'))->toBe('2026-12-01 12:00')
        ->and($p->missing)->toContain('alineaciones')
        ->and($p->details['local']['partidos'])->toBeGreaterThan(0);

    // Ya empezó: queda fijo
    $this->travelTo('2026-12-03 21:01');
    $this->artisan('pronosticos:generar')->expectsOutputToContain('0 pronósticos guardados')->assertSuccessful();
    expect(Prediction::sole()->updated_at->format('Y-m-d'))->toBe('2026-12-01');
    expect(fn () => app(GuardadorDePronosticos::class)->guardar($this->partido,
        app(Pronosticador::class)->pronosticar($this->partido, now()->getTimestamp()), now()))->toThrow(RuntimeException::class);
});

test('una versión nueva del modelo guarda otro pronóstico, sin borrar el anterior', function () {
    $this->artisan('pronosticos:generar')->assertSuccessful();
    $huella = VersionDelModelo::huella();
    $anterior = config('modelo.version');

    config(['modelo.version' => 'prueba', 'modelo.parametros.acercar' => 20.0]);
    $this->artisan('pronosticos:generar')->assertSuccessful();

    expect(Prediction::pluck('model_version')->sort()->values()->all())->toBe([$anterior, 'prueba'])
        ->and(VersionDelModelo::huella())->not->toBe($huella);
});

test('no pronostica ligas inactivas y avisa cuando un equipo no tiene datos', function () {
    $extra = Competition::create(['name' => 'Championship', 'country' => 'England', 'type' => 'liga', 'csv_code' => 'E1']);
    $temporadaExtra = $extra->seasons()->create(['year' => 2026, 'current' => true]);
    Fixture::create(['season_id' => $temporadaExtra->id, 'home_team_id' => $this->equipos[2]->id, 'away_team_id' => $this->equipos[3]->id,
        'kickoff_at' => '2026-12-02 20:00', 'status' => 'NS']);

    $copa = Competition::create(['name' => 'UEFA Champions League', 'country' => 'World', 'type' => 'copa', 'api_football_id' => 2]);
    $amateur = Team::create(['name' => 'Club Amateur']);
    Fixture::create(['season_id' => $copa->seasons()->create(['year' => 2026])->id, 'home_team_id' => $this->equipos[0]->id,
        'away_team_id' => $amateur->id, 'kickoff_at' => '2026-12-03 20:00', 'status' => 'NS']);

    $this->artisan('pronosticos:generar')
        ->expectsOutputToContain('Equipo 1 - Club Amateur: A uno de los dos equipos le faltan partidos de liga recientes.')
        ->expectsOutputToContain('1 pronósticos guardados')
        ->assertSuccessful();

    expect(Prediction::sole()->fixture_id)->toBe($this->partido->id);
});

test('guarda la segunda lectura con xG sin cambiar la probabilidad oficial', function () {
    $this->partido->load('season.competition');
    $sin = app(Pronosticador::class)->pronosticar($this->partido, now()->getTimestamp());

    // El visitante genera mucho más peligro que los goles que marca
    FixtureStat::query()->get()->each(function ($x) {
        $x->update(['xg' => $x->team_id === $this->equipos[1]->id ? 3.0 : 1.0]);
    });
    $con = app(Pronosticador::class)->pronosticar($this->partido, now()->getTimestamp());

    expect($sin->detalles['xg'])->toBeNull()
        ->and($con->detalles['xg']['goles_visita'])->toBeGreaterThan($con->golesVisita)
        ->and($con->mercados)->toEqual($sin->mercados);
});

test('guarda la confianza de cada opción y todos los lados tienen su fila', function () {
    $this->artisan('pronosticos:generar')->assertSuccessful();
    $filas = Prediction::sole()->markets;
    $fila = fn (string $mercado, string $opcion) => $filas->first(fn ($m) => $m->market === $mercado && $m->selection === $opcion);

    expect($fila('goles_local', 'no_marca')->probability)->toEqualWithDelta(1 - $fila('goles_local', 'marca')->probability, 1e-4)
        ->and($fila('goles_visita', 'menos_1.5'))->not->toBeNull()
        ->and($fila('tarjetas_ambos', 'no'))->not->toBeNull()
        // Todas llevan nivel menos el marcador exacto y el doblete
        ->and($filas->whereNull('confidence')->pluck('market')->unique()->values()->all())->toEqualCanonicalizing(['marcador', 'doblete_local'])
        ->and($filas->where('probability', '<', 0.55)->whereNotNull('confidence')->pluck('confidence')->unique()->all())->toBe(['baja']);

    // Las señales se guardan como información, pero no bajan el nivel: con dos en contra, el único motivo es el tope
    // de pocos partidos (esta liga de prueba tiene pocos en el último año)
    $marca = $fila('goles_local', 'marca');
    expect($marca->signals['temporada_local'])->toBe([5, 5, 'favor'])
        ->and($marca->signals['h2h'][2])->toBe('contra')
        ->and($marca->probability)->toBeGreaterThan(0.75)
        ->and([$marca->confidence, $marca->reasons])->toBe(['media_alta', ['tope:pocos_partidos']]);

    // Córners y tarjetas pasan de Media solo en los lados que cumplieron la regla (2.6.1); ambos marcan y "menos de
    // 2.5", nunca (precaución)
    $pueden = fn ($m) => collect(config('confianza.pueden_subir'))->contains(fn ($c) => str_starts_with("{$m->market}:{$m->selection}", $c));
    $altas = $filas->whereIn('confidence', ['alta', 'media_alta']);
    expect($altas->filter(fn ($m) => preg_match('/^(corners|tarjetas)_/', $m->market) && ! $pueden($m)))->toBeEmpty()
        ->and($altas->filter(fn ($m) => $m->market === 'ambos_marcan' || ($m->market === 'goles' && $m->selection === 'menos_2.5')))->toBeEmpty()
        ->and($filas->filter(fn ($m) => $m->confidence === 'media' && in_array('tope:precaucion', $m->reasons ?? [], true))->count()
            + $filas->filter(fn ($m) => in_array('tope:corners', $m->reasons ?? [], true))->count())->toBeGreaterThan(0);
});

test('un cambio en la escala de confianza cambia la huella', function () {
    $huella = VersionDelModelo::huella();
    config(['confianza.en_contra' => 0.2]);

    expect(VersionDelModelo::huella())->not->toBe($huella);
});

test('guarda lo normal en la liga de cada opción', function () {
    // La liga de prueba tiene pocos partidos: se baja el mínimo
    config(['modelo.patrones.normal_minimo' => 10]);
    $this->artisan('pronosticos:generar')->assertSuccessful();
    $p = Prediction::sole();
    $fila = fn (string $mercado, string $opcion) => $p->markets->first(fn ($m) => $m->market === $mercado && $m->selection === $opcion);

    // En la liga de prueba el local siempre marca al menos 1 y el visitante marca en la mitad
    expect($fila('goles_local', 'marca')->usual)->toBe(1.0)
        ->and($fila('goles_visita', 'marca')->usual)->toEqualWithDelta(0.5, 0.05)
        ->and($fila('goles_local', 'marca')->usual + $fila('goles_local', 'no_marca')->usual)->toEqualWithDelta(1.0, 1e-4)
        ->and($p->details['normal']['partidos'])->toBe(42)
        // El goleador no tiene "lo normal"
        ->and($fila('goleador_local', 'Goleador')->usual)->toBeNull();
});

test('al ponerse al día tarde y sin internet guarda los partidos por jugar y salta los que ya empezaron', function () {
    $empezado = Fixture::create([
        'season_id' => $this->temporadas[2026]->id, 'home_team_id' => $this->equipos[2]->id, 'away_team_id' => $this->equipos[3]->id,
        'kickoff_at' => '2026-12-03 19:00', 'status' => 'NS',
    ]);

    // Sin internet: fallan las tareas que bajan datos; pronósticos e historial corren de verdad
    app()->instance(EjecutorDeTareas::class, new class extends EjecutorDeTareas
    {
        public function ejecutar(string $tarea): array
        {
            return in_array($tarea, ['pronosticos:generar', 'historial:marcar'], true) ? parent::ejecutar($tarea) : [false, 'No se pudo conectar.'];
        }
    });

    // La laptop se enciende el 3 a las 20:00 (hora de El Salvador = 02:00 UTC del 4: ya empezó el de las 19:00 UTC)
    $this->travelTo('2026-12-03 20:00');
    $this->artisan('ponerse-al-dia')->assertSuccessful();

    expect(Prediction::where('fixture_id', $this->partido->id)->exists())->toBeTrue()
        ->and(Prediction::where('fixture_id', $empezado->id)->exists())->toBeFalse()
        ->and(app(TareasProgramadas::class)->terminada('pronosticos:generar'))->not->toBeNull()
        ->and(app(TareasProgramadas::class)->terminada('datos:actualizar'))->toBeNull();
});
