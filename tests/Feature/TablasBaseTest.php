<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Team;

it('guarda un partido con su liga y sus equipos', function () {
    $temporada = Competition::create(['name' => 'Liga de prueba', 'type' => 'liga'])
        ->seasons()->create(['year' => 2026]);
    $local = Team::create(['name' => 'Local']);
    $visita = Team::create(['name' => 'Visita']);

    $partido = Fixture::create([
        'season_id' => $temporada->id,
        'home_team_id' => $local->id,
        'away_team_id' => $visita->id,
        'kickoff_at' => '2026-12-05 20:00:00',
    ]);

    expect($partido->season->competition->name)->toBe('Liga de prueba')
        ->and($partido->homeTeam->name)->toBe('Local')
        ->and($partido->awayTeam->name)->toBe('Visita')
        ->and($partido->kickoff_at->local()->format('H:i'))->toBe('14:00');
});
