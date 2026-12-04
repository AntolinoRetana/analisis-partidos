<?php

use App\Console\Commands\ExamenAscendidos;
use App\Futbol\Cruzado\FactoresDelEstudio;
use App\Futbol\Examen\AscendidosDelExamen;
use App\Futbol\Examen\MedidasDelExamen;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Team;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

// Premier y Championship de 2021 a 2025. Cada temporada sube a la Premier un equipo X distinto (X1 en 2022, X2 en
// 2023...) y baja el del año anterior. Cinco fijos en cada división.
beforeEach(function () {
    congelarModeloParaPruebas();
    $this->premier = Competition::create(['name' => 'Premier League', 'country' => 'England', 'type' => 'liga', 'csv_code' => 'E0', 'active' => true]);
    $this->championship = Competition::create(['name' => 'Championship', 'country' => 'England', 'type' => 'liga', 'csv_code' => 'E1', 'active' => false]);
    $nuevo = fn ($nombre) => Team::create(['name' => $nombre])->id;
    $fijosP = array_map(fn ($i) => $nuevo("P{$i}"), range(1, 5));
    $fijosC = array_map(fn ($i) => $nuevo("C{$i}"), range(1, 5));
    $this->x = array_map(fn ($i) => $nuevo("X{$i}"), range(0, 5));

    $jugar = function (Competition $liga, int $anio, array $equipos, int $desfase) {
        $temporada = $liga->seasons()->create(['year' => $anio]);
        $dia = 0;

        foreach ($equipos as $i => $local) {
            foreach ($equipos as $j => $visita) {
                if ($local !== $visita) {
                    Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $local, 'away_team_id' => $visita, 'status' => 'FT',
                        'kickoff_at' => Carbon::parse("{$anio}-08-10 15:00")->addDays(4 * $dia + $desfase),
                        'home_goals' => ($i + 2 * $dia) % 4, 'away_goals' => ($j + $dia++) % 3]);
                }
            }
        }
    };

    foreach (range(2021, 2025) as $anio) {
        $k = $anio - 2021;
        $jugar($this->premier, $anio, [...$fijosP, $this->x[$k]], 0);
        // En la Championship: el que sube el año siguiente y el que bajó de la Premier
        $jugar($this->championship, $anio, [...$fijosC, $this->x[$k + 1], ...($k > 0 ? [$this->x[$k - 1]] : [])], 1);
    }
});

it('encuentra las ligas con la división de abajo', function () {
    expect(AscendidosDelExamen::ligas()->map(fn ($x) => [$x[0]->csv_code, $x[1]->csv_code])->all())->toBe([['E0', 'E1']])
        ->and(AscendidosDelExamen::division('SP2'))->toBe(['SP', 2])
        ->and(AscendidosDelExamen::division('new/MEX'))->toBeNull();
});

it('arranca al ascendido con su fuerza de abajo convertida y deja igual el método oficial', function () {
    expect(Artisan::call('examen:ascendidos'))->toBe(0);

    // Un ascendido de abajo por temporada en la Premier
    $equipos = DB::table('examen_ascendidos_equipos')->where('competition_id', $this->premier->id)->orderBy('temporada')->get();
    expect($equipos->pluck('team_id', 'temporada')->all())->toBe([2022 => $this->x[1], 2023 => $this->x[2], 2024 => $this->x[3], 2025 => $this->x[4]])
        ->and($equipos->pluck('origen')->unique()->all())->toBe(['abajo']);

    // Punto de partida = peso × fuerza abajo + (factor de abajo − factor de la Premier)
    $f = app(FactoresDelEstudio::class)->factores();
    $cambio = $f->fuerzaDeLiga($this->premier->id) - $f->fuerzaDeLiga($this->championship->id);
    $e = $equipos->first();
    expect($e->centro_ataque)->toEqualWithDelta($f->peso * $e->ataque_anterior - $cambio, 1e-9)
        ->and($e->centro_defensa)->toEqualWithDelta($f->peso * $e->defensa_anterior - $cambio, 1e-9);

    // 30 partidos por temporada de la Premier, cada uno con su periodo; los ascendidos marcados con su jornada
    $partidos = DB::table('examen_ascendidos')->where('competition_id', $this->premier->id);
    expect((clone $partidos)->count())->toBe(120)
        ->and((clone $partidos)->groupBy('periodo')->selectRaw('periodo, COUNT(*) AS n')->pluck('n', 'periodo')->map(fn ($n) => (int) $n)->all())
        ->toBe(['estudio' => 60, 'examen_1' => 30, 'examen_2' => 30])
        ->and((clone $partidos)->where(fn ($q) => $q->where('origen_local', 'abajo')->orWhere('origen_visita', 'abajo'))->count())->toBe(40)
        ->and((clone $partidos)->where('origen_local', 'abajo')->min('jornada_local'))->toBeGreaterThanOrEqual(1);

    // El oficial es el mismo que corre el examen: con examen:correr guardado, la comprobación da diferencia ~0
    $this->artisan('examen:correr', ['--liga' => $this->premier->id, '--sin-copas' => true])->assertSuccessful();
    Artisan::call('examen:ascendidos');
    expect(Artisan::output())->toMatch('/diferencia máxima en el 1X2 0\.0000[0-9]/')
        ->toContain('=== Equipos nuevos por liga y temporada')
        ->toContain('=== Partidos con un ascendido de la división de abajo')
        ->toContain('jornadas 1-5')
        ->toContain('=== Dijo contra pasó')
        ->toContain('=== Regla "ascendidos"')
        ->toMatch('/Según la regla: (SE ADOPTA|NO SE ADOPTA)/');
});

it('mide con margen agrupado por partido y el Brier de cada partido', function () {
    // Dos partidos con 2 y 1 opciones: 2.5 de 3. Con la misma media en los dos, el margen es 0
    [$media, $se] = MedidasDelExamen::mediaAgrupada([[2.0, 2], [0.5, 1]]);
    expect($media)->toEqualWithDelta(2.5 / 3, 1e-12)
        ->and(MedidasDelExamen::mediaAgrupada([[1.0, 2], [0.5, 1]])[1])->toEqualWithDelta(0.0, 1e-12)
        ->and($se)->toBeGreaterThan(0)
        ->and(MedidasDelExamen::mediaAgrupada([])[0])->toBeNan();

    // Ganó el local 2-1: 1X2 (0.5, 0.3, 0.2) → 0.25 + 0.09 + 0.04; goles: 3 > 1.5 y 2.5, no > 3.5
    $x = ['goles' => [2, 1], 'oficial' => ['1x2' => [0.5, 0.3, 0.2], 'mas' => [0.8, 0.5, 0.2]]];
    expect(ExamenAscendidos::brier1x2($x, 'oficial'))->toEqualWithDelta(0.38, 1e-12)
        ->and(ExamenAscendidos::brierGoles($x, 'oficial'))->toEqualWithDelta((0.04 + 0.25 + 0.04) / 3, 1e-12);
});
