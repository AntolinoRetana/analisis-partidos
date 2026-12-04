<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Team;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

// Liga de 6 equipos con córners y tarjetas: historia (2021), estudio (2022 y 2023) y exámenes (2024 y 2025)
beforeEach(function () {
    $this->liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $this->equipos = collect(range(1, 6))->map(fn ($i) => Team::create(['name' => "Equipo {$i}"]));

    $this->jugar = function (int $anio, ?Closure $marcador = null) {
        $temporada = $this->liga->seasons()->firstOrCreate(['year' => $anio]);
        $dia = 0;

        foreach ($this->equipos as $i => $local) {
            foreach ($this->equipos as $j => $visita) {
                if ($local->isNot($visita)) {
                    [$gl, $gv] = $marcador ? $marcador($dia) : [($i + $dia) % 4, ($j + 2 * $dia) % 3];
                    $f = Fixture::updateOrCreate(
                        ['season_id' => $temporada->id, 'home_team_id' => $local->id, 'away_team_id' => $visita->id],
                        ['kickoff_at' => Carbon::parse("{$anio}-08-15 18:00")->addDays(7 * $dia++), 'status' => 'FT', 'home_goals' => $gl, 'away_goals' => $gv],
                    );
                    $f->stats()->updateOrCreate(['team_id' => $local->id], ['corners' => 5 + $dia % 3, 'yellow_cards' => 2, 'red_cards' => 0]);
                    $f->stats()->updateOrCreate(['team_id' => $visita->id], ['corners' => 3 + $dia % 4, 'yellow_cards' => 1 + $dia % 3, 'red_cards' => 0]);
                }
            }
        }
    };

    foreach (range(2021, 2025) as $anio) {
        ($this->jugar)($anio);
    }
});

function opcionesDelExamen(string $periodo): array
{
    return DB::table('examen_opciones')->where('periodo', $periodo)->orderBy('id')
        ->get(['fixture_id', 'mercado', 'opcion', 'probabilidad', 'nivel'])->map(fn ($o) => (array) $o)->all();
}

it('pronostica estudio y exámenes con el modelo congelado y guarda si cada opción pasó', function () {
    $this->artisan('examen:correr')->assertSuccessful();

    // 30 partidos por temporada: estudio (2 temporadas) y cada examen
    $corridas = DB::table('examen_corridas')->where('competition_id', $this->liga->id)->pluck('partidos', 'periodo')->all();
    expect($corridas)->toBe(['estudio' => 60, 'examen_1' => 30, 'examen_2' => 30])
        ->and(DB::table('examen_corridas')->where('competition_id', $this->liga->id)->value('version'))->toBe('2.6');

    $opciones = DB::table('examen_opciones')->where('variante', 'oficial');
    expect((clone $opciones)->distinct()->pluck('grupo')->all())->toBe(['ajuste'])
        ->and((clone $opciones)->where('mercado', '1x2')->count())->toBe(120 * 3)
        // Los demás mercados: solo el lado de 50 % o más
        ->and((clone $opciones)->where('mercado', '!=', '1x2')->where('probabilidad', '<', 0.5)->count())->toBe(0)
        ->and((clone $opciones)->whereNull('paso')->count())->toBe(0)
        ->and((clone $opciones)->where('mercado', 'like', 'corners_%')->count())->toBeGreaterThan(0)
        // Córners y tarjetas: nunca más de Media
        ->and((clone $opciones)->where('mercado', 'like', 'corners_%')->whereIn('nivel', ['alta', 'media_alta'])->count())->toBe(0);

    // El 1X2 de un partido: las tres opciones suman 1 y pasó una sola
    $f = DB::table('examen_opciones')->where(['periodo' => 'examen_1', 'mercado' => '1x2'])->value('fixture_id');
    $unox2 = DB::table('examen_opciones')->where(['fixture_id' => $f, 'mercado' => '1x2'])->get();
    expect(round($unox2->sum('probabilidad'), 3))->toBe(1.0)
        ->and($unox2->where('paso', true)->count())->toBe(1);
});

it('no vuelve a calcular lo ya hecho con el mismo modelo, salvo con --rehacer', function () {
    $this->artisan('examen:correr', ['--periodo' => ['examen_2']])->assertSuccessful();
    $antes = opcionesDelExamen('examen_2');

    $this->artisan('examen:correr', ['--periodo' => ['examen_2']])->expectsOutputToContain('ya hecho (30 partidos)')->assertSuccessful();
    $this->artisan('examen:correr', ['--periodo' => ['examen_2'], '--rehacer' => true])->assertSuccessful();

    expect(array_map(fn ($o) => array_diff_key($o, ['fixture_id' => 0]), opcionesDelExamen('examen_2')))
        ->toBe(array_map(fn ($o) => array_diff_key($o, ['fixture_id' => 0]), $antes));
});

it('pronostica cada partido solo con partidos anteriores', function () {
    $this->artisan('examen:correr', ['--periodo' => ['examen_1']])->assertSuccessful();
    $antes = opcionesDelExamen('examen_1');

    // Resultados absurdos en 2025: no pueden cambiar nada de 2024
    ($this->jugar)(2025, fn () => [9, 0]);
    $this->artisan('examen:correr', ['--periodo' => ['examen_1'], '--rehacer' => true])->assertSuccessful();

    expect(opcionesDelExamen('examen_1'))->toEqual($antes);
});

it('da lo mismo que el Pronosticador del día a día', function () {
    $this->artisan('examen:correr', ['--periodo' => ['examen_1']])->assertSuccessful();

    expect(Artisan::call('examen:comprobar', ['--partidos' => 30]))->toBe(0)
        ->and(Artisan::output())->toContain('Todas las opciones coinciden');
});

it('no corre con un modelo distinto del congelado', function () {
    config(['modelo.parametros.rho' => -0.2]);

    $this->artisan('examen:correr')->expectsOutputToContain('no es el congelado')->assertFailed();
    expect(DB::table('examen_opciones')->count())->toBe(0);
});
