<?php

use App\Models\Competition;
use App\Models\Fixture;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'services.api_football.key' => 'clave-de-prueba',
        'services.api_football.daily_limit' => 100,
        'ligas.copas_cruzado' => [['pais' => 'Spain', 'nombre' => 'Copa del Rey']],
    ]);
    Competition::create(['api_football_id' => 143, 'name' => 'Copa del Rey', 'country' => 'Spain', 'type' => 'copa']);
    $equipo = fn (int $id, string $n) => ['id' => $id, 'name' => $n];
    Http::fake(['*/fixtures*' => Http::response(['errors' => [], 'response' => [[
        'fixture' => ['id' => 77, 'date' => '2023-01-18T20:00:00+00:00', 'status' => ['short' => 'PEN'], 'referee' => null],
        'league' => ['round' => 'Round of 16'], 'teams' => ['home' => $equipo(1, 'Equipo Uno'), 'away' => $equipo(2, 'Equipo Dos')],
        'score' => ['halftime' => ['home' => 0, 'away' => 0], 'fulltime' => ['home' => 1, 'away' => 1]],
    ]]])]);
});

it('sin confirmar solo cuenta las consultas', function () {
    $this->artisan('copas:descargar')
        ->expectsOutputToContain('Consultas a API-Football: 3')
        ->assertSuccessful();

    Http::assertNothingSent();
});

it('descarga cada temporada una sola vez, con el marcador de los 90 minutos', function () {
    $this->artisan('copas:descargar', ['--confirmar' => true])->assertSuccessful();
    $this->artisan('copas:descargar', ['--confirmar' => true])->assertSuccessful();
    $this->artisan('copas:descargar')->expectsOutputToContain('Consultas a API-Football: 0')->assertSuccessful();

    Http::assertSentCount(3);
    $partido = Fixture::first();
    expect([$partido->home_goals, $partido->away_goals])->toBe([1, 1])
        // En una copa nacional los equipos son de ese país
        ->and($partido->homeTeam->country)->toBe('Spain');
});
