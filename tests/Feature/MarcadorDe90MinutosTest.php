<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Services\Sincronizacion\SincronizadorApiFootball;

// Arma un partido como lo entrega API-Football
function partidoDeLaApi(int $id, string $estado, array $fulltime, ?array $extratime = null, ?array $penalty = null): array
{
    $vacio = ['home' => null, 'away' => null];

    return [
        'fixture' => ['id' => $id, 'date' => '2024-07-18T18:00:00+00:00', 'status' => ['short' => $estado], 'referee' => null],
        'league' => ['round' => '1st Qualifying Round'],
        'teams' => ['home' => ['id' => 10 + $id, 'name' => "Local {$id}"], 'away' => ['id' => 20 + $id, 'name' => "Visita {$id}"]],
        'score' => [
            'halftime' => ['home' => 0, 'away' => 0],
            'fulltime' => $fulltime,
            'extratime' => $extratime ?? $vacio,
            'penalty' => $penalty ?? $vacio,
        ],
    ];
}

beforeEach(function () {
    $copa = Competition::create(['api_football_id' => 848, 'name' => 'Conference League', 'country' => 'World', 'type' => 'copa']);
    $this->temporada = $copa->seasons()->create(['year' => 2024]);
});

it('marca AET o PEN un partido que la API da como FT pero trae prórroga o penales', function () {
    app(SincronizadorApiFootball::class)->partidos($this->temporada, ['response' => [
        partidoDeLaApi(1, 'FT', ['home' => 0, 'away' => 1], extratime: ['home' => 0, 'away' => 1]),
        partidoDeLaApi(2, 'FT', ['home' => 1, 'away' => 1], extratime: ['home' => 0, 'away' => 0], penalty: ['home' => 4, 'away' => 3]),
        partidoDeLaApi(3, 'FT', ['home' => 2, 'away' => 0]),
    ]]);

    $partido = fn (int $id) => Fixture::where('api_football_id', $id)->first();

    // El marcador es siempre el de los 90 minutos
    expect([$partido(1)->status, $partido(1)->home_goals, $partido(1)->away_goals])->toBe(['AET', 0, 1])
        ->and([$partido(2)->status, $partido(2)->home_goals, $partido(2)->away_goals])->toBe(['PEN', 1, 1])
        ->and($partido(3)->status)->toBe('FT');
});

it('aplica las correcciones hechas a mano, también al reaplicar', function () {
    config(['fuentes.correcciones_api_football' => [5 => ['status' => 'AET', 'home_goals' => 0, 'away_goals' => 0]]]);
    $respuesta = ['response' => [partidoDeLaApi(5, 'FT', ['home' => 0, 'away' => 1])]];

    app(SincronizadorApiFootball::class)->partidos($this->temporada, $respuesta);
    app(SincronizadorApiFootball::class)->partidos($this->temporada, $respuesta);

    $partido = Fixture::where('api_football_id', 5)->sole();
    expect([$partido->status, $partido->home_goals, $partido->away_goals])->toBe(['AET', 0, 0]);
});
