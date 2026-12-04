<?php

use App\Evaluacion\ComparacionConBet365;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Team;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

// Liga de 6 equipos (2021 a 2024) con examen 1 corrido y cuotas Bet365 en sus partidos de 2024
beforeEach(function () {
    congelarModeloParaPruebas();
    $liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $equipos = collect(range(1, 6))->map(fn ($i) => Team::create(['name' => "Equipo {$i}"]));

    foreach (range(2021, 2024) as $anio) {
        $temporada = $liga->seasons()->create(['year' => $anio]);
        $dia = 0;

        foreach ($equipos as $i => $local) {
            foreach ($equipos as $j => $visita) {
                if ($local->isNot($visita)) {
                    Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $local->id, 'away_team_id' => $visita->id,
                        'kickoff_at' => Carbon::parse("{$anio}-08-15 18:00")->addDays(7 * $dia), 'status' => 'FT',
                        'home_goals' => ($i + $dia) % 4, 'away_goals' => ($j + 2 * $dia++) % 3]);
                }
            }
        }
    }

    $this->artisan('examen:correr', ['--periodo' => ['examen_1'], '--sin-copas' => true])->assertSuccessful();

    // Cuotas con margen: local 2.0, empate 3.4, visita 3.6; más 1.8, menos 2.0. Un partido sin cuota de 2.5.
    $this->partidos = DB::table('examen_opciones')->distinct()->pluck('fixture_id');

    foreach ($this->partidos as $n => $id) {
        $cuotas = [['1x2', 'local', 2.0], ['1x2', 'empate', 3.4], ['1x2', 'visita', 3.6]];
        $cuotas = $n === 0 ? $cuotas : [...$cuotas, ['goles_2.5', 'mas', 1.8], ['goles_2.5', 'menos', 2.0]];

        foreach ($cuotas as [$mercado, $lado, $cuota]) {
            DB::table('odds_reference')->insert(['fixture_id' => $id, 'bookmaker' => 'Bet365', 'market' => $mercado,
                'selection' => $lado, 'odd' => $cuota, 'source' => 'csv']);
        }
    }
});

it('quita el margen de la casa y compara en los mismos partidos', function () {
    $filas = collect(app(ComparacionConBet365::class)->porPartido());

    expect($filas->where('mercado', '1x2')->count())->toBe(30)
        ->and($filas->where('mercado', 'goles_2.5')->count())->toBe(29);

    // A mano, un partido: probabilidades de la casa sin margen y Brier de cada uno
    $id = $this->partidos[1];
    $suma = 1 / 2.0 + 1 / 3.4 + 1 / 3.6;
    $casa = ['local' => (1 / 2.0) / $suma, 'empate' => (1 / 3.4) / $suma, 'visita' => (1 / 3.6) / $suma];
    $modelo = DB::table('examen_opciones')->where(['fixture_id' => $id, 'mercado' => '1x2'])->get()->keyBy('opcion');
    $brier = fn ($p) => collect($modelo)->sum(fn ($o) => ($p($o) - (int) $o->paso) ** 2);
    $fila = $filas->first(fn ($f) => $f['fixture_id'] === $id && $f['mercado'] === '1x2');
    $favorito = $modelo->sortByDesc('probabilidad')->first();

    expect(array_sum($casa))->toEqualWithDelta(1.0, 1e-12)
        ->and((float) $fila['brier_modelo'])->toEqualWithDelta($brier(fn ($o) => $o->probabilidad), 1e-9)
        ->and((float) $fila['brier_casa'])->toEqualWithDelta($brier(fn ($o) => $casa[$o->opcion]), 1e-9)
        ->and((float) $fila['acierto_modelo'])->toBe((float) $favorito->paso)
        // El favorito de la casa es el local
        ->and((float) $fila['acierto_casa'])->toBe((float) $modelo['local']->paso);

    // Más/menos 2.5: la opción guardada del modelo contra el mismo lado de la casa
    $o = DB::table('examen_opciones')->where(['fixture_id' => $id, 'mercado' => 'goles'])->whereIn('opcion', ['mas_2.5', 'menos_2.5'])->first();
    $mas = (1 / 1.8) / (1 / 1.8 + 1 / 2.0);
    $lado = $o->opcion === 'mas_2.5' ? $mas : 1 - $mas;
    $fila = $filas->first(fn ($f) => $f['fixture_id'] === $id && $f['mercado'] === 'goles_2.5');
    $pasoMas = $o->opcion === 'mas_2.5' ? (int) $o->paso : 1 - (int) $o->paso;

    expect((float) $fila['brier_casa'])->toEqualWithDelta(($lado - (int) $o->paso) ** 2, 1e-9)
        ->and((float) $fila['acierto_casa'])->toBe((float) $pasoMas)
        ->and((int) $fila['mismo_favorito'])->toBe($o->opcion === 'mas_2.5' ? 1 : 0);
});

it('calcula el promedio y su error estándar por partido', function () {
    [$media, $se] = ComparacionConBet365::promedio([1, 0, 1, 1]);

    expect($media)->toBe(0.75)
        ->and($se)->toEqualWithDelta(sqrt((3 * 0.0625 + 0.5625) / 3 / 4), 1e-12);
});

it('muestra la comparación sin guardar nada ni tocar el modelo', function () {
    $antes = DB::table('examen_opciones')->count();

    expect(Artisan::call('examen:bet365'))->toBe(0);
    expect(Artisan::output())->toContain('=== Ganador (1X2)')
        ->toContain('=== Más/menos 2.5 goles')
        ->toContain('Opciones Alta y Media-alta')
        ->toContain('TODAS');
    expect(DB::table('examen_opciones')->count())->toBe($antes);
});
