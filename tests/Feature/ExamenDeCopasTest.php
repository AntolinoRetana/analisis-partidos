<?php

use App\Futbol\Examen\CopasDelExamen;
use App\Models\ApiResponse;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Team;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

// Dos ligas de 4 equipos (2022 a 2024) y una Champions con cruces entre ellas en el estudio y en el examen 1
beforeEach(function () {
    congelarModeloParaPruebas();
    $this->ligas = [
        Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1']),
        Competition::create(['name' => 'Premiership', 'country' => 'Scotland', 'type' => 'liga', 'csv_code' => 'SC0']),
    ];
    $copa = Competition::create(['name' => 'UEFA Champions League', 'country' => 'World', 'type' => 'copa', 'api_football_id' => 2]);
    $this->equipos = [];

    foreach ($this->ligas as $i => $liga) {
        $this->equipos[$i] = collect(range(1, 4))->map(fn ($n) => Team::create(['name' => "Liga{$i} Equipo{$n}"]));

        foreach ([2022, 2023, 2024] as $anio) {
            $temporada = $liga->seasons()->create(['year' => $anio]);
            $dia = 0;

            foreach ($this->equipos[$i] as $local) {
                foreach ($this->equipos[$i] as $visita) {
                    if ($local->isNot($visita)) {
                        Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $local->id, 'away_team_id' => $visita->id,
                            'kickoff_at' => Carbon::parse("{$anio}-08-06")->addDays(7 * $dia++), 'status' => 'FT',
                            'home_goals' => 1 + $dia % 2, 'away_goals' => $dia % 2]);
                    }
                }
            }
        }
    }

    // Copa: la liga 0 es más fuerte. 2024/25 es el examen; el último partido es de la misma liga y va a prórroga
    $this->partidos = [];

    foreach ([2022, 2023, 2024] as $anio) {
        $temporada = $copa->seasons()->create(['year' => $anio]);

        foreach (range(0, 3) as $n) {
            foreach ([[0, 1, 10, 3, 0], [1, 0, 11, 1, 2]] as [$a, $b, $mes, $gl, $gv]) {
                $this->partidos[] = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $this->equipos[$a][$n]->id,
                    'away_team_id' => $this->equipos[$b][$n]->id, 'kickoff_at' => Carbon::parse("{$anio}-{$mes}-0".($n + 1)),
                    'status' => 'FT', 'home_goals' => $gl, 'away_goals' => $gv, 'round' => 'League Stage', 'api_football_id' => 9000 + count($this->partidos)]);
            }
        }
    }

    $this->final = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $this->equipos[0][0]->id,
        'away_team_id' => $this->equipos[0][1]->id, 'kickoff_at' => '2025-05-31 19:00', 'status' => 'AET',
        'home_goals' => 1, 'away_goals' => 1, 'round' => 'Final', 'api_football_id' => 8000]);

    $this->artisan('examen:correr', ['--periodo' => ['estudio', 'examen_1']])->assertSuccessful();
});

it('clasifica cada partido de copa con las reglas del modelo', function () {
    expect(app(CopasDelExamen::class)->clasificar())->toBe(DB::table('examen_opciones')->where('grupo', 'copas')->distinct()->count('fixture_id'));

    $clase = DB::table(CopasDelExamen::TABLA)->get()->keyBy('fixture_id');
    $cruce = $clase[$this->partidos[16]->id];
    $final = $clase[$this->final->id];

    expect($cruce->tipo)->toBe('europea')
        ->and($cruce->cruce)->toBe('otro_pais')
        ->and($cruce->division)->toBe('igual')
        // La liga 0 (local en este partido) es la más fuerte
        ->and($cruce->fuerte)->toBe('local')
        ->and($cruce->neutral)->toBe('no')
        ->and($final->cruce)->toBe('misma_liga')
        ->and($final->cambio)->toBe('ninguno')
        ->and($final->fuerte)->toBeNull()
        ->and($final->neutral)->toBe('si');
});

it('saca la división del código del CSV y clasifica las copas', function () {
    expect(array_map(fn ($c) => CopasDelExamen::division($c), ['E0', 'E1', 'E2', 'E3', 'SC0', 'SP1', 'SP2', 'D2', 'F1', 'new/ARG', 'B1', null]))
        ->toBe([1, 2, 3, 4, 1, 1, 2, 2, 1, 1, 1, null])
        ->and(CopasDelExamen::diferenciaDeDivision('E0', 'E2'))->toBe('2_o_mas')
        ->and(CopasDelExamen::diferenciaDeDivision('SP1', 'SP2'))->toBe('1')
        ->and(CopasDelExamen::diferenciaDeDivision('SP1', 'E0'))->toBe('igual')
        ->and(CopasDelExamen::tamanoDelCambio(-0.1))->toBe('chico')
        ->and(CopasDelExamen::tamanoDelCambio(0.3))->toBe('medio')
        ->and(CopasDelExamen::tamanoDelCambio(-0.7))->toBe('grande');

    $tipo = fn ($pais, $nombre) => CopasDelExamen::tipoDeCopa(new Competition(['country' => $pais, 'name' => $nombre]));
    expect($tipo('World', 'UEFA Europa League'))->toBe('europea')
        ->and($tipo('World', 'CONMEBOL Libertadores'))->toBe('america')
        ->and($tipo('Brazil', 'Copa Do Brasil'))->toBe('america')
        ->and($tipo('England', 'FA Cup'))->toBe('nacional');
});

it('compara el examen 1 con y sin tipo de cambio y reproduce lo guardado', function () {
    [$partidos, $mayor] = app(CopasDelExamen::class)->conYSinTipoDeCambio();

    $cruce = $partidos[$this->partidos[16]->id];
    expect($mayor)->toBeLessThan(0.0005)
        ->and(count($partidos))->toBe(9)
        ->and($cruce['cruce'])->toBe('ligas_distintas')
        // Sin tipo de cambio, el equipo de la liga fuerte pierde probabilidad
        ->and($cruce['sin']['local'])->toBeLessThan($cruce['con']['local'])
        ->and($partidos[$this->final->id]['sin'])->toEqual($partidos[$this->final->id]['con'])
        ->and($partidos[$this->final->id]['paso'])->toBe(['local' => 0, 'empate' => 1, 'visita' => 0]);
});

it('revisa el marcador de 90 minutos contra la respuesta original de la API', function () {
    $respuesta = fn (int $id, array $fulltime, ?array $extra = null) => ['fixture' => ['id' => $id],
        'score' => ['fulltime' => ['home' => $fulltime[0], 'away' => $fulltime[1]], 'extratime' => ['home' => $extra[0] ?? null, 'away' => $extra[1] ?? null]]];
    $p = $this->partidos[16];
    ApiResponse::create(['key' => 'fixtures?league=2&season=2024', 'fetched_at' => now(), 'payload' => ['response' => [
        $respuesta(8000, [1, 1], [1, 0]),
        $respuesta($p->api_football_id, [$p->home_goals, $p->away_goals]),
        $respuesta($this->partidos[17]->api_football_id, [5, 5]),
    ]]]);

    [$revisados, $iguales, $prorroga, $distintos] = app(CopasDelExamen::class)->marcadorDe90Minutos();
    expect([$revisados, $iguales, $prorroga])->toBe([3, 2, 1])
        ->and($distintos)->toHaveCount(1)
        ->and($distintos[0][0])->toBe($this->partidos[17]->id);

    // Si la API se equivoca y está corregido a mano, no cuenta como distinto
    config(['fuentes.correcciones_api_football' => [$this->partidos[17]->api_football_id => ['status' => 'FT',
        'home_goals' => $this->partidos[17]->home_goals, 'away_goals' => $this->partidos[17]->away_goals]]]);
    [, , , $distintos, $corregidos] = app(CopasDelExamen::class)->marcadorDe90Minutos();
    expect($distintos)->toBe([])->and($corregidos)->toBe(1);
});

it('muestra las copas por tipo, cruce, división, neutral y la conclusión sobre el tipo de cambio', function () {
    $antes = DB::table('examen_opciones')->count();

    expect(Artisan::call('examen:copas'))->toBe(0);
    expect(Artisan::output())->toContain('=== Por tipo de copa')
        ->toContain('Copas europeas (UEFA)')
        ->toContain('=== Por cruce')
        ->toContain('=== Por diferencia de división')
        ->toContain('=== Examen 1: el modelo con tipo de cambio')
        ->toContain('=== Partidos en campo neutral')
        ->toContain('=== Marcador de 90 minutos')
        ->toContain('¿funciona el tipo de cambio');
    expect(DB::table('examen_opciones')->count())->toBe($antes);
});
