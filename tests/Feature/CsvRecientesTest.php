<?php

use App\Models\ApiUsage;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\FixtureStat;
use App\Models\OddsReference;
use App\Models\Team;
use Illuminate\Support\Facades\Http;

// csv:recientes: córners, tarjetas y remates de los partidos ya jugados, sin esperar al csv:importar de la semana
const RECIENTES = "\xEF\xBB\xBFDiv,Date,Time,HomeTeam,AwayTeam,FTHG,FTAG,HTHG,HTAG,Referee,HS,AS,HST,AST,HF,AF,HC,AC,HY,AY,HR,AR,B365H,B365D,B365A,BWH,B365>2.5,B365<2.5\r\n"
    // Sin estadísticas en nuestra base (el resultado llegó de football-data.org)
    ."E0,08/12/2026,20:00,Arsenal,Chelsea,2,1,1,0,M Oliver,14,9,6,3,10,12,7,4,1,3,0,0,1.9,3.5,4.2,1.95,1.8,2.0\r\n"
    // Ya completo: no se toca
    ."E0,08/12/2026,15:00,Liverpool,Everton,3,0,2,0,A Taylor,20,5,9,1,8,11,99,99,9,9,0,0,1.3,5.5,9.0,1.3,1.5,2.5\r\n"
    // Sin resultado todavía en nuestra base
    ."E0,09/12/2026,19:00,Tottenham,Fulham,1,1,0,1,S Hooper,12,11,4,4,9,9,6,5,2,2,0,1,2.1,3.4,3.3,2.1,1.9,1.9\r\n"
    // Le faltan los córners de la visita
    ."E0,09/12/2026,15:00,West Ham,Brentford,0,0,0,0,,8,10,2,3,13,10,5,6,2,1,0,0,2.5,3.3,2.8,2.5,2.1,1.7\r\n"
    // No lo tenemos (ni los equipos): no se crea
    ."E0,07/12/2026,15:00,Brighton,Wolves,2,2,1,1,,15,13,5,5,10,10,8,3,1,2,0,0,1.8,3.8,4.5,1.8,1.7,2.1\r\n";

beforeEach(function () {
    Http::preventStrayRequests();
    $this->travelTo('2026-12-10 12:00');
    $premier = Competition::create(['name' => 'Premier League', 'country' => 'England', 'type' => 'liga', 'csv_code' => 'E0', 'active' => true]);
    $temporada = $premier->seasons()->create(['year' => 2026, 'current' => true]);
    // Liga extra (no la seguimos): no se descarga
    Competition::create(['name' => 'Championship', 'country' => 'England', 'type' => 'liga', 'csv_code' => 'E1', 'active' => false])
        ->seasons()->create(['year' => 2026, 'current' => true]);

    $equipo = fn (string $n) => Team::firstOrCreate(['name' => $n, 'csv_name' => $n, 'country' => 'England']);
    $partido = fn (string $local, string $visita, string $hora, array $datos = []) => Fixture::create(['season_id' => $temporada->id,
        'home_team_id' => $equipo($local)->id, 'away_team_id' => $equipo($visita)->id, 'kickoff_at' => $hora] + $datos + ['status' => 'NS']);
    $completas = ['shots' => 10, 'shots_on_target' => 4, 'corners' => 5, 'fouls' => 10, 'yellow_cards' => 2, 'red_cards' => 0];

    $this->arsenal = $partido('Arsenal', 'Chelsea', '2026-12-08 20:00', ['status' => 'FT', 'home_goals' => 2, 'away_goals' => 1]);

    $this->liverpool = $partido('Liverpool', 'Everton', '2026-12-08 15:00', ['status' => 'FT', 'home_goals' => 3, 'away_goals' => 0]);
    foreach ([$this->liverpool->home_team_id, $this->liverpool->away_team_id] as $id) {
        $this->liverpool->stats()->create(['team_id' => $id] + $completas);
    }

    $this->spurs = $partido('Tottenham', 'Fulham', '2026-12-09 19:00');

    $this->westHam = $partido('West Ham', 'Brentford', '2026-12-09 15:00', ['status' => 'FT', 'home_goals' => 0, 'away_goals' => 0]);
    $this->westHam->stats()->create(['team_id' => $this->westHam->home_team_id] + $completas);
    $this->westHam->stats()->create(['team_id' => $this->westHam->away_team_id, 'corners' => null] + $completas);

    // Por jugar: no le falta nada todavía
    $partido('Newcastle', 'Aston Villa', '2026-12-12 15:00');
});

it('completa solo los partidos jugados a los que les faltan córners, tarjetas o remates', function () {
    Http::fake(['https://www.football-data.co.uk/mmz4281/2627/E0.csv' => Http::response(RECIENTES)]);
    $partidos = Fixture::count();
    $equipos = Team::count();

    $this->artisan('csv:recientes')
        ->expectsOutputToContain('Premier League: 3 partidos completados.')
        ->assertSuccessful();

    $stats = fn (Fixture $f, int $equipo) => FixtureStat::where(['fixture_id' => $f->id, 'team_id' => $equipo])->sole();

    expect($stats($this->arsenal, $this->arsenal->home_team_id)->only(['corners', 'yellow_cards', 'shots', 'shots_on_target']))
        ->toBe(['corners' => 7, 'yellow_cards' => 1, 'shots' => 14, 'shots_on_target' => 6])
        ->and($stats($this->arsenal, $this->arsenal->away_team_id)->corners)->toBe(4)
        // El resultado que faltaba
        ->and($this->spurs->fresh()->only(['status', 'home_goals', 'away_goals']))->toBe(['status' => 'FT', 'home_goals' => 1, 'away_goals' => 1])
        ->and($stats($this->spurs, $this->spurs->away_team_id)->red_cards)->toBe(1)
        ->and($stats($this->westHam, $this->westHam->away_team_id)->corners)->toBe(6)
        // El que ya estaba completo no cambia (el CSV dice 99 córners)
        ->and($stats($this->liverpool, $this->liverpool->home_team_id)->corners)->toBe(5)
        // No duplica partidos ni crea equipos (Brighton - Wolves no estaba)
        ->and(Fixture::count())->toBe($partidos)
        ->and(Team::count())->toBe($equipos)
        ->and(FixtureStat::count())->toBe(8);

    // Otra vez: ya no falta nada y no descarga
    $this->artisan('csv:recientes')->expectsOutputToContain('Premier League: 0 partidos completados.')->assertSuccessful();

    expect(Fixture::count())->toBe($partidos)
        ->and(FixtureStat::count())->toBe(8);
    Http::assertSentCount(1);
});

it('las cuotas del CSV van aparte, como en csv:importar, y no gasta consultas de ninguna API', function () {
    Http::fake(['https://www.football-data.co.uk/mmz4281/2627/E0.csv' => Http::response(RECIENTES)]);

    $this->artisan('csv:recientes')->assertSuccessful();

    // Solo Bet365, en odds_reference; el partido completo no recibe cuotas nuevas
    expect(OddsReference::where('fixture_id', $this->arsenal->id)->orderBy('id')->get(['market', 'selection', 'odd', 'moment'])->map->only(['market', 'selection', 'odd', 'moment'])->all())
        ->toEqual([
            ['market' => '1x2', 'selection' => 'local', 'odd' => 1.9, 'moment' => 'antes'],
            ['market' => '1x2', 'selection' => 'empate', 'odd' => 3.5, 'moment' => 'antes'],
            ['market' => '1x2', 'selection' => 'visita', 'odd' => 4.2, 'moment' => 'antes'],
            ['market' => 'goles_2.5', 'selection' => 'mas', 'odd' => 1.8, 'moment' => 'antes'],
            ['market' => 'goles_2.5', 'selection' => 'menos', 'odd' => 2.0, 'moment' => 'antes'],
        ])
        ->and(OddsReference::pluck('bookmaker')->unique()->all())->toBe(['Bet365'])
        ->and(OddsReference::where('fixture_id', $this->liverpool->id)->exists())->toBeFalse()
        // Nada pasó por el contador de consultas (API-Football ni football-data.org)
        ->and(ApiUsage::count())->toBe(0);

    // Solo se descargó el CSV de football-data.co.uk
    Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://www.football-data.co.uk/'));
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'api.football-data.org') || str_contains($r->url(), 'api-sports.io'));
});

it('sin partidos pendientes no descarga nada', function () {
    Fixture::whereIn('id', [$this->arsenal->id, $this->spurs->id, $this->westHam->id])->delete();
    Http::fake();

    $this->artisan('csv:recientes')->expectsOutputToContain('Premier League: 0 partidos completados.')->assertSuccessful();

    Http::assertNothingSent();
});

it('si el CSV aún no trae un partido, lo deja pendiente para la próxima corrida', function () {
    // El archivo todavía no tiene los partidos del 9 de diciembre
    $sinEl9 = implode("\r\n", array_filter(explode("\r\n", RECIENTES), fn ($l) => ! str_contains($l, '09/12/2026')));
    Http::fake(['https://www.football-data.co.uk/mmz4281/2627/E0.csv' => Http::response($sinEl9)]);

    $this->artisan('csv:recientes')
        ->expectsOutputToContain('Premier League: 1 partidos completados, 2 siguen sin datos.')
        ->assertSuccessful();

    expect($this->spurs->fresh()->status)->toBe('NS');
});

it('sin internet falla para que ponerse-al-dia lo reintente', function () {
    Http::fake(['*' => Http::response('', 503)]);

    $this->artisan('csv:recientes')->assertFailed();
});
