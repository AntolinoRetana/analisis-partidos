<?php

use App\Futbol\Examen\MedidasDelExamen;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Team;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

// Premier de 6 equipos de 2021 a 2025 con dos árbitros: uno saca más tarjetas que el otro
beforeEach(function () {
    congelarModeloParaPruebas();
    $this->liga = Competition::create(['name' => 'Premier League', 'country' => 'England', 'type' => 'liga', 'csv_code' => 'E0', 'active' => true]);
    $equipos = collect(range(1, 6))->map(fn ($i) => Team::create(['name' => "Equipo {$i}"]));

    foreach (range(2021, 2025) as $anio) {
        $temporada = $this->liga->seasons()->create(['year' => $anio]);
        $dia = 0;

        foreach ($equipos as $i => $local) {
            foreach ($equipos as $j => $visita) {
                if ($local->isNot($visita)) {
                    $estricto = $dia % 2 === 0;
                    $f = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $local->id, 'away_team_id' => $visita->id,
                        'kickoff_at' => Carbon::parse("{$anio}-08-15 18:00")->addDays(7 * $dia), 'status' => 'FT',
                        'referee' => $estricto ? 'A Estricto' : 'B Tranquilo',
                        'home_goals' => ($i + $dia) % 4, 'away_goals' => ($j + 2 * $dia++) % 3]);
                    $f->stats()->create(['team_id' => $local->id, 'corners' => 5 + $dia % 3, 'yellow_cards' => $estricto ? 3 + $dia % 2 : 1, 'red_cards' => 0]);
                    $f->stats()->create(['team_id' => $visita->id, 'corners' => 3 + $dia % 4, 'yellow_cards' => $estricto ? 3 : $dia % 2, 'red_cards' => 0]);
                }
            }
        }
    }

    $this->artisan('examen:correr')->assertSuccessful();
});

it('compara las tarjetas con y sin árbitro línea por línea, aunque cada variante guarde otro lado', function () {
    $filas = collect(app(MedidasDelExamen::class)->contraSinArbitro(['periodo' => 'periodo']))->keyBy('periodo');
    expect($filas->keys()->all())->toContain('examen_1', 'examen_2');

    // A mano: el Brier de una línea es el mismo con cualquiera de sus dos lados
    $sin = DB::table('examen_opciones')->where('variante', 'sin_arbitro')->distinct()->pluck('fixture_id');
    $opciones = DB::table('examen_opciones')->whereIn('fixture_id', $sin)->where('mercado', 'like', 'tarjetas%')
        ->where('mercado', '!=', 'tarjetas_quien_mas')->where('periodo', 'examen_1')->get();
    $linea = fn ($o) => $o->fixture_id.'|'.$o->mercado.'|'.preg_replace('/^(mas|menos)_/', '', $o->opcion === 'si' || $o->opcion === 'no' ? '' : $o->opcion);
    $brier = fn ($v) => $opciones->where('variante', $v)->keyBy($linea)->map(fn ($o) => ($o->probabilidad - ($o->paso ? 1 : 0)) ** 2);
    [$con, $sinArbitro] = [$brier('oficial'), $brier('sin_arbitro')];

    $e1 = $filas['examen_1'];
    expect($con->keys()->sort()->values()->all())->toBe($sinArbitro->keys()->sort()->values()->all())
        // Total, local y visita (3 líneas cada uno) y "ambos reciben"
        ->and((int) $e1['opciones'])->toBe($con->count())
        ->and($e1['opciones'] / $e1['partidos'])->toEqual(10)
        ->and($e1['brier'])->toEqualWithDelta($con->avg(), 1e-9)
        ->and($e1['sin_brier'])->toEqualWithDelta($sinArbitro->avg(), 1e-9)
        ->and($e1['mejora'])->toEqualWithDelta($sinArbitro->avg() - $con->avg(), 1e-9)
        ->and($e1['mejora_se'])->toBeGreaterThan(0);
});

it('muestra la regla de córners y tarjetas, la del árbitro y el árbitro del día a día', function () {
    // Un partido por jugar con árbitro conocido y otro ya jugado sin árbitro en su último cálculo
    $temporada = $this->liga->seasons()->create(['year' => 2026]);
    [$a, $b] = Team::orderBy('id')->take(2)->get();
    $pronostico = function (Carbon $inicio, ?string $arbitro) use ($temporada, $a, $b) {
        $f = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $a->id, 'away_team_id' => $b->id, 'kickoff_at' => $inicio, 'status' => 'NS']);
        $p = Prediction::create(['fixture_id' => $f->id, 'model_version' => '2.6', 'fingerprint' => 'x', 'model' => 'liga',
            'data_until' => $inicio->copy()->startOfDay(), 'expected_home' => 1.5, 'expected_away' => 1.0, 'missing' => [],
            'details' => ['conteos' => ['tarjetas' => ['local' => 2, 'visita' => 2, 'arbitro' => $arbitro, 'factor_arbitro' => 1.1, 'partidos_arbitro' => $arbitro ? 12 : 0]]]]);
        $p->timestamps = false;
        $p->forceFill(['updated_at' => $inicio->copy()->subDay()])->save();
    };
    $pronostico(now()->addDays(2), 'A Estricto');
    $pronostico(now()->subDays(2), null);

    expect(Artisan::call('examen:corners-tarjetas'))->toBe(0);
    expect(Artisan::output())->toContain('=== Regla "tope_media"')
        ->toContain('--- Córners:')
        ->toContain('--- Tarjetas:')
        ->toContain('ambos reciben: sí')
        ->toContain('Pueden subir de Media:')
        ->toContain('=== Regla "arbitro"')
        ->toContain('Premier League (England)')
        ->toMatch('/Premier: el árbitro (NO )?mejora el Brier de tarjetas en los dos exámenes/')
        ->toMatch('/\| Premier League \(England\) \| jugados\s+\| 1\s+\| 1\s+\| 0\s+\| 0\s+\|/')
        ->toMatch('/\| Premier League \(England\) \| por jugar \| 1\s+\| 1\s+\| 1\s+\| 1\s+\|/');
});
