<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Team;
use App\Services\ApiFootball\DatosDeFutbol;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
    config(['services.api_football.key' => 'clave-de-prueba', 'services.api_football.daily_limit' => 100]);
    $this->travelTo('2026-12-05 10:00:00');
});

function responder(string $estado = 'NS'): void
{
    Http::fake(['*' => Http::response(['errors' => [], 'response' => [['fixture' => ['status' => ['short' => $estado]]]]])]);
}

function datos(): DatosDeFutbol
{
    return app(DatosDeFutbol::class);
}

function jugar(Team $local, Team $visita, string $cuando): void
{
    $competicion = Competition::firstOrCreate(['name' => 'Liga', 'type' => 'liga']);
    Fixture::create([
        'season_id' => $competicion->seasons()->firstOrCreate(['year' => 2026])->id,
        'home_team_id' => $local->id,
        'away_team_id' => $visita->id,
        'kickoff_at' => $cuando,
        'status' => 'FT',
    ]);
}

function equipos(): array
{
    return array_map(fn ($i) => Team::create(['name' => "Equipo $i", 'api_football_id' => $i]), [1, 2, 3]);
}

it('pide las posiciones una vez al día', function () {
    responder();
    datos()->posiciones(140, 2026);
    datos()->posiciones(140, 2026);
    Http::assertSentCount(1);

    $this->travelTo('2026-12-06 00:00:00');
    datos()->posiciones(140, 2026);
    Http::assertSentCount(2);
});

it('pide los partidos de una fecha una sola vez', function () {
    responder();
    datos()->partidosDelDia('2026-12-05');
    $this->travelTo('2026-12-09 10:00:00');
    datos()->partidosDelDia('2026-12-05');
    Http::assertSentCount(1);
});

it('guarda para siempre un partido terminado', function () {
    responder('FT');
    datos()->partido(10);
    $this->travelTo('2027-06-01 00:00:00');
    datos()->partido(10);
    Http::assertSentCount(1);
});

it('vuelve a pedir un partido sin terminar pasados 15 minutos', function () {
    responder('1H');
    datos()->partido(10);
    datos()->partido(10);
    Http::assertSentCount(1);

    $this->travel(16)->minutes();
    datos()->partido(10);
    Http::assertSentCount(2);
});

it('refresca las estadísticas solo si el equipo jugó', function () {
    responder();
    [$a, $b, $c] = equipos();
    datos()->estadisticasDeEquipo($a, 140, 2026);

    $this->travelTo('2026-12-08 10:00:00');
    jugar($b, $c, '2026-12-06 20:00:00');
    datos()->estadisticasDeEquipo($a, 140, 2026);
    Http::assertSentCount(1);

    jugar($c, $a, '2026-12-07 20:00:00');
    datos()->estadisticasDeEquipo($a, 140, 2026);
    Http::assertSentCount(2);
});

it('refresca el historial solo si volvieron a enfrentarse', function () {
    responder();
    [$a, $b, $c] = equipos();
    datos()->enfrentamientos($a, $b);

    $this->travelTo('2026-12-08 10:00:00');
    jugar($a, $c, '2026-12-06 20:00:00');
    datos()->enfrentamientos($b, $a);
    Http::assertSentCount(1);

    jugar($b, $a, '2026-12-07 20:00:00');
    datos()->enfrentamientos($a, $b);
    Http::assertSentCount(2);
});
