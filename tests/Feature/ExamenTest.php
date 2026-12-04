<?php

use App\Futbol\Examen\MedidasDelExamen;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Team;
use App\Services\Presentacion\TiposDeMercado;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

// Liga de 6 equipos con córners y tarjetas: historia (2021), estudio (2022 y 2023) y exámenes (2024 y 2025)
beforeEach(function () {
    congelarModeloParaPruebas();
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
        ->and(DB::table('examen_corridas')->where('competition_id', $this->liga->id)->value('version'))->toBe(config('modelo.version'));

    $opciones = DB::table('examen_opciones')->where('variante', 'oficial');
    expect((clone $opciones)->distinct()->pluck('grupo')->all())->toBe(['ajuste'])
        ->and((clone $opciones)->where('mercado', '1x2')->count())->toBe(120 * 3)
        // Los demás mercados: solo el lado de 50 % o más
        ->and((clone $opciones)->where('mercado', '!=', '1x2')->where('probabilidad', '<', 0.5)->count())->toBe(0)
        ->and((clone $opciones)->whereNull('paso')->count())->toBe(0)
        ->and((clone $opciones)->where('mercado', 'like', 'corners_%')->count())->toBeGreaterThan(0)
        // Con los topes de la 2.6.1 (en la 2.6, todos en Media): córners totales nunca pasan de Media
        ->and((clone $opciones)->where('mercado', 'corners_total')->whereIn('nivel', ['alta', 'media_alta'])->count())->toBe(0);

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

it('mide Brier y "dijo contra pasó" con el margen agrupado por partido', function () {
    $this->artisan('examen:correr', ['--periodo' => ['examen_1']])->assertSuccessful();
    $medidas = app(MedidasDelExamen::class);

    // A mano: Brier por opción y su error estándar agrupando por partido
    $filas = DB::table('examen_opciones')->where(['periodo' => 'examen_1', 'variante' => 'oficial'])->get();
    $porPartido = $filas->groupBy('fixture_id')->map(fn ($g) => [
        'n' => $g->count(),
        's' => $g->sum(fn ($o) => ($o->probabilidad - (int) $o->paso) ** 2),
        'd' => $g->sum(fn ($o) => (int) $o->paso - $o->probabilidad),
    ]);
    $n = $porPartido->sum('n');
    $brier = $porPartido->sum('s') / $n;
    $k = $porPartido->count();
    $se = sqrt($k / ($k - 1) * $porPartido->sum(fn ($m) => ($m['s'] - $brier * $m['n']) ** 2)) / $n;

    $f = $medidas->medir(['periodo' => 'periodo'])[0];
    expect($f['partidos'])->toBe(30)
        ->and($f['opciones'])->toBe($n)
        ->and($f['brier'])->toEqualWithDelta($brier, 1e-9)
        ->and($f['brier_se'])->toEqualWithDelta($se, 1e-9)
        ->and($f['diferencia'])->toEqualWithDelta($porPartido->sum('d') / $n, 1e-9);

    // El favorito 1X2 de cada partido
    $favoritos = $filas->where('mercado', '1x2')->groupBy('fixture_id')->map(fn ($g) => (int) $g->sortByDesc('probabilidad')->first()->paso);
    expect($medidas->aciertoDelFavorito()['ajuste|examen_1'][1])->toEqualWithDelta($favoritos->avg(), 1e-9);
});

it('agrupa los mercados igual que la lista', function () {
    $this->artisan('examen:correr', ['--periodo' => ['examen_1']])->assertSuccessful();
    DB::table('examen_opciones')->insert(collect(['remates_total', 'remates_a_puerta_local', 'tarjetas_ambos', 'corners_quien_mas'])
        ->map(fn ($m) => ['fixture_id' => Fixture::first()->id, 'competition_id' => $this->liga->id, 'periodo' => 'x', 'grupo' => 'x',
            'modelo' => 'liga', 'mercado' => $m, 'opcion' => 'x', 'probabilidad' => 0.6, 'nivel' => 'media'])->all());

    foreach (DB::select('SELECT mercado, '.MedidasDelExamen::TIPO.' AS tipo FROM examen_opciones GROUP BY mercado') as $f) {
        expect($f->tipo)->toBe(TiposDeMercado::de($f->mercado), $f->mercado);
    }
});

it('muestra los resultados por grupo, nivel y tipo, con las alertas de memorización', function () {
    $this->artisan('examen:correr')->assertSuccessful();

    expect(Artisan::call('examen:resultados'))->toBe(0);
    expect(Artisan::output())->toContain('=== LaLiga + Premier ===')
        ->toContain('Examen 2 (2025/26)')
        ->toContain('=== Por nivel')
        ->toContain('=== Por tipo de mercado')
        ->toContain('Memorización:');
});

it('compara el modelo con lo normal en las mismas opciones, con el margen agrupado por partido', function () {
    $this->artisan('examen:correr', ['--periodo' => ['examen_1']])->assertSuccessful();

    // A mano: mejora = Brier de lo normal − Brier del modelo, y su error estándar agrupando por partido
    $filas = DB::table('examen_opciones')->where(['periodo' => 'examen_1', 'variante' => 'oficial'])->whereNotNull('lo_normal')->get();
    expect($filas->count())->toBeGreaterThan(0);
    $porPartido = $filas->groupBy('fixture_id')->map(fn ($g) => [
        'n' => $g->count(),
        'g' => $g->sum(fn ($o) => ($o->lo_normal - (int) $o->paso) ** 2 - ($o->probabilidad - (int) $o->paso) ** 2),
    ]);
    $n = $porPartido->sum('n');
    $mejora = $porPartido->sum('g') / $n;
    $k = $porPartido->count();
    $se = sqrt($k / ($k - 1) * $porPartido->sum(fn ($m) => ($m['g'] - $mejora * $m['n']) ** 2)) / $n;

    $f = app(MedidasDelExamen::class)->contraLoNormal(['periodo' => 'periodo'])[0];
    expect($f['opciones'])->toBe($filas->count())
        ->and($f['mejora'])->toEqualWithDelta($mejora, 1e-9)
        ->and($f['mejora_se'])->toEqualWithDelta($se, 1e-9)
        ->and($f['normal_brier'])->toEqualWithDelta($filas->avg(fn ($o) => ($o->lo_normal - (int) $o->paso) ** 2), 1e-9)
        ->and($f['normal'])->toEqualWithDelta($filas->avg('lo_normal'), 1e-9);
});

it('separa cada mercado por lado y da veredicto solo con margen y opciones suficientes', function () {
    $lados = [['goles', 'mas_2.5', 'total más'], ['goles_local', 'marca', 'local marca'], ['goles_visita', 'no_marca', 'visita no_marca'],
        ['remates_a_puerta_visita', 'menos_3.5', 'a puerta visita menos'], ['corners_quien_mas', 'visita', 'quién más visita'],
        ['ambos_marcan', 'no', 'no'], ['1x2', 'empate', 'empate'], ['tarjetas_total', 'mas_4.5', 'total más']];

    foreach ($lados as [$mercado, $opcion, $lado]) {
        $sql = 'SELECT '.MedidasDelExamen::LADO.' AS lado FROM (SELECT ? AS mercado, ? AS opcion) x';
        expect(DB::selectOne($sql, [$mercado, $opcion])->lado)->toBe($lado, "{$mercado} {$opcion}");
    }

    $fila = ['opciones' => 1000, 'mejora' => 0.010, 'mejora_se' => 0.004];
    expect(MedidasDelExamen::veredicto($fila))->toBe('gana')
        ->and(MedidasDelExamen::veredicto(['mejora' => -0.010] + $fila))->toBe('pierde')
        ->and(MedidasDelExamen::veredicto(['mejora' => 0.005] + $fila))->toBe('igual')
        ->and(MedidasDelExamen::veredicto(['opciones' => 150] + $fila))->toBe('pocos')
        ->and(MedidasDelExamen::veredicto(['mejora_se' => NAN] + $fila))->toBe('igual');
});

it('muestra el modelo contra lo normal por grupo, lado, nivel, franja y línea de goles', function () {
    $this->artisan('examen:correr')->assertSuccessful();

    expect(Artisan::call('examen:contra-normal'))->toBe(0);
    expect(Artisan::output())->toContain('=== LaLiga + Premier: mejora sobre lo normal')
        ->toContain('=== Por lado')
        ->toContain('=== Por nivel')
        ->toContain('=== Sobre lo normal')
        ->toContain('=== Goles totales, Examen 2 (2025/26)')
        ->toContain('Más de 2.5')
        ->toContain('Dónde el modelo NO le gana a lo normal');
});

it('rechaza agrupar con un nombre que es una columna real y otra expresión', function () {
    $medidas = app(MedidasDelExamen::class);

    expect(fn () => $medidas->medir(['nivel' => 'nivel_senales']))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $medidas->contraLoNormal(['grupo' => "CASE WHEN paso THEN 'a' ELSE 'b' END"]))->toThrow(InvalidArgumentException::class)
        ->and($medidas->medir(['nivel' => 'nivel']))->toBe([]);
});
