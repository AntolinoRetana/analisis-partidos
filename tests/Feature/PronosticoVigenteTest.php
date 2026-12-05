<?php

use App\Apuestas\OpcionesParaAnotar;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Team;
use App\Models\User;
use App\Services\Historial\LectorDelHistorial;
use App\Services\Historial\PronosticosEnVivo;
use App\Services\Historial\PronosticoVigente;
use Illuminate\Support\Facades\Artisan;

// Qué pronóstico se muestra y se mide cuando un partido tiene varios (uno por versión del modelo)
beforeEach(function () {
    $this->travelTo('2026-12-01 12:00');
    $liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $temporada = $liga->seasons()->create(['year' => 2026, 'current' => true]);
    $this->usuario = User::factory()->create();

    $this->partido = fn (string $local, string $visita, string $hora, string $estado = 'NS') => Fixture::create([
        'season_id' => $temporada->id, 'home_team_id' => Team::create(['name' => $local])->id,
        'away_team_id' => Team::create(['name' => $visita])->id, 'kickoff_at' => $hora, 'status' => $estado,
        'home_goals' => $estado === 'FT' ? 2 : null, 'away_goals' => $estado === 'FT' ? 0 : null]);

    // Pronóstico de una versión guardado a una hora, con su "más de 2.5" (y si ya se marcó)
    $this->pronostico = function (Fixture $f, string $version, string $guardado, float $prob, ?string $resultado = null) {
        $p = Prediction::create(['fixture_id' => $f->id, 'model_version' => $version, 'fingerprint' => 'x', 'model' => 'liga',
            'data_until' => $guardado, 'expected_home' => 1.5, 'expected_away' => 1.0, 'missing' => [], 'details' => []]);
        $p->forceFill(['created_at' => $guardado, 'updated_at' => $guardado])->save();
        $p->markets()->create(['market' => 'goles', 'selection' => 'mas_2.5', 'probability' => $prob, 'confidence' => 'media',
            'usual' => 0.5, 'outcome' => $resultado]);

        foreach (['local' => 0.48, 'empate' => 0.29, 'visita' => 0.23] as $opcion => $p1x2) {
            $p->markets()->create(['market' => '1x2', 'selection' => $opcion, 'probability' => $p1x2, 'confidence' => 'baja', 'usual' => 0.4]);
        }
        $p->markets()->create(['market' => 'ambos_marcan', 'selection' => 'si', 'probability' => 0.52, 'confidence' => 'baja', 'usual' => 0.5]);

        return $p;
    };
});

it('por jugar: solo el de la versión vigente; si no hay, "Pronóstico en camino" y nada de la versión vieja', function () {
    $vigente = config('modelo.version');
    $con = ($this->partido)('Sevilla', 'Betis', '2026-12-02 20:00');
    // La versión vieja se guardó después: igual no se muestra
    ($this->pronostico)($con, $vigente, '2026-12-01 06:00', 0.61);
    ($this->pronostico)($con, '2.0', '2026-12-01 08:00', 0.91);
    $sin = ($this->partido)('Celta', 'Getafe', '2026-12-02 22:00');
    ($this->pronostico)($sin, '2.6', '2026-12-01 06:00', 0.87);

    expect(PronosticoVigente::de($con->fresh())->model_version)->toBe($vigente)
        ->and(PronosticoVigente::de($sin->fresh()))->toBeNull()
        ->and(OpcionesParaAnotar::pronostico($sin->fresh()))->toBeNull()
        ->and(OpcionesParaAnotar::pronostico($con->fresh())->model_version)->toBe($vigente);

    $this->actingAs($this->usuario)->get('/dashboard?nivel=baja&casi=0')->assertOk()
        ->assertSee('61 %')->assertDontSee('91 %')->assertDontSee('87 %')->assertSee('Pronóstico en camino');
    $this->actingAs($this->usuario)->get("/partidos/{$sin->id}")->assertOk()
        ->assertSee('Pronóstico en camino')->assertDontSee('87 %');

    // Las versiones viejas no se borran: solo dejan de mostrarse
    expect(Prediction::count())->toBe(3);
});

it('ya empezado: el último guardado antes del inicio, de la versión más alta', function () {
    $f = ($this->partido)('Sevilla', 'Betis', '2026-11-30 20:00', 'FT');
    ($this->pronostico)($f, '2.6', '2026-11-30 08:00', 0.55, 'fallo');
    ($this->pronostico)($f, '2.6.1', '2026-11-30 06:00', 0.61, 'acierto');
    // Guardado después del inicio (por ejemplo, el inicio se adelantó): no cuenta
    ($this->pronostico)($f, '2.7', '2026-11-30 21:00', 0.70, 'acierto');

    expect(PronosticoVigente::de($f->fresh())->model_version)->toBe('2.6.1');

    // El total del historial cuenta un solo pronóstico por partido, el mismo
    $total = app(LectorDelHistorial::class)->filas();
    expect($total)->toHaveCount(1)->and($total[0]['version'])->toBe('2.6.1');

    // El fantasma y el avance hacia dinero_real eligen igual
    config(['apuestas.practica_automatica.desde' => '2026-07-01', 'apuestas.practica_automatica.version_minima' => '2.6.1']);
    expect(app(PronosticosEnVivo::class)->ultimos(now())->pluck('model_version', 'fixture_id')->all())->toBe([$f->id => '2.6.1']);
});

it('compara las versiones como versiones: 2.10 va después de 2.9', function () {
    $filas = [(object) ['id' => 1, 'model_version' => '2.10', 'updated_at' => '2026-11-01 00:00:00'],
        (object) ['id' => 2, 'model_version' => '2.9', 'updated_at' => '2026-11-02 00:00:00'],
        (object) ['id' => 3, 'model_version' => '2.10', 'updated_at' => '2026-11-01 05:00:00']];

    // Misma versión: el último guardado
    expect(PronosticoVigente::elegir($filas)->id)->toBe(3)
        ->and(PronosticoVigente::elegir([]))->toBeNull();
});

it('pronosticos:generar mira 7 días por defecto, como la lista', function () {
    expect(Artisan::all()['pronosticos:generar']->getDefinition()->getOption('dias')->getDefault())->toBe('7');
});
