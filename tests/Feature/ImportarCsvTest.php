<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\OddsReference;
use App\Models\Team;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Http::preventStrayRequests();
    Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true])
        ->seasons()->create(['year' => 2026, 'current' => true]);

    $csv = "\xEF\xBB\xBFDiv,Date,Time,HomeTeam,AwayTeam,FTHG,FTAG,HTHG,HTAG,Referee,HS,AS,HST,AST,HF,AF,HC,AC,HY,AY,HR,AR,HxG,AxG,B365H,B365D,B365A,BWH,MaxH,B365>2.5,B365<2.5,B365CH,B365C>2.5\r\n"
        ."SP1,21/08/2026,20:00,Betis,Getafe,2,1,1,0,,14,7,6,2,10,15,8,3,1,4,0,1,1.45,0.6,1.8,3.4,4.5,1.85,1.9,2.1,1.7,1.75,2.05\r\n"
        ."SP1,28/08/2026,20:00,Getafe,Betis,,,,,,,,,,,,,,,,,,,,,,,,,,,\r\n"
        .",,,,,,,,,,,,,,,,,,,,,,,,,,,,,,\r\n";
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

it('guarda solo las cuotas de Bet365, en su tabla aparte, la de antes del partido y la de cierre', function () {
    $this->artisan('csv:importar')->assertSuccessful();

    expect(OddsReference::count())->toBe(7)
        ->and(OddsReference::pluck('bookmaker')->unique()->all())->toBe(['Bet365'])
        ->and((float) OddsReference::where(['selection' => 'local', 'moment' => 'antes'])->value('odd'))->toBe(1.8)
        ->and((float) OddsReference::where(['selection' => 'local', 'moment' => 'cierre'])->value('odd'))->toBe(1.75)
        ->and((float) OddsReference::where(['market' => 'goles_2.5', 'selection' => 'mas', 'moment' => 'cierre'])->value('odd'))->toBe(2.05);
});

it('no duplica nada al importar otra vez', function () {
    $this->artisan('csv:importar')->assertSuccessful();
    $this->artisan('csv:importar')->assertSuccessful();

    expect([Fixture::count(), Team::count(), OddsReference::count()])->toBe([1, 2, 7]);
});

it('guarda por separado el mismo cruce jugado dos veces en una temporada (Escocia, playoffs)', function () {
    Competition::create(['name' => 'Premiership', 'country' => 'Scotland', 'type' => 'liga', 'csv_code' => 'SC0'])
        ->seasons()->create(['year' => 2026, 'current' => true]);
    Http::swap(new Factory);
    Http::fake([
        '*/SC0.csv' => Http::response("Div,Date,Time,HomeTeam,AwayTeam,FTHG,FTAG\r\n"
            ."SC0,15/08/2026,15:00,Celtic,Rangers,2,0\r\n"
            ."SC0,02/01/2027,12:00,Celtic,Rangers,1,1\r\n"),
        '*' => Http::response("Div,Date,Time,HomeTeam,AwayTeam,FTHG\r\n"),
    ]);

    $this->artisan('csv:importar', ['--liga' => ['SC0']])->assertSuccessful();
    $this->artisan('csv:importar', ['--liga' => ['SC0']])->assertSuccessful();

    expect(Fixture::orderBy('kickoff_at')->get()->map(fn ($x) => "{$x->home_goals}-{$x->away_goals}")->all())->toBe(['2-0', '1-1']);
});

it('avisa sin romperse si no hay conexión', function () {
    Http::swap(new Factory);
    Http::fake(fn () => throw new ConnectionException('sin red'));
    Sleep::fake();

    $this->artisan('csv:importar')->expectsOutputToContain('No se pudo conectar')->assertFailed();
});

it('importa los archivos "new/" por temporada, aunque la liga no esté activa', function () {
    Competition::create(['name' => 'Liga MX', 'country' => 'Mexico', 'type' => 'liga', 'csv_code' => 'new/MEX', 'active' => false])
        ->seasons()->create(['year' => 2026, 'current' => true]);
    $csv = "Country,League,Season,Date,Time,Home,Away,HG,AG,Res,PSCH,B365CH,B365CD,B365CA,AvgCH\r\n"
        ."Mexico,Liga MX,2025/2026,10/05/2026,02:00,Toluca,Atlas,1,0,H,1.5,1.5,4,6,1.5\r\n"
        ."Mexico,Liga MX,2026/2027,26/11/2026,01:00,Toluca,Atlas,2,0,H,1.4,1.42,5,7,1.4\r\n"
        // Mismo local y visita en la misma temporada (liguilla): es otro partido
        ."Mexico,Liga MX,2026/2027,10/12/2026,01:00,Toluca,Atlas,3,1,H,1.4,,,,1.4\r\n";
    Http::swap(new Factory);
    Http::fake([
        '*/new/MEX.csv' => Http::response($csv),
        '*' => Http::response("Div,Date,Time,HomeTeam,AwayTeam,FTHG\r\n"),
    ]);

    $this->artisan('csv:importar')->assertSuccessful();
    $this->artisan('csv:importar')->assertSuccessful();

    $mx = Fixture::whereHas('season.competition', fn ($q) => $q->where('csv_code', 'new/MEX'))->orderBy('kickoff_at')->get();
    expect($mx->map(fn ($x) => "{$x->home_goals}-{$x->away_goals}")->all())->toBe(['2-0', '3-1'])
        ->and($mx[0]->kickoff_at->format('Y-m-d H:i'))->toBe('2026-11-26 01:00')
        ->and($mx[0]->stats()->count())->toBe(0)
        // Solo la cuota de Bet365 al cierre, en su tabla aparte
        ->and(OddsReference::where('fixture_id', $mx[0]->id)->pluck('odd', 'selection')->map(fn ($v) => (float) $v)->all())
        ->toEqual(['local' => 1.42, 'empate' => 5.0, 'visita' => 7.0])
        ->and(OddsReference::where('fixture_id', $mx[0]->id)->pluck('moment')->unique()->all())->toBe(['cierre']);
    Http::assertSentCount(4);
});

it('rechaza una descarga que llegó cortada', function () {
    Http::swap(new Factory);
    Http::fake(['*' => Http::response("Div,Date,Time,HomeTeam,AwayTeam,FTHG\r\nSP1,21/08/2026,20:00,Betis,Getafe,2\r\n", 200, ['Content-Length' => 9999])]);

    $this->artisan('csv:importar')->expectsOutputToContain('llegó incompleta')->assertFailed();
    expect(Fixture::count())->toBe(0);
});
