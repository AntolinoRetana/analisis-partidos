<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Team;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;

// Liga de 6 equipos: una temporada de historia (2021) y las dos de estudio
beforeEach(function () {
    $this->liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true, 'calibration' => true]);
    $this->equipos = collect(range(1, 6))->map(fn ($i) => Team::create(['name' => "Equipo {$i}"]));

    foreach ([2021, 2022, 2023, 2024] as $anio) {
        $this->temporadas[$anio] = $this->liga->seasons()->create(['year' => $anio]);
    }

    foreach ([2021, 2022, 2023] as $anio) {
        jugarTemporada($this->temporadas[$anio], $this->equipos, "{$anio}-08-15", fn ($dia) => [$dia % 3, $dia % 2]);
    }
});

function jugarTemporada($temporada, $equipos, string $inicio, callable $marcador): void
{
    $dia = 0;

    foreach ($equipos as $local) {
        foreach ($equipos as $visita) {
            if ($local->isNot($visita)) {
                [$gl, $gv] = $marcador($dia);
                $f = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $local->id, 'away_team_id' => $visita->id,
                    'kickoff_at' => Carbon::parse($inicio)->addDays(7 * $dia++), 'status' => 'FT', 'home_goals' => $gl, 'away_goals' => $gv]);
                $f->stats()->create(['team_id' => $local->id, 'corners' => 5 + $dia % 3]);
                $f->stats()->create(['team_id' => $visita->id, 'corners' => 3 + $dia % 4]);
            }
        }
    }
}

function control(): string
{
    expect(Artisan::call('modelo:control-calibracion'))->toBe(0);

    return Artisan::output();
}

it('compara lo que dice el modelo con lo que pasó, solo en las temporadas de estudio', function () {
    $antes = control();

    // 30 partidos por temporada: se pronostican las dos de estudio
    expect($antes)->toContain('La Liga · 60 partidos')
        ->and($antes)->toContain('Ganador (1X2)')
        ->and($antes)->toContain('Córners')
        // Sin remates en los datos, no aparece
        ->and($antes)->not->toContain('Remates');

    // Resultados absurdos en la temporada de examen: el control no los lee
    jugarTemporada($this->temporadas[2024], $this->equipos, '2024-08-15', fn () => [9, 9]);

    expect(control())->toBe($antes);
});
