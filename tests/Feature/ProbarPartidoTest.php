<?php

use App\Futbol\Fuerza\HistorialDeLiga;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Team;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->liga = Competition::create(['name' => 'Liga', 'country' => 'Spain', 'type' => 'liga', 'active' => true]);
    $this->equipos = collect(['Uno', 'Dos', 'Tres', 'Cuatro'])->map(fn ($n) => Team::create(['name' => $n, 'csv_name' => $n]));
});

// Liga a ida y vuelta, con o sin xG
function temporadaDePrueba($test, int $anio, bool $conXg): void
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
                $partido->stats()->create(['team_id' => $local->id, 'xg' => $conXg ? 1.8 : null]);
                $partido->stats()->create(['team_id' => $visita->id, 'xg' => $conXg ? 0.9 : null]);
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
