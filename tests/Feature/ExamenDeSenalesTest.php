<?php

use App\Futbol\Examen\SenalesDelExamen;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Team;
use App\Services\Presentacion\TiposDeMercado;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

// Liga de 6 equipos de 2021 a 2025 con córners y tarjetas, con estudio y exámenes corridos
beforeEach(function () {
    congelarModeloParaPruebas();
    $liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $equipos = collect(range(1, 6))->map(fn ($i) => Team::create(['name' => "Equipo {$i}"]));

    foreach (range(2021, 2025) as $anio) {
        $temporada = $liga->seasons()->create(['year' => $anio]);
        $dia = 0;

        foreach ($equipos as $i => $local) {
            foreach ($equipos as $j => $visita) {
                if ($local->isNot($visita)) {
                    $f = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $local->id, 'away_team_id' => $visita->id,
                        'kickoff_at' => Carbon::parse("{$anio}-08-15 18:00")->addDays(7 * $dia), 'status' => 'FT',
                        'home_goals' => ($i + $dia) % 4, 'away_goals' => ($j + 2 * $dia++) % 3]);
                    $f->stats()->create(['team_id' => $local->id, 'corners' => 5 + $dia % 3, 'yellow_cards' => 2, 'red_cards' => 0]);
                    $f->stats()->create(['team_id' => $visita->id, 'corners' => 3 + $dia % 4, 'yellow_cards' => 1 + $dia % 3, 'red_cards' => 0]);
                }
            }
        }
    }

    $this->artisan('examen:correr')->assertSuccessful();
});

it('recuenta las señales de cada opción y reproduce el nivel con señales que guardó el motor', function () {
    [$opciones, $coinciden] = app(SenalesDelExamen::class)->recontar();

    expect($opciones)->toBe(DB::table('examen_opciones')->where('variante', 'oficial')->whereRaw(SenalesDelExamen::CON_NIVEL)->count())
        ->and($opciones)->toBeGreaterThan(0)
        ->and($coinciden)->toBe($opciones);

    $filas = DB::table('examen_senales')->get();
    expect($filas->every(fn ($f) => strlen($f->lecturas) === 5 && $f->favor === substr_count($f->lecturas, 'F')
        && $f->contra === substr_count($f->lecturas, 'C')))->toBeTrue()
        // Hay señales con muestra en el examen
        ->and($filas->sum('favor') + $filas->sum('contra'))->toBeGreaterThan(0);
});

it('si el recuento se cortó, sigue donde quedó sin repetir lo contado', function () {
    $senales = app(SenalesDelExamen::class);
    [$todas] = $senales->recontar();
    expect($senales->faltan())->toHaveCount(0);

    // Un corte dejó un partido a medias y otro sin contar
    $partidos = DB::table('examen_senales')->distinct()->orderBy('fixture_id')->pluck('fixture_id');
    $medias = DB::table('examen_senales')->where('fixture_id', $partidos[0])->orderBy('examen_opcion_id')->value('examen_opcion_id');
    DB::table('examen_senales')->where('examen_opcion_id', $medias)->delete();
    $sinContar = DB::table('examen_senales')->where('fixture_id', $partidos[1])->count();
    DB::table('examen_senales')->where('fixture_id', $partidos[1])->delete();

    expect($senales->faltan()->all())->toBe([$partidos[0], $partidos[1]]);
    [$ahora, $coinciden] = $senales->recontar();
    $enElPrimero = DB::table('examen_senales')->where('fixture_id', $partidos[0])->count();

    expect($ahora)->toBe($enElPrimero + $sinContar)
        ->and($coinciden)->toBe($ahora)
        ->and(DB::table('examen_senales')->count())->toBe($todas)
        ->and($senales->faltan())->toHaveCount(0);
});

it('mide el Brier con nivel aprendiendo en el estudio y probando en el examen', function () {
    $filas = DB::table('examen_opciones')->where('variante', 'oficial')->whereRaw(SenalesDelExamen::CON_NIVEL)->get()
        ->map(fn ($o) => (array) $o + ['tipo' => TiposDeMercado::de($o->mercado),
            'banda' => $o->probabilidad < 0.65 ? 0 : ($o->probabilidad < 0.75 ? 1 : ($o->probabilidad < 0.85 ? 2 : 3)), 'p' => (float) $o->probabilidad, 'y' => (int) $o->paso]);
    $estudio = $filas->where('periodo', 'estudio');
    $correccion = fn (array $campos) => $estudio->groupBy(fn ($o) => implode('|', array_map(fn ($c) => $o[$c], $campos)))
        ->map(fn ($g) => $g->avg(fn ($o) => $o['y'] - $o['p']));
    $c0 = $correccion(['tipo', 'banda']);
    $ca = $correccion(['tipo', 'banda', 'nivel']);
    $error = fn ($o, $k) => (min(1, max(0, $o['p'] + $k)) - $o['y']) ** 2;
    $examen = $filas->where('periodo', 'examen_1');
    $sinNivel = $examen->sum(fn ($o) => $error($o, $c0["{$o['tipo']}|{$o['banda']}"] ?? 0));
    $conA = $examen->sum(fn ($o) => $error($o, $ca["{$o['tipo']}|{$o['banda']}|{$o['nivel']}"] ?? $c0["{$o['tipo']}|{$o['banda']}"] ?? 0));

    $r = app(SenalesDelExamen::class)->brierConNivel('examen_1');
    expect(array_sum(array_column($r, 'n')))->toEqual($examen->count())
        ->and(array_sum(array_column($r, 's0')))->toEqualWithDelta($sinNivel, 1e-9)
        ->and(array_sum(array_column($r, 'sa')))->toEqualWithDelta($conA, 1e-9);

    // En el estudio, cada partido se prueba una vez (con la otra mitad)
    $r = app(SenalesDelExamen::class)->brierConNivel('estudio');
    expect(array_sum(array_column($r, 'n')))->toEqual($estudio->count());
});

it('muestra los cambios de nivel, las señales, el Brier y el veredicto de la regla', function () {
    expect(Artisan::call('examen:senales'))->toBe(0);
    expect(Artisan::output())->toContain('Cuántas opciones cambian de nivel')
        ->toContain('por tipo de mercado')
        ->toContain('Por qué bajan')
        ->toContain('Temporada del local')
        ->toContain('Bajarían − quedan')
        ->toContain('Calibración por nivel de las dos versiones')
        ->toContain('Brier con la probabilidad corregida')
        ->toContain('Veredicto: las señales');
    // No cambia el modelo ni lo guardado
    expect(config('confianza.senales_bajan'))->toBeFalse();
});
