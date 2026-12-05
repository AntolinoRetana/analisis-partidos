<?php

use App\Futbol\Pronostico\Pronosticador;
use App\Futbol\Pronostico\Pronostico;
use App\Futbol\Pronostico\VersionDelModelo;
use App\Models\Competition;
use App\Models\EsperadoPasado;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\Team;
use App\Services\Presentacion\EsperadosPasados;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;

// "Cómo llegan": lo esperado en partidos pasados, solo con datos de antes y en una tabla aparte
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-10 12:00', 'UTC'));
    $liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $this->temporada = $liga->seasons()->create(['year' => 2026, 'current' => true]);
    $copa = Competition::create(['name' => 'Copa del Rey', 'country' => 'Spain', 'type' => 'copa', 'active' => true]);
    $this->copa = $copa->seasons()->create(['year' => 2026, 'current' => true]);
    $this->partido = fn ($temporada, string $inicio, string $estado = 'FT') => Fixture::create(['season_id' => $temporada->id,
        'home_team_id' => Team::create(['name' => 'Local '.uniqid()])->id, 'away_team_id' => Team::create(['name' => 'Visita '.uniqid()])->id,
        'kickoff_at' => Carbon::parse($inicio, 'UTC'), 'status' => $estado, 'home_goals' => $estado === 'FT' ? 1 : null, 'away_goals' => $estado === 'FT' ? 0 : null]);

    // Pronosticador falso: anota el corte que recibe y devuelve conteos fijos
    $this->cortes = [];
    $prueba = $this;
    app()->bind(Pronosticador::class, fn () => new class($prueba)
    {
        public function __construct(private $prueba) {}

        public function pronosticar(Fixture $partido, int $corte): Pronostico
        {
            $this->prueba->cortes[$partido->id] = $corte;

            return new Pronostico('liga', 1.5, 1.0, [], [], ['conteos' => [
                'corners' => ['local' => 5.0, 'visita' => 4.0], 'tarjetas' => ['local' => 2.0, 'visita' => 2.5],
                'remates' => ['local' => 13.0, 'visita' => 10.0], 'remates_a_puerta' => ['local' => 5.0, 'visita' => 3.5]]]);
        }
    });
});

it('calcula los que no tienen pronóstico, con corte al inicio del día del partido, y no los repite', function () {
    $sin = ($this->partido)($this->temporada, '2026-12-06 20:00');
    // Con pronóstico guardado antes del inicio: se usa ese, no se calcula
    $con = ($this->partido)($this->temporada, '2026-12-07 20:00');
    $p = Prediction::create(['fixture_id' => $con->id, 'model_version' => '2.6', 'fingerprint' => 'x', 'model' => 'liga', 'data_until' => '2026-12-07',
        'expected_home' => 1, 'expected_away' => 1, 'missing' => [], 'details' => ['conteos' => ['corners' => ['local' => 6.0, 'visita' => 5.5]]]]);
    $p->forceFill(['updated_at' => '2026-12-07 06:00'])->save();
    // Copas, partidos por jugar: no
    ($this->partido)($this->copa, '2026-12-05 20:00');
    ($this->partido)($this->temporada, '2026-12-12 20:00', 'NS');

    expect(EsperadosPasados::pendientes()->pluck('id')->all())->toBe([$sin->id]);
    $this->artisan('esperados:pasados')->assertSuccessful();

    // Solo datos de antes: corte = inicio del día del partido (UTC), como en los exámenes
    expect($this->cortes)->toBe([$sin->id => Carbon::parse('2026-12-06 00:00', 'UTC')->getTimestamp()])
        ->and(EsperadosPasados::de($sin->fresh()))->toBe(['corners' => 9.0, 'tarjetas' => 4.5, 'remates' => 23.0, 'remates_a_puerta' => 8.5])
        ->and(EsperadoPasado::first()->model_version)->toBe(config('modelo.version'))
        ->and(EsperadosPasados::de($con->fresh()))->toBe(['corners' => 11.5, 'tarjetas' => null, 'remates' => null, 'remates_a_puerta' => null])
        ->and(EsperadosPasados::pendientes())->toHaveCount(0);

    // Con una versión nueva del modelo, se vuelve a calcular
    config(['modelo.version' => '9.9']);
    expect(EsperadosPasados::pendientes()->pluck('id')->all())->toBe([$sin->id]);
});

it('va aparte: no toca predictions, no cambia la huella y no la leen el historial, el fantasma, dinero_real ni la lista', function () {
    ($this->partido)($this->temporada, '2026-12-06 20:00');
    [$pronosticos, $filas, $huella] = [Prediction::count(), PredictionMarket::count(), VersionDelModelo::huella()];

    EsperadosPasados::llenar();

    expect(EsperadoPasado::count())->toBe(1)
        ->and(Prediction::count())->toBe($pronosticos)
        ->and(PredictionMarket::count())->toBe($filas)
        ->and(VersionDelModelo::huella())->toBe($huella);

    // Solo el reporte la lee ("Cómo llegan"), y el comando que la llena
    foreach (['app/Futbol', 'app/Evaluacion', 'app/Apuestas', 'app/Services/Historial', 'app/Jobs'] as $carpeta) {
        foreach (File::allFiles(base_path($carpeta)) as $archivo) {
            expect(File::get($archivo))->not->toContain('EsperadosPasados')->not->toContain('esperados_pasados')
                ->not->toContain('EsperadoPasado', $archivo->getRelativePathname());
        }
    }

    foreach (['app/Http/Controllers/HistorialController.php', 'resources/views/historial', 'resources/views/partidos/index.blade.php',
        'resources/views/apuestas', 'app/Services/Presentacion/UltimosPartidos.php', 'app/Services/Presentacion/MejoresOpciones.php'] as $ruta) {
        foreach (is_dir(base_path($ruta)) ? File::allFiles(base_path($ruta)) : [new SplFileInfo(base_path($ruta))] as $archivo) {
            expect(File::get($archivo->getPathname()))->not->toContain('EsperadosPasados')->not->toContain('EsperadoPasado')
                ->not->toContain('esperados_pasados');
        }
    }
});
