<?php

use App\Futbol\Fuerza\HistorialDeLiga;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Scorer;
use App\Models\Team;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;

beforeEach(function () {
    $this->liga = Competition::create(['name' => 'Liga', 'country' => 'Spain', 'type' => 'liga', 'active' => true]);
    $this->equipos = collect(['Uno', 'Dos', 'Tres', 'Cuatro'])->map(fn ($n) => Team::create(['name' => $n, 'csv_name' => $n]));
});

// Liga a ida y vuelta, con o sin xG
function temporadaDePrueba($test, int $anio, bool $conXg, bool $conEstadisticas = true): void
{
    $temporada = $test->liga->seasons()->create(['year' => $anio]);
    $dia = 0;

    foreach ($test->equipos as $local) {
        foreach ($test->equipos as $visita) {
            if ($local->isNot($visita)) {
                $partido = Fixture::create([
                    'season_id' => $temporada->id, 'home_team_id' => $local->id, 'away_team_id' => $visita->id,
                    'kickoff_at' => Carbon::parse("{$anio}-09-01")->addDays(7 * $dia++), 'status' => 'FT',
                    'home_goals' => 2, 'away_goals' => 1,
                ]);
                $extra = fn (int $c) => $conEstadisticas
                    ? ['corners' => $c, 'shots' => 3 * $c, 'shots_on_target' => $c, 'yellow_cards' => 2, 'red_cards' => 0] : [];
                $partido->stats()->create(['team_id' => $local->id, 'xg' => $conXg ? 1.8 : null, ...$extra(6)]);
                $partido->stats()->create(['team_id' => $visita->id, 'xg' => $conXg ? 0.9 : null, ...$extra(4)]);
                $partido->update(['referee' => 'A Arbitro']);
            }
        }
    }
}

it('lee el xG de cada partido', function () {
    temporadaDePrueba($this, 2026, true);

    $partidos = app(HistorialDeLiga::class)->partidos($this->liga, now()->addYears(5));

    expect($partidos)->toHaveCount(12)
        ->and($partidos[0]->xgLocal)->toBe(1.8)
        ->and($partidos[0]->xgVisita)->toBe(0.9);
});

it('muestra la segunda lectura con xG sin tocar la oficial', function () {
    temporadaDePrueba($this, 2025, false);
    temporadaDePrueba($this, 2026, true);

    $this->artisan('modelo:partido', ['local' => 'Uno', 'visita' => 'Dos', '--fecha' => '2027-06-01'])
        ->expectsOutputToContain('Segunda lectura con xG')
        // Uno: 2 goles y 1.8 de xG en casa, 1 gol y 0.9 de xG fuera
        ->expectsOutputToContain('1.50 / 1.35')
        ->assertSuccessful();
});

it('avisa cuando hay pocos partidos con xG', function () {
    temporadaDePrueba($this, 2026, false);

    $this->artisan('modelo:partido', ['local' => 'Uno', 'visita' => 'Dos', '--fecha' => '2027-06-01'])
        ->expectsOutputToContain('Pocos partidos con xG')
        ->assertSuccessful();
});

it('lee córners, tarjetas (amarillas + rojas) y árbitro', function () {
    temporadaDePrueba($this, 2026, false);

    $x = app(HistorialDeLiga::class)->partidos($this->liga, now()->addYears(5))[0];

    expect($x->valor('corners'))->toBe([6, 4])
        ->and($x->valor('tarjetas'))->toBe([2, 2])
        ->and($x->valor('remates'))->toBe([18, 12])
        ->and($x->arbitro)->toBe('A Arbitro');
});

it('muestra córners, tarjetas y remates, con el árbitro', function () {
    temporadaDePrueba($this, 2025, false);
    temporadaDePrueba($this, 2026, false);

    // Se revisa la salida entera: varios textos están en la misma fila de la tabla
    expect(Artisan::call('modelo:partido', ['local' => 'Uno', 'visita' => 'Dos', '--fecha' => '2027-02-01', '--arbitro' => 'a arbitro']))->toBe(0);

    expect(Artisan::output())->toContain('Córners')
        ->toContain('6.0 - 4.0 (total 10.0)')
        ->toContain('árbitro ×1.00 (24 partidos)')
        ->toContain('tarjeta para cada uno');
});

it('dice "sin datos" en una liga sin estadísticas', function () {
    temporadaDePrueba($this, 2026, false, conEstadisticas: false);

    $this->artisan('modelo:partido', ['local' => 'Uno', 'visita' => 'Dos', '--fecha' => '2027-06-01'])
        ->expectsOutputToContain('sin datos')
        ->assertSuccessful();
});

it('muestra la probabilidad de cada goleador', function () {
    temporadaDePrueba($this, 2025, false);
    temporadaDePrueba($this, 2026, false);
    $temporada = $this->liga->seasons()->where('year', 2026)->sole();
    $uno = $this->equipos[0];
    $dato = fn (string $n, int $id, int $g, int $pj) => ['season_id' => $temporada->id, 'team_id' => $uno->id, 'player_id' => $id,
        'player_name' => $n, 'goals' => $g, 'played' => $pj, 'fetched_at' => now()];
    Scorer::create($dato('Delantero', 1, 4, 6));
    Scorer::create($dato('Suplente', 2, 1, 1));

    Artisan::call('modelo:partido', ['local' => 'Uno', 'visita' => 'Dos', '--fecha' => '2027-06-01']);
    $salida = Artisan::output();

    // Uno marcó 9 en 6 partidos (1.5 por partido); el delantero 4 en 6: 44.4 % de los goles
    expect($salida)->toContain('Goleador')
        ->toContain('44.4%')
        ->not->toContain('Suplente')
        ->and(preg_match('/Dos +\| sin datos de goleadores/', $salida))->toBe(1);
});
