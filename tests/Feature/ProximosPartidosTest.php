<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\OddsReference;
use App\Models\Team;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

const PROXIMOS = "\xEF\xBB\xBFDiv,Date,Time,HomeTeam,AwayTeam,Referee,B365H,B365D,B365A,BWH,B365>2.5,B365<2.5\r\n"
    ."E0,12/12/2026,15:00,Arsenal,Chelsea,M Oliver,1.9,3.5,4.2,1.95,1.8,2.0\r\n"
    // Liga que no cargamos
    ."SC1,12/12/2026,15:00,Partick,Ayr,,2.1,3.2,3.4,2.0,1.9,1.9\r\n";

const PROXIMOS_NUEVAS = "Country,League,Date,Time,Home,Away,PSH,PSD,PSA,B365H,B365D,B365A\r\n"
    ."Mexico,Liga MX,13/12/2026,02:00,Toluca,Atlas,1.5,4,6,1.48,4.2,6.5\r\n";

beforeEach(function () {
    Http::preventStrayRequests();
    $this->premier = Competition::create(['name' => 'Premier League', 'country' => 'England', 'type' => 'liga', 'csv_code' => 'E0', 'active' => true]);
    $this->premier->seasons()->create(['year' => 2026, 'current' => true, 'starts_on' => '2026-08-21', 'ends_on' => '2027-05-30']);
    $this->mx = Competition::create(['name' => 'Liga MX', 'country' => 'Mexico', 'type' => 'liga', 'csv_code' => 'new/MEX']);
    // La API dio un fin de temporada corto: la liguilla cae después
    $this->mx->seasons()->create(['year' => 2026, 'current' => true, 'starts_on' => '2026-07-17', 'ends_on' => '2026-12-05']);
    $this->travelTo('2026-12-10 12:00');
});

function archivosProximos(string $europeas = PROXIMOS): void
{
    Http::fake([
        '*/fixtures.csv' => Http::response($europeas),
        '*/new_league_fixtures.csv' => Http::response(PROXIMOS_NUEVAS),
    ]);
}

it('guarda los próximos partidos con hora, árbitro y solo las cuotas de Bet365 aparte', function () {
    archivosProximos();

    $this->artisan('csv:proximos')
        ->expectsOutputToContain('Premier League (England): 1 partidos.')
        ->expectsOutputToContain('Sin guardar: SC1.')
        ->assertSuccessful();
    $this->artisan('csv:proximos')->assertSuccessful();

    $arsenal = Fixture::whereHas('homeTeam', fn ($q) => $q->where('csv_name', 'Arsenal'))->sole();
    expect(Fixture::count())->toBe(2)
        ->and($arsenal->status)->toBe('NS')
        ->and($arsenal->referee)->toBe('M Oliver')
        ->and($arsenal->kickoff_at->format('Y-m-d H:i'))->toBe('2026-12-12 15:00')
        ->and(OddsReference::where('fixture_id', $arsenal->id)->count())->toBe(5)
        ->and(OddsReference::pluck('bookmaker')->unique()->all())->toBe(['Bet365'])
        ->and(Fixture::where('season_id', $this->mx->seasons()->value('id'))->count())->toBe(1);
});

it('el resultado completa el mismo partido, aunque se haya aplazado', function () {
    archivosProximos();
    $this->artisan('csv:proximos')->assertSuccessful();

    // Se jugó 10 días después de lo previsto
    Http::swap(new Factory);
    Http::fake(['*' => Http::response("Div,Date,Time,HomeTeam,AwayTeam,FTHG,FTAG,Referee\r\nE0,22/12/2026,20:00,Arsenal,Chelsea,2,0,\r\n")]);
    $this->artisan('csv:importar', ['--liga' => ['E0']])->assertSuccessful();

    $partido = Fixture::whereHas('season.competition', fn ($q) => $q->where('csv_code', 'E0'))->sole();
    expect([$partido->status, $partido->home_goals, $partido->away_goals])->toBe(['FT', 2, 0])
        // El árbitro vacío del resultado no borra el que ya estaba
        ->and($partido->referee)->toBe('M Oliver');
});

it('no toca un partido que ya terminó', function () {
    $arsenal = Team::create(['name' => 'Arsenal', 'csv_name' => 'Arsenal', 'country' => 'England']);
    $chelsea = Team::create(['name' => 'Chelsea', 'csv_name' => 'Chelsea', 'country' => 'England']);
    Fixture::create(['season_id' => $this->premier->seasons()->value('id'), 'home_team_id' => $arsenal->id, 'away_team_id' => $chelsea->id,
        'kickoff_at' => '2026-12-12 15:00', 'status' => 'FT', 'home_goals' => 1, 'away_goals' => 1]);
    archivosProximos();

    $this->artisan('csv:proximos')->assertSuccessful();

    expect(Fixture::where('home_team_id', $arsenal->id)->sole()->only(['status', 'home_goals']))->toBe(['status' => 'FT', 'home_goals' => 1]);
});

it('lista los próximos partidos en hora de El Salvador', function () {
    archivosProximos();
    $this->artisan('csv:proximos')->assertSuccessful();

    // 15:00 en Londres = 09:00 en El Salvador. La Liga MX no está activa: no sale si no se pide.
    $this->artisan('partidos:proximos')
        ->expectsOutputToContain('09:00 | Premier League (England) | Arsenal - Chelsea')
        ->doesntExpectOutputToContain('Toluca')
        ->assertSuccessful();
    $this->artisan('partidos:proximos', ['--competicion' => 'Liga MX'])->expectsOutputToContain('Toluca - Atlas')->assertSuccessful();
    $this->artisan('partidos:proximos', ['--dias' => 1])->expectsOutputToContain('No hay partidos')->assertSuccessful();
});
