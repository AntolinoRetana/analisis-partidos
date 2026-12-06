<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\FixtureStat;
use App\Models\Prediction;
use App\Models\Team;
use App\Models\User;
use App\Services\Presentacion\DueloDirecto;
use Illuminate\Support\Carbon;

// Derbis y duelo directo: solo presentación (lista, reporte y una tabla para medir en el historial)
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-10 12:00', 'UTC'));
    $this->usuario = User::factory()->create();
    $liga = Competition::create(['name' => 'Premier League', 'country' => 'England', 'type' => 'liga', 'csv_code' => 'E0', 'active' => true]);
    $this->temporada = $liga->seasons()->create(['year' => 2026, 'current' => true]);
    $this->partido = fn (string $l, string $v, string $inicio, ?int $gl = null, ?int $gv = null, ?array $mt = null) => Fixture::create([
        'season_id' => $this->temporada->id, 'home_team_id' => Team::firstOrCreate(['name' => $l])->id,
        'away_team_id' => Team::firstOrCreate(['name' => $v])->id, 'kickoff_at' => Carbon::parse($inicio, 'UTC'),
        'status' => $gl === null ? 'NS' : 'FT', 'home_goals' => $gl, 'away_goals' => $gv,
        'home_goals_ht' => $mt[0] ?? null, 'away_goals_ht' => $mt[1] ?? null]);
    $this->texto = fn (string $html) => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html))));
});

it('sabe cuáles son derbis, en cualquier orden, y la lista les pone el chip', function () {
    expect(DueloDirecto::esDerbi('Arsenal', 'Tottenham'))->toBeTrue()
        ->and(DueloDirecto::esDerbi('Tottenham', 'Arsenal'))->toBeTrue()
        ->and(DueloDirecto::esDerbi('Arsenal', 'Chelsea'))->toBeFalse();

    ($this->partido)('Tottenham', 'Arsenal', '2026-12-12 16:00');
    ($this->partido)('Chelsea', 'Everton', '2026-12-12 18:00');

    $html = $this->actingAs($this->usuario)->get('/dashboard?nivel=baja')->assertOk()->getContent();
    expect(substr_count($html, '>Derbi</span>'))->toBe(1)
        ->and(($this->texto)($html))->toContain('Premier League Derbi');
});

it('derbi: duelo directo a la vista con la racha, los promedios y el medio tiempo', function () {
    // Del más viejo al más nuevo: gana Tottenham (mayo 2022), gana Arsenal, empate y 3 victorias de Arsenal
    ($this->partido)('Tottenham', 'Arsenal', '2022-05-12 18:00', 3, 0, [2, 0]);
    ($this->partido)('Arsenal', 'Tottenham', '2023-01-15 16:00', 2, 0);
    ($this->partido)('Tottenham', 'Arsenal', '2023-10-01 16:00', 2, 2);
    ($this->partido)('Arsenal', 'Tottenham', '2024-04-28 13:00', 3, 2);
    ($this->partido)('Tottenham', 'Arsenal', '2025-01-15 20:00', 1, 2);
    $ultimo = ($this->partido)('Arsenal', 'Tottenham', '2026-09-20 15:00', 1, 0, [1, 0]);
    foreach ([$ultimo->home_team_id => [7, 2], $ultimo->away_team_id => [3, 1]] as $equipo => [$corners, $amarillas]) {
        FixtureStat::create(['fixture_id' => $ultimo->id, 'team_id' => $equipo, 'corners' => $corners, 'yellow_cards' => $amarillas, 'red_cards' => 0]);
    }
    ($this->partido)('Arsenal', 'Chelsea', '2026-10-01 15:00', 5, 0);
    $hoy = ($this->partido)('Tottenham', 'Arsenal', '2026-12-12 16:00');

    $d = DueloDirecto::de($hoy->load('homeTeam', 'awayTeam'));
    expect($d['total'])->toBe(6)
        ->and($d['rachas'])->toBe(['3 victorias seguidas de Arsenal', 'Arsenal no pierde desde mayo de 2022 (5 duelos)'])
        ->and($d['promedios'])->toBe(['goles' => ['nombre' => 'Goles', 'promedio' => 3.0, 'partidos' => 6],
            'corners' => ['nombre' => 'Córners', 'promedio' => 10.0, 'partidos' => 1], 'tarjetas' => ['nombre' => 'Tarjetas', 'promedio' => 3.0, 'partidos' => 1]]);

    $html = $this->actingAs($this->usuario)->get("/partidos/{$hoy->id}")->assertOk()->getContent();
    expect(($this->texto)($html))->toContain('Duelo directo Derbi 3 victorias seguidas de Arsenal Arsenal no pierde desde mayo de 2022 (5 duelos)')
        ->toContain('Goles 3.0 (6) Córners 10.0 (1) Tarjetas 3.0 (1)')
        ->toContain('20/09/26 Arsenal 1-0 Tottenham MT 1-0')
        ->toContain('12/05/22 Tottenham 3-0 Arsenal MT 2-0')
        ->toContain('Desde 2021/22')
        ->and($html)->toContain('x-data="{ abierto: true }"');
});

it('fuera de los derbis el duelo directo va plegado; sin enfrentamientos, no sale', function () {
    ($this->partido)('Chelsea', 'Everton', '2025-02-01 15:00', 1, 1);
    $hoy = ($this->partido)('Everton', 'Chelsea', '2026-12-12 16:00');
    $sinDuelos = ($this->partido)('Fulham', 'Brentford', '2026-12-12 16:00');

    $html = $this->actingAs($this->usuario)->get("/partidos/{$hoy->id}")->assertOk()->getContent();
    expect(($this->texto)($html))->toContain('Duelo directo (1)')->not->toContain('Derbi')
        ->and($html)->toContain('x-data="{ abierto: false }"');
    $this->actingAs($this->usuario)->get("/partidos/{$sinDuelos->id}")->assertOk()->assertDontSee('Duelo directo');
});

it('historial: aciertos en derbis contra los demás, en "Más detalles"', function () {
    foreach ([['Arsenal', 'Tottenham', 'acierto'], ['Chelsea', 'Everton', 'fallo']] as $i => [$l, $v, $resultado]) {
        $f = ($this->partido)($l, $v, '2026-12-0'.($i + 5).' 15:00', 1, 0);
        $p = Prediction::create(['fixture_id' => $f->id, 'model_version' => '2.6.1', 'fingerprint' => 'x', 'model' => 'liga',
            'data_until' => '2026-12-01', 'expected_home' => 1.5, 'expected_away' => 1.0, 'missing' => [], 'details' => []]);
        $p->forceFill(['updated_at' => $f->kickoff_at->copy()->subDay()])->save();
        $p->markets()->create(['market' => '1x2', 'selection' => 'local', 'probability' => 0.7, 'confidence' => 'media_alta', 'outcome' => $resultado, 'usual' => 0.45]);
    }

    $texto = ($this->texto)($this->actingAs($this->usuario)->get('/historial')->assertOk()->getContent());

    expect($texto)->toMatch('/Derbis y los demás Partidos Opc\. Part\. Dijo Pasó Diferencia Derbis 1 1 70\.0 % 100\.0 %.*Otros 1 1 70\.0 % 0\.0 %/u');
});
