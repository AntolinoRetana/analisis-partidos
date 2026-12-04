<?php

use App\Futbol\Fuerza\Calibrador;
use App\Futbol\Fuerza\Parametros;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Team;

beforeEach(function () {
    $this->liga = Competition::create(['name' => 'Liga', 'country' => 'Spain', 'type' => 'liga', 'active' => true, 'calibration' => true]);
    $equipos = collect(range(1, 4))->map(fn ($i) => Team::create(['name' => "Equipo $i"]));

    foreach (['2021' => '2021-09-01', '2022' => '2022-09-01', '2023' => '2023-09-01', '2024' => '2024-09-01'] as $anio => $inicio) {
        $temporada = $this->liga->seasons()->create(['year' => $anio]);
        $dia = 0;

        foreach ($equipos as $local) {
            foreach ($equipos as $visita) {
                if ($local->isNot($visita)) {
                    Fixture::create([
                        'season_id' => $temporada->id, 'home_team_id' => $local->id, 'away_team_id' => $visita->id,
                        'kickoff_at' => now()->parse($inicio)->addDays($dia++ * 7), 'status' => 'FT',
                        'home_goals' => ($local->id + $dia) % 3, 'away_goals' => ($visita->id + $dia) % 2,
                    ]);
                }
            }
        }
    }
});

it('calibra sin leer ningún partido de los exámenes', function () {
    // Una liga activa que no es de calibración (como Serie A desde el cierre de la Fase 4) no se lee
    $temporada = Competition::create(['name' => 'Serie A', 'country' => 'Italy', 'type' => 'liga', 'active' => true, 'calibration' => false])
        ->seasons()->create(['year' => 2022]);
    [$a, $b] = Team::orderBy('id')->take(2)->get();
    Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $a->id, 'away_team_id' => $b->id,
        'kickoff_at' => now()->parse('2022-10-01'), 'status' => 'FT', 'home_goals' => 1, 'away_goals' => 0]);

    // 12 partidos por temporada: 2021, 2022 y 2023. Los 12 de 2024 no se leen.
    $this->artisan('modelo:calibrar')
        ->expectsOutputToContain('Partidos leídos (todos anteriores al 2024-07-01): Liga 36')
        ->doesntExpectOutputToContain('Serie A')
        ->expectsOutputToContain('Mejor combinación')
        ->assertSuccessful();
});

it('no deja calibrar con temporadas de examen', function () {
    expect(fn () => app(Calibrador::class)->pronosticar([], Parametros::desdeConfig(), [2024]))
        ->toThrow(InvalidArgumentException::class);
});

it('calibra un conteo y rechaza datos desconocidos', function () {
    $this->artisan('modelo:calibrar', ['--dato' => 'inventado'])->assertFailed();
});
