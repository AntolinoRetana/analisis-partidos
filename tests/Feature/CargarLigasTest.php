<?php

use App\Models\Competition;
use Illuminate\Support\Facades\Http;

it('guarda las ligas del núcleo con los ids de la API y no repite al correr dos veces', function () {
    Http::preventStrayRequests();
    config([
        'services.api_football.key' => 'clave-de-prueba',
        'ligas.nucleo' => [['pais' => 'Spain', 'nombre' => 'La Liga', 'csv' => 'SP1', 'activa' => true]],
        'ligas.extra' => [],
    ]);
    $temporada = fn (int $y) => ['year' => $y, 'start' => "$y-08-01", 'end' => ($y + 1).'-05-30', 'current' => $y === 2026];
    Http::fake(['*' => Http::response(['errors' => [], 'response' => [
        ['league' => ['id' => 140, 'name' => 'La Liga', 'type' => 'League'], 'country' => ['name' => 'Spain'],
            'seasons' => [$temporada(2010), $temporada(2024), $temporada(2026)]],
    ]])]);

    $this->artisan('ligas:cargar')->assertSuccessful();
    $this->artisan('ligas:cargar')->assertSuccessful();

    $liga = Competition::sole();
    expect($liga->api_football_id)->toBe(140)
        ->and($liga->active)->toBeTrue()
        ->and($liga->type)->toBe('liga')
        ->and($liga->seasons()->pluck('year')->all())->toEqualCanonicalizing([2024, 2026]);
    Http::assertSentCount(1);
});
