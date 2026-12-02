<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\OddsReference;
use App\Models\Team;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
    Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true])
        ->seasons()->create(['year' => 2026, 'current' => true]);

    $csv = "\xEF\xBB\xBFDiv,Date,Time,HomeTeam,AwayTeam,FTHG,FTAG,HTHG,HTAG,Referee,HS,AS,HST,AST,HF,AF,HC,AC,HY,AY,HR,AR,HxG,AxG,B365H,B365D,B365A,BWH,MaxH,B365>2.5,B365<2.5\r\n"
        ."SP1,21/08/2026,20:00,Betis,Getafe,2,1,1,0,,14,7,6,2,10,15,8,3,1,4,0,1,1.45,0.6,1.8,3.4,4.5,1.85,1.9,2.1,1.7\r\n"
        ."SP1,28/08/2026,20:00,Getafe,Betis,,,,,,,,,,,,,,,,,,,,,,,,,\r\n"
        .",,,,,,,,,,,,,,,,,,,,,,,,,,,,\r\n";
    Http::fake(['*' => Http::response($csv)]);
});

it('guarda el partido jugado con sus estadísticas y la hora en UTC', function () {
    $this->artisan('csv:importar')->assertSuccessful();

    $partido = Fixture::sole();
    expect($partido->kickoff_at->format('Y-m-d H:i'))->toBe('2026-08-21 19:00')
        ->and([$partido->home_goals, $partido->away_goals])->toBe([2, 1])
        ->and($partido->stats()->where('team_id', $partido->home_team_id)->value('corners'))->toBe(8)
        ->and($partido->stats()->where('team_id', $partido->away_team_id)->value('red_cards'))->toBe(1)
        ->and((float) $partido->stats()->where('team_id', $partido->home_team_id)->value('xg'))->toBe(1.45);
    Http::assertSent(fn ($r) => $r->url() === 'https://www.football-data.co.uk/mmz4281/2627/SP1.csv');
});

it('guarda solo las cuotas de Bet365, en su tabla aparte', function () {
    $this->artisan('csv:importar')->assertSuccessful();

    expect(OddsReference::count())->toBe(5)
        ->and(OddsReference::pluck('bookmaker')->unique()->all())->toBe(['Bet365'])
        ->and((float) OddsReference::where('selection', 'local')->value('odd'))->toBe(1.8);
});

it('no duplica nada al importar otra vez', function () {
    $this->artisan('csv:importar')->assertSuccessful();
    $this->artisan('csv:importar')->assertSuccessful();

    expect([Fixture::count(), Team::count(), OddsReference::count()])->toBe([1, 2, 5]);
});

it('avisa sin romperse si no hay conexión', function () {
    Http::swap(new Illuminate\Http\Client\Factory);
    Http::fake(fn () => throw new Illuminate\Http\Client\ConnectionException('sin red'));
    Illuminate\Support\Sleep::fake();

    $this->artisan('csv:importar')->expectsOutputToContain('No se pudo conectar')->assertFailed();
});
