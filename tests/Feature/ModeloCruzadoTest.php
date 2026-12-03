<?php

use App\Futbol\Cruzado\CalibradorCruzado;
use App\Futbol\Cruzado\FactoresDelEstudio;
use App\Futbol\Cruzado\HistorialDeCopas;
use App\Futbol\Cruzado\ParametrosCruzados;
use App\Futbol\Cruzado\PartidoDeCopa;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Team;
use Illuminate\Support\Carbon;

// Dos ligas de 4 equipos (temporadas 2022 a 2024) y una copa europea con cruces entre ellas
beforeEach(function () {
    $this->ligas = [
        Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1']),
        Competition::create(['name' => 'Premiership', 'country' => 'Scotland', 'type' => 'liga', 'csv_code' => 'SC0']),
    ];
    $this->copa = Competition::create(['name' => 'UEFA Champions League', 'country' => 'World', 'type' => 'copa', 'api_football_id' => 2]);
    $this->equipos = [];

    foreach ($this->ligas as $i => $liga) {
        $equipos = collect(range(1, 4))->map(fn ($n) => Team::create(['name' => "Liga{$i} Equipo{$n}"]));
        $this->equipos[$i] = $equipos;

        foreach ([2022, 2023, 2024] as $anio) {
            $temporada = $liga->seasons()->create(['year' => $anio, 'starts_on' => "{$anio}-08-01", 'ends_on' => ($anio + 1).'-06-30']);
            $dia = 0;

            foreach ($equipos as $local) {
                foreach ($equipos as $visita) {
                    if ($local->isNot($visita)) {
                        Fixture::create([
                            'season_id' => $temporada->id, 'home_team_id' => $local->id, 'away_team_id' => $visita->id,
                            'kickoff_at' => Carbon::parse("{$anio}-08-06")->addDays(7 * $dia++), 'status' => 'FT',
                            'home_goals' => 1 + $dia % 2, 'away_goals' => $dia % 2,
                        ]);
                    }
                }
            }
        }
    }

    // Copa: el equipo de la liga 0 gana 3-0 en casa y 2-1 fuera (temporadas de estudio)
    foreach ([2022, 2023, 2024] as $anio) {
        $this->temporadasCopa[$anio] = $this->copa->seasons()->create(['year' => $anio, 'starts_on' => "{$anio}-07-01", 'ends_on' => ($anio + 1).'-06-10']);
    }

    foreach ([2022, 2023] as $anio) {
        foreach (range(0, 3) as $n) {
            $a = $this->equipos[0][$n];
            $b = $this->equipos[1][$n];
            partidoDeCopa($this->temporadasCopa[$anio], $a, $b, Carbon::parse("{$anio}-10-0".($n + 1)), 3, 0);
            partidoDeCopa($this->temporadasCopa[$anio], $b, $a, Carbon::parse("{$anio}-11-0".($n + 1)), 1, 2);
        }
    }
});

// Partido de copa terminado en la temporada indicada
function partidoDeCopa($temporada, Team $local, Team $visita, Carbon $fecha, int $gl, int $gv): void
{
    Fixture::create([
        'season_id' => $temporada->id, 'home_team_id' => $local->id, 'away_team_id' => $visita->id,
        'kickoff_at' => $fecha, 'status' => 'FT', 'home_goals' => $gl, 'away_goals' => $gv,
    ]);
}

test('los factores del estudio no cambian con las copas de los exámenes', function () {
    $antes = app(FactoresDelEstudio::class)->factores(recalcular: true);

    // Un resultado absurdo en 2024/25 (examen) no debe mover nada
    partidoDeCopa($this->temporadasCopa[2024], $this->equipos[1][0], $this->equipos[0][0], Carbon::parse('2024-10-02'), 9, 0);
    $despues = app(FactoresDelEstudio::class)->factores(recalcular: true);

    expect($despues->liga)->toEqual($antes->liga)
        ->and($antes->fuerzaDeLiga($this->ligas[0]->id))->toBeGreaterThan($antes->fuerzaDeLiga($this->ligas[1]->id));
});

test('el calibrador rechaza partidos de los exámenes', function () {
    $examen = new PartidoDeCopa(Carbon::parse('2024-09-17')->getTimestamp(), 1, false, 1, 2, 1, 2, 0, 0, 0, 0, 1, 0);

    expect(fn () => app(CalibradorCruzado::class)->pronosticar([$examen], 0, ParametrosCruzados::desdeConfig()))
        ->toThrow(InvalidArgumentException::class);
});

test('cada partido se pronostica sin conocer su propio resultado', function () {
    $partido = fn (int $gl) => new PartidoDeCopa(Carbon::parse('2023-10-04')->getTimestamp(), 1, false, 1, 2, 1, 2, 0, 0, 0, 0, $gl, 0);
    $previo = new PartidoDeCopa(Carbon::parse('2023-09-20')->getTimestamp(), 1, false, 1, 2, 1, 2, 0, 0, 0, 0, 2, 1);
    $calibrador = app(CalibradorCruzado::class);
    $p = ParametrosCruzados::desdeConfig();

    $uno = $calibrador->pronosticar([$previo, $partido(1)], Carbon::parse('2023-10-01')->getTimestamp(), $p);
    $otro = $calibrador->pronosticar([$previo, $partido(8)], Carbon::parse('2023-10-01')->getTimestamp(), $p);

    expect(array_slice($uno[0], 0, 2))->toEqual(array_slice($otro[0], 0, 2))
        ->and(CalibradorCruzado::lunes(Carbon::parse('2024-03-06 20:00', 'UTC')->getTimestamp()))
        ->toBe(Carbon::parse('2024-03-04', 'UTC')->getTimestamp());
});

test('calcula un partido entre ligas distintas', function () {
    $this->artisan('modelo:copa', ['local' => 'Liga1 Equipo1', 'visita' => 'Liga0 Equipo1', 'competicion' => 'UEFA Champions League', '--fecha' => '2024-09-20'])
        ->expectsOutputToContain('Goles esperados')
        ->expectsOutputToContain('Premiership (Scotland)')
        ->assertSuccessful();
});

test('la calibración cruzada lee solo el estudio', function () {
    partidoDeCopa($this->temporadasCopa[2024], $this->equipos[1][0], $this->equipos[0][0], Carbon::parse('2024-10-02'), 9, 0);

    // 8 partidos por temporada de estudio; se pronostican los 8 de 2023/24
    $this->artisan('modelo:calibrar-cruzado')
        ->expectsOutputToContain('16 con datos de liga de los dos equipos, 0 sin datos (no se usan). Se pronostican 8')
        ->expectsOutputToContain('Sin diferencia entre ligas')
        ->assertSuccessful();
});

test('ingresa un partido a mano sin duplicarlo', function () {
    $args = ['competicion' => 'UEFA Champions League', 'local' => 'Liga0 Equipo1', 'visita' => 'Liga1 Equipo2', 'fecha' => '2024-10-22 13:00'];

    $this->artisan('partido:ingresar', $args)->expectsOutputToContain('Guardado')->assertSuccessful();
    $this->artisan('partido:ingresar', [...$args, 'fecha' => '2024-10-23 13:00', '--marcador' => '2-1', '--neutral' => true])
        ->expectsOutputToContain('Actualizado')->assertSuccessful();

    $partido = Fixture::where('season_id', $this->temporadasCopa[2024]->id)->sole();
    expect($partido->home_goals)->toBe(2)
        ->and($partido->away_goals)->toBe(1)
        ->and($partido->status)->toBe('FT')
        ->and((bool) $partido->neutral)->toBeTrue()
        // 13:00 en El Salvador = 19:00 UTC
        ->and($partido->kickoff_at->format('Y-m-d H:i'))->toBe('2024-10-23 19:00');
});

test('el ingreso manual rechaza datos mal escritos', function () {
    Competition::create(['name' => 'Super Cup', 'country' => 'Spain', 'type' => 'copa']);
    Competition::create(['name' => 'Super Cup', 'country' => 'Italy', 'type' => 'copa']);
    $args = ['competicion' => 'UEFA Champions League', 'local' => 'Liga0 Equipo1', 'visita' => 'Liga1 Equipo2', 'fecha' => '2024-10-22 13:00'];

    $this->artisan('partido:ingresar', [...$args, '--marcador' => 'dos a uno'])->assertFailed();
    $this->artisan('partido:ingresar', [...$args, 'competicion' => 'Super Cup'])->expectsOutputToContain('Usa el id')->assertFailed();
    $this->artisan('partido:ingresar', [...$args, 'local' => 'Inventado'])->assertFailed();
    $this->artisan('partido:ingresar', [...$args, 'competicion' => 'Spain Super Cup'])->expectsOutputToContain('no tiene una temporada')->assertFailed();
});

test('guarda el pronóstico de un partido de copa con el modelo cruzado', function () {
    $this->travelTo('2024-09-10 12:00');
    $partido = Fixture::create(['season_id' => $this->temporadasCopa[2024]->id, 'home_team_id' => $this->equipos[1][0]->id,
        'away_team_id' => $this->equipos[0][1]->id, 'kickoff_at' => '2024-09-12 19:00', 'status' => 'NS']);

    $this->artisan('pronosticos:generar')->expectsOutputToContain('1 pronósticos guardados')->assertSuccessful();

    $p = Prediction::sole();
    expect($p->fixture_id)->toBe($partido->id)
        ->and($p->model)->toBe('cruzado')
        // El equipo de la liga fuerte es favorito aunque juegue fuera
        ->and($p->load('markets')->probabilidad('1x2', 'visita'))->toBeGreaterThan($p->probabilidad('1x2', 'local'))
        ->and($p->missing)->toContain('corners', 'tarjetas', 'remates', 'remates_a_puerta', 'liga_poco_fiable')
        ->and($p->details['visita']['factor_liga'])->toBeGreaterThan($p->details['local']['factor_liga']);
});

test('la caché de factores se renueva sola si cambian los datos del estudio', function () {
    $estudio = app(FactoresDelEstudio::class);
    $antes = $estudio->factores();
    $llave = $estudio->llave();

    // Un partido de los exámenes no cambia la llave
    partidoDeCopa($this->temporadasCopa[2024], $this->equipos[1][0], $this->equipos[0][0], Carbon::parse('2024-10-02'), 9, 0);
    expect($estudio->llave())->toBe($llave);

    // Corregir un resultado del estudio sí: sin pedir recalcular, los factores cambian
    $partido = Fixture::where('season_id', $this->temporadasCopa[2023]->id)->orderBy('kickoff_at')->first();
    $partido->update(['home_goals' => 0, 'away_goals' => 4]);
    $corregido = $estudio->factores();

    expect($estudio->llave())->not->toBe($llave)
        ->and($corregido->liga)->not->toEqual($antes->liga);

    // Un partido nuevo antes de los exámenes (por ejemplo, una copa de América recién descargada) también
    $llave = $estudio->llave();
    partidoDeCopa($this->temporadasCopa[2023], $this->equipos[0][1], $this->equipos[1][1], Carbon::parse('2024-03-05'), 1, 1);
    expect($estudio->llave())->not->toBe($llave);

    // Y también un cambio en la lista de copas
    $llave = $estudio->llave();
    config(['ligas.copas_cruzado' => [...config('ligas.copas_cruzado'), ['pais' => 'World', 'nombre' => 'CONMEBOL Libertadores']]]);
    expect($estudio->llave())->not->toBe($llave);
});

it('marca la cancha neutral según la copa y la ronda', function () {
    $neutral = fn (int $id, ?string $ronda, ?bool $marcado = null) => app(HistorialDeCopas::class)
        ->esNeutral((new Competition)->forceFill(['api_football_id' => $id]), $ronda, $marcado);

    // Final de la Libertadores: a un solo partido en cancha neutral
    expect($neutral(13, 'Final'))->toBeTrue()
        // Final de la Copa do Brasil: ida y vuelta
        ->and($neutral(73, 'Final'))->toBeFalse()
        // Copa Argentina: todo en cancha neutral
        ->and($neutral(130, 'Round of 32'))->toBeTrue()
        ->and($neutral(73, 'Semi-finals'))->toBeFalse()
        // Lo marcado a mano manda
        ->and($neutral(73, 'Final', true))->toBeTrue();
});
