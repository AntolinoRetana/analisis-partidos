<?php

use App\Futbol\Tabla\TablaDeLiga;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Team;

it('calcula la tabla de la base con sanciones y hasta una fecha', function () {
    config(['ligas.sanciones' => [['liga' => 39, 'temporada' => 2023, 'equipo' => 'Everton', 'puntos' => -8]]]);
    $liga = Competition::create(['api_football_id' => 39, 'name' => 'Premier League', 'country' => 'England', 'type' => 'liga']);
    $temporada = $liga->seasons()->create(['year' => 2023, 'current' => true]);
    $everton = Team::create(['name' => 'Everton', 'csv_name' => 'Everton', 'country' => 'England']);
    $otro = Team::create(['name' => 'Otro', 'csv_name' => 'Otro', 'country' => 'England']);

    foreach (['2023-09-01' => [3, 0], '2023-10-01' => [1, 0]] as $fecha => [$gl, $gv]) {
        Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $everton->id, 'away_team_id' => $otro->id,
            'kickoff_at' => $fecha, 'status' => 'FT', 'home_goals' => $gl, 'away_goals' => $gv]);
    }

    $antes = app(TablaDeLiga::class)->en($liga, 2023, now()->parse('2023-09-15'));
    $puntos = array_column($antes, 'pts', 'equipo');

    expect($puntos[$everton->id])->toBe(3 - 8)
        ->and($antes[0]['equipo'])->toBe($otro->id)
        ->and(array_column($antes, 'pj', 'equipo')[$everton->id])->toBe(1);

    $this->artisan('tabla:ver', ['liga' => 'Premier League'])->expectsOutputToContain('Everton')->assertSuccessful();
});
