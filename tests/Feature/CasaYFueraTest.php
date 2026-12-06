<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\FixtureStat;
use App\Models\Team;
use App\Models\User;
use App\Services\Presentacion\CasaYFuera;
use Illuminate\Support\Carbon;

// "Esta temporada · local en casa vs visita fuera": solo liga, temporada actual y antes del partido
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-10 12:00', 'UTC'));
    $liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $this->temporada = $liga->seasons()->create(['year' => 2026, 'current' => true]);
    $this->anterior = $liga->seasons()->create(['year' => 2025, 'current' => false]);
    $copa = Competition::create(['name' => 'Copa del Rey', 'country' => 'Spain', 'type' => 'copa', 'active' => true]);
    $this->copa = $copa->seasons()->create(['year' => 2026, 'current' => true]);
    $this->equipo = fn (string $n) => Team::firstOrCreate(['name' => $n]);
    // [córners, amarillas, rojas, remates, al arco, faltas] de cada lado, o null sin estadísticas
    $this->jugado = function ($temporada, string $local, string $visita, string $inicio, int $gl, int $gv, ?array $sl = null, ?array $sv = null) {
        $f = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => ($this->equipo)($local)->id, 'away_team_id' => ($this->equipo)($visita)->id,
            'kickoff_at' => Carbon::parse($inicio, 'UTC'), 'status' => 'FT', 'home_goals' => $gl, 'away_goals' => $gv]);
        foreach ($sl ? [$f->home_team_id => $sl, $f->away_team_id => $sv] : [] as $equipo => $v) {
            FixtureStat::create(['fixture_id' => $f->id, 'team_id' => $equipo, 'corners' => $v[0], 'yellow_cards' => $v[1], 'red_cards' => $v[2],
                'shots' => $v[3], 'shots_on_target' => $v[4], 'fouls' => $v[5]]);
        }

        return $f;
    };
});

it('promedia a favor y en contra del local en casa, solo liga de esta temporada y antes del partido', function () {
    ($this->jugado)($this->temporada, 'Sevilla', 'Celta', '2026-09-01 20:00', 2, 0, [6, 2, 0, 14, 5, 12], [3, 1, 0, 8, 2, 10]);
    ($this->jugado)($this->temporada, 'Sevilla', 'Getafe', '2026-10-01 20:00', 1, 1, [4, 1, 1, 10, 3, 14], [5, 3, 0, 9, 4, 11]);
    // Sin estadísticas todavía: cuenta en goles, no en los demás
    ($this->jugado)($this->temporada, 'Sevilla', 'Elche', '2026-12-08 20:00', 3, 2);
    // No cuentan: fuera de casa, otra temporada, copa y después del partido
    ($this->jugado)($this->temporada, 'Celta', 'Sevilla', '2026-09-15 20:00', 0, 5);
    ($this->jugado)($this->anterior, 'Sevilla', 'Celta', '2025-09-01 20:00', 9, 0);
    ($this->jugado)($this->copa, 'Sevilla', 'Celta', '2026-11-01 20:00', 7, 0);
    $hoy = Fixture::create(['season_id' => $this->temporada->id, 'home_team_id' => ($this->equipo)('Sevilla')->id,
        'away_team_id' => ($this->equipo)('Betis')->id, 'kickoff_at' => '2026-12-14 20:00', 'status' => 'NS']);
    ($this->jugado)($this->temporada, 'Sevilla', 'Osasuna', '2026-12-20 20:00', 4, 0);

    $r = CasaYFuera::de($hoy->load('homeTeam', 'awayTeam'));

    expect($r['local']['partidos'])->toBe(3)->and($r['local']['pocos'])->toBeTrue()
        ->and($r['local']['datos']['goles'])->toBe(['favor' => 2.0, 'contra' => 1.0, 'partidos' => 3])
        ->and($r['local']['datos']['corners'])->toBe(['favor' => 5.0, 'contra' => 4.0, 'partidos' => 2])
        ->and($r['local']['datos']['tarjetas'])->toBe(['favor' => 2.0, 'contra' => 2.0, 'partidos' => 2])
        ->and($r['local']['datos']['faltas'])->toBe(['favor' => 13.0, 'contra' => 10.5, 'partidos' => 2])
        ->and($r['visita']['partidos'])->toBe(0)->and($r['visita']['datos']['goles'])->toBeNull();
});

it('reporte: el cuadro con las dos columnas, "pocos datos" con menos de 4 y "—" sin datos', function () {
    foreach (['Celta', 'Getafe', 'Elche', 'Osasuna'] as $i => $rival) {
        ($this->jugado)($this->temporada, 'Sevilla', $rival, '2026-0'.($i + 5).'-01 20:00', 2, 1, [6, 2, 0, 14, 5, 12], [4, 1, 0, 9, 3, 11]);
    }
    ($this->jugado)($this->temporada, 'Alaves', 'Betis', '2026-09-01 20:00', 0, 1);
    $hoy = Fixture::create(['season_id' => $this->temporada->id, 'home_team_id' => ($this->equipo)('Sevilla')->id,
        'away_team_id' => ($this->equipo)('Betis')->id, 'kickoff_at' => '2026-12-14 20:00', 'status' => 'NS']);

    $html = $this->actingAs(User::factory()->create())->get("/partidos/{$hoy->id}")->assertOk()->getContent();
    $texto = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html))));

    expect($texto)->toContain('Esta temporada · Sevilla en casa vs Betis fuera')
        ->toContain('Sevilla en casa 4 partidos Betis fuera 1 partido pocos datos')
        ->toContain('Goles 2.0 – 1.0 1.0 – 0.0')
        ->toContain('Remates 14.0 – 9.0 —')
        ->toContain('Faltas 12.0 – 11.0 —')
        ->and(substr_count($texto, 'pocos datos'))->toBe(1);
});
