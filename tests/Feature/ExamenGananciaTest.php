<?php

use App\Console\Commands\ExamenGanancia;
use App\Evaluacion\SimulacionDeGanancia;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Team;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

// 9 partidos del examen 1: 4 un sábado, 4 el sábado siguiente y 1 un miércoles. En cada uno el modelo da al local
// 80 % (Alta, cuota 1.25) y "menos de 2.5" 70 % (Media-alta, cuota 1.70). El local gana salvo en los partidos 0, 4 y 8;
// hay menos de 2.5 goles en los pares.
beforeEach(function () {
    $liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $temporada = $liga->seasons()->create(['year' => 2024]);
    $equipos = collect(range(1, 18))->map(fn ($i) => Team::create(['name' => "Equipo {$i}"]))->values();
    $fechas = [...array_fill(0, 4, '2024-09-07 15:00'), ...array_fill(0, 4, '2024-09-14 15:00'), '2024-09-11 19:00'];

    foreach ($fechas as $i => $fecha) {
        $gana = $i % 4 !== 0;
        $menos = $i % 2 === 0;
        [$gl, $gv] = match (true) {
            $gana && $menos => [2, 0], $gana => [3, 1], $menos => [1, 1], default => [1, 2]
        };
        $f = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $equipos[2 * $i]->id, 'away_team_id' => $equipos[2 * $i + 1]->id,
            'kickoff_at' => Carbon::parse($fecha, 'UTC'), 'status' => 'FT', 'home_goals' => $gl, 'away_goals' => $gv]);

        $opciones = [['1x2', 'local', 0.8, 'alta', $gana], ['1x2', 'empate', 0.12, 'baja', ! $gana && $menos],
            ['1x2', 'visita', 0.08, 'baja', ! $gana && ! $menos], ['goles', 'menos_2.5', 0.7, 'media_alta', $menos]];

        foreach ($opciones as [$mercado, $opcion, $p, $nivel, $paso]) {
            DB::table('examen_opciones')->insert(['fixture_id' => $f->id, 'competition_id' => $liga->id, 'periodo' => 'examen_1',
                'grupo' => 'ajuste', 'modelo' => 'liga', 'variante' => 'oficial', 'mercado' => $mercado, 'opcion' => $opcion,
                'probabilidad' => $p, 'nivel' => $nivel, 'lo_normal' => 0.45, 'paso' => $paso]);
        }

        foreach ([['1x2', 'local', 1.25], ['1x2', 'empate', 6.0], ['1x2', 'visita', 11.0], ['goles_2.5', 'mas', 2.1], ['goles_2.5', 'menos', 1.7]] as [$m, $s, $cuota]) {
            DB::table('odds_reference')->insert(['fixture_id' => $f->id, 'bookmaker' => 'Bet365', 'market' => $m, 'selection' => $s, 'odd' => $cuota, 'source' => 'csv']);
        }
    }
});

it('toma solo las opciones Alta y Media-alta con su cuota y si pasaron', function () {
    $apuestas = collect(app(SimulacionDeGanancia::class)->apuestas(['alta', 'media_alta']));

    expect($apuestas)->toHaveCount(18)
        ->and($apuestas->where('mercado', '1x2')->pluck('opcion')->unique()->all())->toBe(['local'])
        ->and($apuestas->where('mercado', '1x2')->sum('paso'))->toBe(6)
        ->and($apuestas->where('mercado', 'menos_2.5')->sum('paso'))->toBe(5)
        ->and((float) $apuestas->firstWhere('mercado', 'menos_2.5')['cuota'])->toBe(1.7);

    // Favoritos de Bet365: el local (cuota más baja) y "menos" en 2.5, con el marcador del partido
    $favoritos = collect(app(SimulacionDeGanancia::class)->favoritosDeBet365());
    expect($favoritos)->toHaveCount(18)
        ->and($favoritos->where('mercado', '1x2')->pluck('opcion')->unique()->all())->toBe(['local'])
        ->and($favoritos->where('mercado', 'goles_2.5')->pluck('opcion')->unique()->all())->toBe(['menos'])
        ->and($favoritos->where('mercado', '1x2')->sum('paso'))->toBe(6)
        ->and($favoritos->where('mercado', 'goles_2.5')->sum('paso'))->toBe(5);
});

it('cuenta la ganancia, las combinadas y la regla, igual cada vez (semilla fija)', function () {
    expect(Artisan::call('examen:ganancia', ['--repeticiones' => 50]))->toBe(0);
    $salida = Artisan::output();

    // Ganador: 6 × 0.25 − 3 = −1.5 u en 9 apuestas; menos de 2.5: 5 × 0.70 − 4 = −0.5 u
    expect($salida)->toContain('-1.5 u')
        ->toContain('-0.5 u')
        ->toContain('=== Comparación base')
        ->toContain('=== Combinadas al azar')
        ->toContain('menos de 5 partidos por fin de semana')
        ->toContain('=== Regla "dinero_real"')
        ->toContain('NO SIRVE');

    // Combinadas de 3: dos fines de semana (el miércoles no cuenta)
    expect($salida)->toMatch('/Examen 1 \(2024\/25\) \| 3\s+\| 2 /');

    Artisan::call('examen:ganancia', ['--repeticiones' => 50]);
    expect(Artisan::output())->toBe($salida);
});

it('mide rachas, caídas y fines de semana', function () {
    // Pierde 5 seguidas, gana 2, pierde 1: racha 5, una racha de 5+, caída 5 u (5 % de 100)
    expect(ExamenGanancia::rachas([-1, -1, -1, -1, -1, 2, -1]))->toBe(['racha' => 5, 'rachas5' => 1, 'caida' => 5.0, 'caida_pct' => 0.05]);

    // Después de subir a +10, una caída de 11 es el 10 % de la banca en ese punto (110)
    expect(ExamenGanancia::rachas([10, -11])['caida_pct'])->toEqualWithDelta(0.1, 1e-12);

    // Viernes a lunes en hora de El Salvador (UTC − 6)
    expect(ExamenGanancia::finDeSemana(Carbon::parse('2024-09-07 15:00', 'UTC')))->toBe('2024-09-06')
        ->and(ExamenGanancia::finDeSemana(Carbon::parse('2024-09-09 20:00', 'UTC')))->toBe('2024-09-06')
        // Martes 03:00 UTC = lunes 21:00 en El Salvador
        ->and(ExamenGanancia::finDeSemana(Carbon::parse('2024-09-10 03:00', 'UTC')))->toBe('2024-09-06')
        ->and(ExamenGanancia::finDeSemana(Carbon::parse('2024-09-11 19:00', 'UTC')))->toBeNull();
});
