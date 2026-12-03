<?php

use App\Models\ApiResponse;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Injury;
use App\Models\Scorer;
use App\Models\Team;
use App\Models\TeamAlias;
use App\Models\User;
use App\Services\Equipos\Equivalencias;
use App\Services\FootballDataOrg\ClienteFootballDataOrg;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'services.api_football.key' => 'clave-de-prueba',
        'services.api_football.daily_limit' => 100,
        'services.api_football.plan' => 'free',
        'services.football_data_org.key' => 'otra-clave',
        'fuentes.pro_completar' => [2],
        'fuentes.football_data_org' => [2 => 'CL'],
        'fuentes.goleadores' => [2 => 'CL'],
        'fuentes.calendario' => [],
    ]);
    Competition::create(['api_football_id' => 2, 'name' => 'Champions', 'country' => 'World', 'type' => 'copa'])
        ->seasons()->create(['year' => 2026, 'current' => true]);
});

function fdoFalso(): void
{
    $equipo = fn (int $id, string $n) => ['id' => $id, 'name' => $n, 'shortName' => $n];
    Http::fake([
        'api.football-data.org/v4/competitions/CL/matches' => Http::response(['filters' => ['season' => '2026'], 'matches' => [[
            'id' => 900, 'utcDate' => '2026-11-25T20:00:00Z', 'status' => 'FINISHED', 'matchday' => 5,
            'homeTeam' => $equipo(1, 'Club Atlético de Madrid'), 'awayTeam' => $equipo(2, 'Equipo Nuevo'),
            'score' => ['duration' => 'PENALTY_SHOOTOUT', 'fullTime' => ['home' => 6, 'away' => 5],
                'regularTime' => ['home' => 1, 'away' => 1], 'halfTime' => ['home' => 0, 'away' => 1]],
            'odds' => ['homeWin' => 1.5],
        ]]]),
        'api.football-data.org/v4/competitions/CL/scorers?limit=500' => Http::response(['filters' => ['season' => '2026'], 'scorers' => [
            ['player' => ['id' => 7, 'name' => 'Delantero'], 'team' => $equipo(2, 'Equipo Nuevo'), 'goals' => 4, 'assists' => null, 'playedMatches' => 5],
        ]]),
    ]);
}

it('con plan gratis usa solo football-data.org, a los 90 minutos y sin cuotas', function () {
    Team::create(['name' => 'Ath Madrid', 'csv_name' => 'Ath Madrid', 'country' => 'Spain']);
    fdoFalso();

    $this->artisan('datos:actualizar')->assertSuccessful();
    $this->artisan('datos:actualizar')->assertSuccessful();

    $partido = Fixture::sole();
    expect([$partido->home_goals, $partido->away_goals, $partido->status])->toBe([1, 1, 'PEN'])
        ->and($partido->homeTeam->name)->toBe('Ath Madrid')
        ->and(Scorer::sole()->only(['goals', 'assists', 'played']))->toBe(['goals' => 4, 'assists' => 0, 'played' => 5])
        ->and(ApiResponse::all()->toJson())->not->toContain('homeWin');
    // Dos recursos, una sola vez al día, y nada a API-Football
    Http::assertSentCount(2);
});

it('con plan pro completa estadísticas y lesionados sin tocar código', function () {
    config(['services.api_football.plan' => 'pro']);
    $equipo = fn (int $id) => ['id' => $id, 'name' => "Equipo $id"];
    Http::fake([
        '*/fixtures/statistics*' => Http::response(['errors' => [], 'response' => [['team' => $equipo(1), 'statistics' => [
            ['type' => 'Corner Kicks', 'value' => 8], ['type' => 'Red Cards', 'value' => null],
            ['type' => 'expected_goals', 'value' => '3.33'],
        ]]]]),
        '*/fixtures?*' => Http::response(['errors' => [], 'response' => [[
            'fixture' => ['id' => 55, 'date' => '2026-11-25T20:00:00+00:00', 'status' => ['short' => 'AET'], 'referee' => 'Árbitro'],
            'league' => ['round' => 'Final'], 'teams' => ['home' => $equipo(1), 'away' => $equipo(2)],
            'score' => ['halftime' => ['home' => 0, 'away' => 0], 'fulltime' => ['home' => 1, 'away' => 1]],
        ]]]),
        '*/injuries*' => Http::response(['errors' => [], 'response' => [[
            'player' => ['id' => 9, 'name' => 'Lesionado', 'type' => 'Missing Fixture', 'reason' => 'Injury'],
            'team' => $equipo(2), 'fixture' => ['id' => 55],
        ]]]),
        '*/competitions/CL/scorers*' => Http::response(['filters' => ['season' => '2026'], 'scorers' => []]),
    ]);

    $this->artisan('datos:actualizar')->assertSuccessful();

    $stats = Fixture::sole()->stats()->sole();
    expect([$stats->corners, $stats->red_cards, (float) $stats->xg])->toBe([8, 0, 3.33])
        ->and(Injury::sole()->player_name)->toBe('Lesionado');
    // 3 a API-Football y solo los goleadores a football-data.org
    Http::assertSentCount(4);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'CL/matches'));
});

it('empareja nombres distintos y no adivina cuando hay dos candidatos', function () {
    $atletico = Team::create(['name' => 'Ath Madrid', 'country' => 'Spain']);
    Team::create(['name' => 'Arsenal', 'country' => 'England']);
    Team::create(['name' => 'Arsenal FC', 'country' => 'Argentina']);
    $e = app(Equivalencias::class);

    expect($e->equipo('api_football', '530', 'Atletico Madrid')->id)->toBe($atletico->id)
        ->and($atletico->fresh()->api_football_id)->toBe(530);

    $e->equipo('football_data_org', '57', 'Arsenal');
    expect(TeamAlias::where('external_id', '57')->value('status'))->toBe('nuevo');
});

it('deja al admin corregir un nombre y mueve los partidos', function () {
    $bueno = Team::create(['name' => 'Club Correcto']);
    fdoFalso();
    $this->artisan('datos:actualizar')->assertSuccessful();
    $alias = TeamAlias::where('name', 'Equipo Nuevo')->sole();
    $viejo = $alias->team_id;
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get('/admin/equipos')->assertOk()->assertSee('Equipo Nuevo');
    $this->actingAs($admin)->patch("/admin/equipos/{$alias->id}", ['equipo' => "Club Correcto #{$bueno->id}"])
        ->assertSessionHasNoErrors();

    expect(Fixture::sole()->away_team_id)->toBe($bueno->id)
        ->and(Scorer::sole()->team_id)->toBe($bueno->id)
        ->and(Team::find($viejo))->toBeNull();
    Http::assertSentCount(2);
});

it('no deja entrar a un usuario normal a las equivalencias', function () {
    $this->actingAs(User::factory()->create())->get('/admin/equipos')->assertForbidden();
});

it('al corregir un nombre une el partido que estaba repetido por fuente', function () {
    $atletico = Team::create(['name' => 'Ath Madrid', 'csv_name' => 'Ath Madrid', 'country' => 'Spain']);
    $bueno = Team::create(['name' => 'Club Correcto', 'csv_name' => 'Club Correcto']);
    // El mismo partido, ya guardado por otra fuente con su estadística
    $copia = Fixture::create([
        'season_id' => Competition::sole()->seasons()->sole()->id, 'home_team_id' => $atletico->id, 'away_team_id' => $bueno->id,
        'kickoff_at' => '2026-11-25 20:00:00', 'status' => 'FT', 'home_goals' => 1, 'away_goals' => 1,
    ]);
    $copia->stats()->create(['team_id' => $bueno->id, 'corners' => 7]);
    fdoFalso();
    $this->artisan('datos:actualizar')->assertSuccessful();
    expect(Fixture::count())->toBe(2);

    $alias = TeamAlias::where('name', 'Equipo Nuevo')->sole();
    $this->actingAs(User::factory()->admin()->create())
        ->patch("/admin/equipos/{$alias->id}", ['equipo' => "Club Correcto #{$bueno->id}"])
        ->assertSessionHasNoErrors();

    $partido = Fixture::sole();
    expect($partido->fdo_id)->toBe(900)
        ->and($partido->status)->toBe('FT')
        ->and($partido->stats()->where('team_id', $bueno->id)->value('corners'))->toBe(7);
});

it('guarda el calendario de una liga con CSV solo con equipos ya emparejados', function () {
    config(['fuentes.football_data_org' => [], 'fuentes.goleadores' => [], 'fuentes.calendario' => [140 => 'PD']]);
    $liga = Competition::create(['api_football_id' => 140, 'name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1']);
    $temporada = $liga->seasons()->create(['year' => 2026, 'current' => true]);
    $betis = Team::create(['name' => 'Betis', 'csv_name' => 'Betis', 'country' => 'Spain']);
    $getafe = Team::create(['name' => 'Getafe', 'csv_name' => 'Getafe', 'country' => 'Spain']);
    // El partido ya jugado llegó antes desde el CSV
    Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $betis->id, 'away_team_id' => $getafe->id,
        'kickoff_at' => '2026-08-21 19:00', 'status' => 'FT', 'home_goals' => 2, 'away_goals' => 1]);

    $equipo = fn (int $id, string $n) => ['id' => $id, 'name' => $n, 'shortName' => $n];
    $partido = fn (int $id, string $fecha, string $estado, array $local, array $visita, ?array $final = null) => [
        'id' => $id, 'utcDate' => $fecha, 'status' => $estado, 'matchday' => 2, 'homeTeam' => $local, 'awayTeam' => $visita,
        'score' => ['duration' => 'REGULAR', 'fullTime' => $final ?? ['home' => null, 'away' => null]],
    ];
    Http::fake(['api.football-data.org/v4/competitions/PD/matches' => Http::response(['matches' => [
        $partido(1, '2026-08-21T19:00:00Z', 'FINISHED', $equipo(90, 'Real Betis Balompié'), $equipo(91, 'Getafe CF'), ['home' => 2, 'away' => 1]),
        $partido(2, '2026-12-12T20:00:00Z', 'TIMED', $equipo(91, 'Getafe CF'), $equipo(90, 'Real Betis Balompié')),
        // Sin su nombre del CSV: no se guarda, para no crear un partido repetido
        $partido(3, '2026-12-13T20:00:00Z', 'TIMED', $equipo(92, 'Club Desconocido FC'), $equipo(90, 'Real Betis Balompié')),
    ]])]);

    $this->artisan('datos:actualizar')
        ->expectsOutputToContain('Club Desconocido FC')
        ->assertSuccessful();

    expect(Fixture::count())->toBe(2)
        ->and(Fixture::where('status', 'FT')->sole()->fdo_id)->toBe(1)
        ->and(Fixture::where('status', 'NS')->sole()->round)->toBe('Jornada 2');
});

it('espera su turno si se llenan las consultas del minuto', function () {
    Sleep::fake();
    // Al "dormir" pasa el minuto
    Sleep::whenFakingSleep(fn () => $this->travel(61)->seconds());
    fdoFalso();

    foreach (range(1, 10) as $i) {
        RateLimiter::hit('football-data-org', 60);
    }

    app(ClienteFootballDataOrg::class)->get('competitions/CL/matches');

    Sleep::assertSleptTimes(1);
});

it('no cambia el árbitro de la Premier por el nombre de football-data.org', function () {
    config(['fuentes.football_data_org' => [], 'fuentes.goleadores' => [], 'fuentes.calendario' => [39 => 'PL']]);
    $liga = Competition::create(['api_football_id' => 39, 'name' => 'Premier League', 'country' => 'England', 'type' => 'liga', 'csv_code' => 'E0']);
    $temporada = $liga->seasons()->create(['year' => 2026, 'current' => true]);
    $arsenal = Team::create(['name' => 'Arsenal', 'csv_name' => 'Arsenal', 'country' => 'England']);
    $chelsea = Team::create(['name' => 'Chelsea', 'csv_name' => 'Chelsea', 'country' => 'England']);
    Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $arsenal->id, 'away_team_id' => $chelsea->id,
        'kickoff_at' => '2026-12-12 15:00', 'status' => 'NS', 'referee' => 'M Oliver']);
    Http::fake(['*' => Http::response(['matches' => [[
        'id' => 5, 'utcDate' => '2026-12-12T15:00:00Z', 'status' => 'TIMED', 'homeTeam' => ['id' => 1, 'name' => 'Arsenal'],
        'awayTeam' => ['id' => 2, 'name' => 'Chelsea'], 'referees' => [['name' => 'Michael Oliver']],
    ]]])]);

    $this->artisan('datos:actualizar')->assertSuccessful();

    expect(Fixture::sole()->referee)->toBe('M Oliver');
});
