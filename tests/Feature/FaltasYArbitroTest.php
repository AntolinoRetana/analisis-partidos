<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\FixtureStat;
use App\Models\Team;
use App\Models\User;
use App\Services\Presentacion\ArbitroDeLaTemporada;
use App\Services\Presentacion\NumerosDelPartido;
use Illuminate\Support\Carbon;

// Faltas (solo en "Cómo llegan" y "Esta temporada") y tarjetas del árbitro esta temporada: solo información
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-10 12:00', 'UTC'));
    $liga = Competition::create(['name' => 'Premier League', 'country' => 'England', 'type' => 'liga', 'csv_code' => 'E0', 'active' => true]);
    $this->temporada = $liga->seasons()->create(['year' => 2026, 'current' => true]);
    $this->anterior = $liga->seasons()->create(['year' => 2025, 'current' => false]);
    // [amarillas, rojas, faltas] de cada lado, o null sin estadísticas
    $this->partido = function ($temporada, string $l, string $v, string $inicio, ?string $arbitro, ?array $sl = null, ?array $sv = null) {
        $f = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => Team::firstOrCreate(['name' => $l])->id,
            'away_team_id' => Team::firstOrCreate(['name' => $v])->id, 'kickoff_at' => Carbon::parse($inicio, 'UTC'), 'referee' => $arbitro,
            'status' => $sl === null && str_starts_with($inicio, '2026-12-1') ? 'NS' : 'FT', 'home_goals' => $sl ? 1 : null, 'away_goals' => $sl ? 0 : null]);
        foreach ($sl ? [$f->home_team_id => $sl, $f->away_team_id => $sv] : [] as $equipo => [$am, $ro, $fa]) {
            FixtureStat::create(['fixture_id' => $f->id, 'team_id' => $equipo, 'yellow_cards' => $am, 'red_cards' => $ro, 'fouls' => $fa,
                'corners' => 5, 'shots' => 10, 'shots_on_target' => 4]);
        }

        return $f;
    };
});

it('el detalle de "Cómo llegan" suma las faltas a favor – en contra; lo del historial no las lleva', function () {
    $f = ($this->partido)($this->temporada, 'Arsenal', 'Chelsea', '2026-11-01 15:00', null, [2, 0, 12], [3, 1, 15]);

    expect(NumerosDelPartido::aFavorYEnContra($f, $f->away_team_id))->toContain(['nombre' => 'Faltas', 'favor' => 15, 'contra' => 12])
        ->and(array_column(NumerosDelPartido::delPartido($f, null), 'nombre'))->not->toContain('Faltas')
        ->and(NumerosDelPartido::totales($f))->not->toHaveKey('faltas');
});

it('tarjetas del árbitro por partido esta temporada (los dos equipos), solo con partidos con datos y antes de este', function () {
    ($this->partido)($this->temporada, 'Arsenal', 'Chelsea', '2026-09-01 15:00', 'M Oliver', [2, 0, 12], [3, 1, 15]);
    ($this->partido)($this->temporada, 'Everton', 'Leeds', '2026-10-01 15:00', 'M Oliver', [1, 0, 10], [2, 0, 9]);
    // No cuentan: sin estadísticas, otra temporada, otro árbitro y después del partido
    ($this->partido)($this->temporada, 'Fulham', 'Leeds', '2026-10-15 15:00', 'M Oliver');
    ($this->partido)($this->anterior, 'Arsenal', 'Leeds', '2025-10-01 15:00', 'M Oliver', [6, 2, 1], [6, 2, 1]);
    ($this->partido)($this->temporada, 'Arsenal', 'Fulham', '2026-10-20 15:00', 'A Taylor', [6, 2, 1], [6, 2, 1]);
    $hoy = ($this->partido)($this->temporada, 'Chelsea', 'Everton', '2026-12-13 15:00', 'M Oliver');
    ($this->partido)($this->temporada, 'Leeds', 'Everton', '2026-12-20 15:00', 'M Oliver', [6, 2, 1], [6, 2, 1]);

    $a = ArbitroDeLaTemporada::de($hoy);
    expect($a)->toBe(['arbitro' => 'M Oliver', 'partidos' => 2, 'amarillas' => 4.0, 'rojas' => 0.5])
        ->and(ArbitroDeLaTemporada::de(($this->partido)($this->temporada, 'Leeds', 'Fulham', '2026-12-14 15:00', null)))->toBeNull();

    $html = view('partidos._arbitro_temporada', ['arbitroTemporada' => $a])->render();
    expect(trim(preg_replace('/\s+/u', ' ', strip_tags($html))))
        ->toBe('M Oliver, esta temporada: 4.0 amarillas y 0.5 rojas por partido (2 partidos, los dos equipos).');
    // El reporte responde con el árbitro designado
    $this->actingAs(User::factory()->create())->get("/partidos/{$hoy->id}")->assertOk();
});
