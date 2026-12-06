<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\FixtureStat;
use App\Models\Team;
use App\Models\User;
use App\Services\Presentacion\LoDestacado;
use Illuminate\Support\Carbon;

// "Lo destacado": frases con reglas fijas, solo con partidos ya jugados antes del partido
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-10 12:00', 'UTC'));
    $this->liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $this->temporada = $this->liga->seasons()->create(['year' => 2026, 'current' => true]);
    $this->anterior = $this->liga->seasons()->create(['year' => 2025, 'current' => false]);
    $this->equipo = fn (string $n) => Team::firstOrCreate(['name' => $n]);
    $this->dia = 0;
    // Partido jugado (uno por día, en orden). $stats: [local, visita] con [córners, remates, xg] o null
    $this->jugado = function (string $local, string $visita, int $gl, int $gv, ?array $stats = null, ?array $mt = null, $temporada = null) {
        $f = Fixture::create(['season_id' => ($temporada ?? $this->temporada)->id, 'home_team_id' => ($this->equipo)($local)->id,
            'away_team_id' => ($this->equipo)($visita)->id, 'kickoff_at' => Carbon::parse('2026-08-01 20:00', 'UTC')->addDays($this->dia++),
            'status' => 'FT', 'home_goals' => $gl, 'away_goals' => $gv, 'home_goals_ht' => $mt[0] ?? null, 'away_goals_ht' => $mt[1] ?? null]);
        foreach ($stats ? [$f->home_team_id => $stats[0], $f->away_team_id => $stats[1]] : [] as $equipo => [$corners, $remates, $xg]) {
            FixtureStat::create(['fixture_id' => $f->id, 'team_id' => $equipo, 'corners' => $corners, 'shots' => $remates,
                'shots_on_target' => 4, 'yellow_cards' => 2, 'red_cards' => 0, 'fouls' => 11, 'xg' => $xg]);
        }

        return $f;
    };
    $this->proximo = fn (string $local, string $visita) => Fixture::create(['season_id' => $this->temporada->id,
        'home_team_id' => ($this->equipo)($local)->id, 'away_team_id' => ($this->equipo)($visita)->id,
        'kickoff_at' => '2026-12-14 20:00', 'status' => 'NS'])->load('homeTeam', 'awayTeam', 'season.competition');
    $this->textos = fn (Fixture $f) => array_map(fn ($x) => "{$x['texto']} ({$x['detalle']})", LoDestacado::de($f));
});

it('frecuencia con las líneas del rango, puesto en la liga y xG por remate, con su número de partidos', function () {
    config(['presentacion.destacado.frecuencia.partidos_minimo' => 3, 'presentacion.destacado.ranking.partidos_minimo' => 3,
        'presentacion.destacado.xg.partidos_minimo' => 3]);
    // Ida y vuelta entre 4 equipos, todo 0-0; Sevilla se crea al final (en los empates de promedio queda último)
    $equipos = ['Celta', 'Getafe', 'Elche', 'Sevilla'];
    foreach ($equipos as $l) {
        foreach ($equipos as $v) {
            if ($l !== $v) {
                // Sevilla en casa: 8 córners; los demás en casa, 3; de visita, 4. Sevilla: 0.20 de xG por remate
                ($this->jugado)($l, $v, 0, 0, [[$l === 'Sevilla' ? 8 : 3, 10, $l === 'Sevilla' ? 2.0 : 1.0], [4, 10, $v === 'Sevilla' ? 2.0 : 1.0]]);
            }
        }
    }

    $textos = ($this->textos)(($this->proximo)('Sevilla', 'Celta'));

    expect($textos)->toHaveCount(5)
        // 3 de 3 contra 3 de 12 en la liga (25 %)
        ->and($textos[0])->toBe('Sevilla tuvo 8 córners o más en 3 de sus 3 partidos en casa (3 partidos de liga; en la liga, 25 %)')
        ->and($textos)->toContain('Top 3 de la liga en córners a favor: Sevilla, 1.º de 4 (6.0 por partido) (6 partidos de liga)')
        ->toContain('Sevilla genera 0.20 goles esperados (xG) por remate: de los más altos de la liga (1.º de 4) (6 partidos de liga)');
});

it('racha actual de 4 o más (todas las competiciones) y el cuadro en el reporte', function () {
    foreach ([['Sevilla', 'Celta', 2, 0], ['Getafe', 'Sevilla', 0, 1], ['Sevilla', 'Elche', 3, 1], ['Osasuna', 'Sevilla', 1, 2], ['Sevilla', 'Betis', 1, 0]] as [$l, $v, $gl, $gv]) {
        ($this->jugado)($l, $v, $gl, $gv);
    }
    ($this->jugado)('Celta', 'Getafe', 1, 1);
    $hoy = ($this->proximo)('Sevilla', 'Getafe');

    expect(($this->textos)($hoy))->toBe(['Sevilla: 5 victorias seguidas: 9 goles a favor y 2 en contra (5 partidos, todas las competiciones)']);

    $html = $this->actingAs(User::factory()->create())->get("/partidos/{$hoy->id}")->assertOk()->getContent();
    $texto = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html))));
    expect($texto)->toContain('Lo destacado Sevilla: 5 victorias seguidas: 9 goles a favor y 2 en contra. 5 partidos, todas las competiciones');
});

it('medio tiempo con esta temporada y la anterior, si hay 8 casos y se aleja de la liga', function () {
    // Sevilla va perdiendo al descanso 8 veces (4 en cada temporada) y pierde todas; otros 8 remontan
    foreach (range(1, 8) as $i) {
        ($this->jugado)($i % 2 ? 'Sevilla' : "Rival {$i}", $i % 2 ? "Rival {$i}" : 'Sevilla', $i % 2 ? 0 : 2, $i % 2 ? 2 : 0,
            null, $i % 2 ? [0, 1] : [1, 0], $i <= 4 ? $this->anterior : $this->temporada);
        ($this->jugado)("Otro {$i}", "Rival {$i}", 2, 1, null, [0, 1], $i <= 4 ? $this->anterior : $this->temporada);
    }

    $textos = ($this->textos)(($this->proximo)('Sevilla', 'Celta'));

    expect($textos)->toContain('Sevilla, cuando va perdiendo al descanso: 0 G · 0 E · 8 P (8 partidos de liga, 2025/26 y 2026/27; en la liga no pierde el 50 %)');
});

it('sin nada llamativo, el cuadro no sale', function () {
    ($this->jugado)('Sevilla', 'Celta', 1, 0);
    ($this->jugado)('Getafe', 'Sevilla', 1, 1);
    $hoy = ($this->proximo)('Sevilla', 'Getafe');

    expect(LoDestacado::de($hoy))->toBe([]);
    $this->actingAs(User::factory()->create())->get("/partidos/{$hoy->id}")->assertOk()->assertDontSee('Lo destacado');
});
