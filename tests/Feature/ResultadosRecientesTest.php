<?php

use App\Apuestas\AnotadorDeApuestas;
use App\Models\ApiResponse;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Team;
use App\Models\TeamAlias;
use App\Models\User;
use App\Services\ApiFootball\ContadorDeConsultas;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

// Resultado final sin esperar al día siguiente: una consulta a football-data.org para todos los pendientes, o ninguna.
// Sábado 5 de diciembre: partidos de la Premier y de la Champions.
beforeEach(function () {
    Http::preventStrayRequests();
    Sleep::fake();
    config([
        'services.api_football.plan' => 'free',
        'services.football_data_org.key' => 'clave-de-prueba',
        'services.football_data_org.daily_limit' => 200,
        'fuentes.football_data_org' => [2 => 'CL', 71 => 'BSA'],
        'fuentes.calendario' => [39 => 'PL', 140 => 'PD'],
    ]);

    // Los pronósticos se guardan antes de todos los partidos (el historial solo cuenta esos)
    $this->travelTo(Carbon::parse('2026-12-03 08:00', 'UTC'));
    $temporada = fn (int $id, string $nombre, string $tipo) => Competition::create(['api_football_id' => $id, 'name' => $nombre,
        'country' => $tipo === 'liga' ? 'England' : 'World', 'type' => $tipo, 'active' => true])->seasons()->create(['year' => 2026, 'current' => true]);
    $premier = $temporada(39, 'Premier League', 'liga');
    $champions = $temporada(2, 'UEFA Champions League', 'copa');
    // Una liga que solo llega por CSV (sin football-data.org)
    $championship = Competition::create(['name' => 'Championship', 'country' => 'England', 'type' => 'liga', 'csv_code' => 'E1', 'active' => true])
        ->seasons()->create(['year' => 2026, 'current' => true]);

    $this->equipos = collect(['Arsenal', 'Chelsea', 'Liverpool', 'Everton', 'Leeds', 'Burnley'])->mapWithKeys(function ($n, $i) {
        $t = Team::create(['name' => $n, 'csv_name' => $n, 'country' => 'England']);
        TeamAlias::create(['source' => 'football_data_org', 'external_id' => (string) (100 + $i), 'name' => $n, 'team_id' => $t->id, 'status' => 'manual']);

        return [$n => $t];
    });

    $partido = function ($temporada, string $local, string $visita, string $inicio, ?int $fdo, bool $pronostico = true) {
        $f = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $this->equipos[$local]->id, 'away_team_id' => $this->equipos[$visita]->id,
            'kickoff_at' => Carbon::parse($inicio, 'UTC'), 'status' => 'NS', 'fdo_id' => $fdo]);

        if ($pronostico) {
            $p = Prediction::create(['fixture_id' => $f->id, 'model_version' => '2.6.1', 'fingerprint' => 'x', 'model' => 'liga',
                'data_until' => '2026-12-04', 'expected_home' => 1.6, 'expected_away' => 1.0, 'missing' => [], 'details' => []]);
            foreach ([['1x2', 'local', 0.6], ['1x2', 'empate', 0.22], ['1x2', 'visita', 0.18], ['goles', 'mas_2.5', 0.58], ['ambos_marcan', 'si', 0.52]] as [$m, $o, $prob]) {
                $p->markets()->create(['market' => $m, 'selection' => $o, 'probability' => $prob, 'confidence' => $prob >= 0.55 ? 'media' : 'baja']);
            }
        }

        return $f;
    };

    // Premier 12:30 UTC (con pronóstico y apuesta), Champions del viernes 20:00, Premier de las 17:30 (todavía no
    // pasan 2 horas), Championship (solo CSV), uno sin pronóstico y uno de hace 2 días (ya lo trae datos:actualizar)
    $this->premier = $partido($premier, 'Arsenal', 'Chelsea', '2026-12-05 12:30', 501);
    $this->champions = $partido($champions, 'Liverpool', 'Everton', '2026-12-04 20:00', 601);
    $this->tarde = $partido($premier, 'Leeds', 'Burnley', '2026-12-05 17:30', 502);
    $this->soloCsv = $partido($championship, 'Burnley', 'Leeds', '2026-12-05 12:30', null);
    $this->sinPronostico = $partido($premier, 'Chelsea', 'Arsenal', '2026-12-05 12:30', 503, pronostico: false);
    $this->viejo = $partido($premier, 'Everton', 'Liverpool', '2026-12-03 12:30', 504);

    $this->travelTo(Carbon::parse('2026-12-05 10:00', 'UTC'));
    $yo = User::factory()->create();
    $yo->betSettings()->create(['valid_from' => '2026-12-01', 'bankroll' => 500, 'real_bankroll' => 1000, 'daily_limit' => 5, 'weekly_limit' => 10]);
    $this->apuesta = app(AnotadorDeApuestas::class)->anotar($yo, 'practica',
        [['pronostico' => $this->premier->predictions()->first(), 'mercado' => '1x2', 'opcion' => 'local', 'cuota' => 1.8]], 1);
});

function respuestaFdo(): array
{
    $equipo = fn (int $id, string $n) => ['id' => $id, 'name' => $n, 'shortName' => $n];
    $partido = fn (int $id, string $codigo, string $fecha, int $l, string $ln, int $v, string $vn, string $estado, ?array $final) => [
        'id' => $id, 'utcDate' => $fecha, 'status' => $estado, 'matchday' => 15, 'competition' => ['id' => 1, 'code' => $codigo],
        'homeTeam' => $equipo($l, $ln), 'awayTeam' => $equipo($v, $vn),
        'score' => ['duration' => 'REGULAR', 'fullTime' => $final ?? ['home' => null, 'away' => null], 'halfTime' => ['home' => 1, 'away' => 0]],
        'odds' => ['homeWin' => 1.5],
    ];

    return ['matches' => [
        $partido(501, 'PL', '2026-12-05T12:30:00Z', 100, 'Arsenal', 101, 'Chelsea', 'FINISHED', ['home' => 2, 'away' => 1]),
        $partido(601, 'CL', '2026-12-04T20:00:00Z', 102, 'Liverpool', 103, 'Everton', 'FINISHED', ['home' => 0, 'away' => 0]),
        $partido(502, 'PL', '2026-12-05T17:30:00Z', 104, 'Leeds', 105, 'Burnley', 'IN_PLAY', null),
    ]];
}

it('si ningún partido espera su resultado, no consulta nada', function () {
    // Viernes 21:00: el de la Champions empezó hace solo 1 hora
    $this->travelTo(Carbon::parse('2026-12-04 21:00', 'UTC'));

    $this->artisan('resultados:recientes')->expectsOutputToContain('no se consultó nada')->assertSuccessful();
    Http::assertNothingSent();
    expect(app(ContadorDeConsultas::class)->usadas('football-data-org'))->toBe(0);
});

it('trae los pendientes con una sola consulta, marca el historial y liquida las apuestas', function () {
    Http::fake(['api.football-data.org/v4/matches*' => Http::response(respuestaFdo())]);
    $this->travelTo(Carbon::parse('2026-12-05 18:00', 'UTC'));

    $opciones = fn (Fixture $f) => $f->predictions()->first()->markets->mapWithKeys(fn ($m) => ["{$m->market}:{$m->selection}" => $m->outcome])->all();

    $this->artisan('resultados:recientes')
        ->expectsOutputToContain('2 partidos esperaban su resultado; 1 consulta; 2 ya lo tienen.')
        ->assertSuccessful();

    // Una consulta, todas las competiciones y fechas juntas (un día más por la fecha UTC)
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $r) => str_contains(urldecode($r->url()), 'matches?competitions=CL,PL&dateFrom=2026-12-04&dateTo=2026-12-06')
        && $r->header('X-Auth-Token') === ['clave-de-prueba']);

    expect([$this->premier->fresh()->status, $this->premier->fresh()->home_goals, $this->premier->fresh()->away_goals])->toBe(['FT', 2, 1])
        ->and($this->champions->fresh()->status)->toBe('FT')
        // El de las 17:30 sigue en juego; los demás no se tocan
        ->and($this->tarde->fresh()->status)->toBe('LIVE')
        ->and($this->soloCsv->fresh()->status)->toBe('NS')
        ->and($this->viejo->fresh()->status)->toBe('NS')
        // Historial marcado y apuesta liquidada sin esperar al día siguiente
        ->and($opciones($this->premier))->toMatchArray(['1x2:local' => 'acierto', '1x2:empate' => 'fallo', 'goles:mas_2.5' => 'acierto', 'ambos_marcan:si' => 'acierto'])
        ->and($opciones($this->champions))->toMatchArray(['1x2:local' => 'fallo', '1x2:empate' => 'acierto', 'goles:mas_2.5' => 'fallo'])
        ->and($this->apuesta->fresh()->status)->toBe('ganada')
        // Pasa por el contador y no guarda cuotas
        ->and(app(ContadorDeConsultas::class)->usadas('football-data-org'))->toBe(1)
        ->and(ApiResponse::all()->toJson())->not->toContain('homeWin');

    // Una hora después solo queda el de las 17:30: otra consulta, aunque haya una respuesta de hoy guardada
    $this->travelTo(Carbon::parse('2026-12-05 19:40', 'UTC'));
    $this->artisan('resultados:recientes')->expectsOutputToContain('1 partidos esperaban su resultado; 1 consulta; 0 ya lo tienen.');
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $r) => str_contains(urldecode($r->url()), 'competitions=PL&dateFrom=2026-12-05&dateTo=2026-12-06'));
});

it('al llegar al límite del día no consulta y espera a la próxima hora, sin error', function () {
    config(['services.football_data_org.daily_limit' => 0]);
    $this->travelTo(Carbon::parse('2026-12-05 18:00', 'UTC'));

    $this->artisan('resultados:recientes')
        ->expectsOutputToContain('Se alcanzó el límite de 0 consultas de hoy para football-data-org. Se reinicia a las 00:00 UTC. Se intenta en la próxima hora.')
        ->assertSuccessful();
    Http::assertNothingSent();
    expect($this->premier->fresh()->status)->toBe('NS');
});

it('si football-data.org pide esperar (429), sigue sin error', function () {
    Http::fake(['api.football-data.org/*' => Http::response(['message' => 'Too many requests'], 429)]);
    $this->travelTo(Carbon::parse('2026-12-05 18:00', 'UTC'));

    $this->artisan('resultados:recientes')->expectsOutputToContain('pidió esperar')->assertSuccessful();
    expect($this->premier->fresh()->status)->toBe('NS');
});

it('--ver muestra los pendientes sin consultar', function () {
    $this->travelTo(Carbon::parse('2026-12-05 18:00', 'UTC'));

    $this->artisan('resultados:recientes', ['--ver' => true])
        ->expectsOutputToContain('2 partidos esperan su resultado.')
        ->expectsOutputToContain('Arsenal - Chelsea')
        ->assertSuccessful();
    Http::assertNothingSent();
});

it('el reporte y la lista dicen "Final: 2-1" cuando ya terminó', function () {
    // (Sin pronóstico, para no armar uno completo: aquí solo se mira la vista)
    $this->travelTo(Carbon::parse('2026-12-05 18:00', 'UTC'));
    $usuario = User::factory()->create();
    $this->actingAs($usuario)->get(route('partidos.show', $this->sinPronostico))->assertOk()->assertDontSeeText('Final:');

    $this->sinPronostico->update(['status' => 'FT', 'home_goals' => 2, 'away_goals' => 1]);
    $this->actingAs($usuario)->get(route('partidos.show', $this->sinPronostico))->assertOk()->assertSeeText('Final: 2-1');
    $this->actingAs($usuario)->get(route('dashboard', ['dias' => 3]))->assertOk()->assertSeeText('Final: 2-1');
});

it('el texto final aclara prórroga, penales y mesa en el reporte', function () {
    $f = new Fixture(['status' => 'PEN', 'home_goals' => 1, 'away_goals' => 1]);

    expect($f->textoFinal())->toBe('Final: 1-1')
        ->and($f->textoFinal(true))->toBe('Final: 1-1 a los 90 minutos (se definió en penales)')
        ->and((new Fixture(['status' => 'NS']))->textoFinal())->toBeNull()
        ->and((new Fixture(['status' => 'LIVE', 'home_goals' => 1, 'away_goals' => 0]))->textoFinal())->toBeNull();
});
