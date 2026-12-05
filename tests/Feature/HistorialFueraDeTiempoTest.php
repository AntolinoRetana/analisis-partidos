<?php

use App\Apuestas\AnotadorDeApuestas;
use App\Apuestas\LiquidadorDeApuestas;
use App\Evaluacion\PracticaAutomatica;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Team;
use App\Models\User;
use App\Services\Historial\LectorDelHistorial;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// El historial con su propio candado: solo cuenta lo guardado antes del inicio
beforeEach(function () {
    // Jueves 3: se guardan los pronósticos y se anota una apuesta
    $this->travelTo(Carbon::parse('2026-12-03 08:00', 'UTC'));
    $liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $temporada = $liga->seasons()->create(['year' => 2026, 'current' => true]);

    $this->partido = function (string $local, string $visita, string $inicio, bool $pronostico = true) use ($temporada) {
        $f = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => Team::create(['name' => $local])->id,
            'away_team_id' => Team::create(['name' => $visita])->id, 'kickoff_at' => Carbon::parse($inicio, 'UTC'), 'status' => 'NS']);

        if ($pronostico) {
            $p = Prediction::create(['fixture_id' => $f->id, 'model_version' => '2.6.1', 'fingerprint' => 'x', 'model' => 'liga',
                'data_until' => '2026-12-02', 'expected_home' => 1.6, 'expected_away' => 1.0, 'missing' => [], 'details' => []]);

            foreach ([['1x2', 'local', 0.66, 'media_alta'], ['1x2', 'empate', 0.2, 'baja'], ['1x2', 'visita', 0.14, 'baja'], ['goles', 'mas_2.5', 0.57, 'media']] as [$m, $o, $prob, $nivel]) {
                $p->markets()->create(['market' => $m, 'selection' => $o, 'probability' => $prob, 'confidence' => $nivel, 'usual' => 0.45]);
            }
        }

        return $f;
    };

    // Los dos empiezan el sábado 5 a las 20:00; el pronóstico se recalcula el sábado a las 12:00
    $this->bien = ($this->partido)('Sevilla', 'Betis', '2026-12-05 20:00');
    $this->adelantado = ($this->partido)('Celta', 'Getafe', '2026-12-05 20:00');
    $yo = User::factory()->create();
    $yo->betSettings()->create(['valid_from' => '2026-12-01', 'bankroll' => 500, 'real_bankroll' => 1000, 'daily_limit' => 5, 'weekly_limit' => 10]);
    $this->apuesta = app(AnotadorDeApuestas::class)->anotar($yo, 'practica',
        [['pronostico' => $this->adelantado->predictions()->first(), 'mercado' => '1x2', 'opcion' => 'local', 'cuota' => 1.6]], 1);

    $this->travelTo(Carbon::parse('2026-12-05 12:00', 'UTC'));
    foreach ([$this->bien, $this->adelantado] as $f) {
        $f->predictions()->first()->touch();
    }

    // La fuente adelanta el del Celta a las 11:00: el pronóstico de las 12:00 queda después del inicio
    $this->adelantado->update(['kickoff_at' => Carbon::parse('2026-12-05 11:00', 'UTC')]);

    // Domingo: los dos terminaron 2-0
    $this->travelTo(Carbon::parse('2026-12-06 10:00', 'UTC'));
    foreach ([$this->bien, $this->adelantado] as $f) {
        $f->update(['status' => 'FT', 'home_goals' => 2, 'away_goals' => 0]);
    }
});

$resultados = fn (Fixture $f) => $f->predictions()->first()->markets()->orderBy('id')->pluck('outcome', 'selection')->all();

it('anota el cambio de hora de un partido con pronóstico, y solo si cambió', function () {
    // Sin pronóstico, o la misma hora: nada
    $sin = ($this->partido)('Elche', 'Osasuna', '2026-12-08 20:00', pronostico: false);
    $sin->update(['kickoff_at' => Carbon::parse('2026-12-08 18:00', 'UTC')]);
    $this->bien->update(['kickoff_at' => Carbon::parse('2026-12-05 20:00', 'UTC')]);

    expect(DB::table('cambios_de_hora')->get(['fixture_id', 'antes', 'despues', 'pronosticos'])->map(fn ($c) => (array) $c)->all())
        ->toBe([['fixture_id' => $this->adelantado->id, 'antes' => '2026-12-05 20:00:00', 'despues' => '2026-12-05 11:00:00', 'pronosticos' => 1]]);
});

it('el pronóstico guardado después del inicio queda fuera de tiempo y no cuenta', function () use ($resultados) {
    $this->artisan('historial:marcar')->assertSuccessful();

    expect($resultados($this->bien))->toBe(['local' => 'acierto', 'empate' => 'fallo', 'visita' => 'fallo', 'mas_2.5' => 'fallo'])
        ->and($resultados($this->adelantado))->toBe(array_fill_keys(['local', 'empate', 'visita', 'mas_2.5'], 'fuera_de_tiempo'));

    // No cuenta en el total ni en su versión; se cuenta y se muestra aparte
    $lector = app(LectorDelHistorial::class);
    expect(collect($lector->filas())->pluck('partido')->unique()->all())->toBe([$this->bien->id])
        ->and(collect($lector->filas('2.6.1'))->pluck('partido')->unique()->all())->toBe([$this->bien->id])
        ->and($lector->estados())->toMatchArray(['fuera_de_tiempo' => 4, 'acierto' => 1, 'fallo' => 3])
        ->and($lector->fueraDeTiempo())->toHaveCount(1);

    // Aunque el historial todavía no lo haya marcado, tampoco cuenta
    DB::table('prediction_markets')->where('prediction_id', $this->adelantado->predictions()->first()->id)->update(['outcome' => 'acierto']);
    expect(collect($lector->filas('2.6.1'))->pluck('partido')->unique()->all())->toBe([$this->bien->id]);

    $this->actingAs(User::factory()->create())->get('/historial')->assertOk()
        ->assertSeeText('4 fuera de tiempo')
        ->assertSeeText('Fuera de tiempo')
        ->assertSeeText('Celta – Getafe')
        ->assertSeeText('guardado 05/12 06:00 · inicio 05/12 05:00 · 4 opciones')
        ->assertSeeText('Cambios de hora de partidos con pronóstico')
        ->assertSeeText('05/12 14:00 → 05/12 05:00');
});

it('si el inicio vuelve a quedar después del pronóstico, se marca de nuevo', function () use ($resultados) {
    $this->artisan('historial:marcar')->assertSuccessful();
    $this->adelantado->update(['kickoff_at' => Carbon::parse('2026-12-05 20:00', 'UTC')]);
    $this->artisan('historial:marcar')->assertSuccessful();

    expect($resultados($this->adelantado))->toBe(['local' => 'acierto', 'empate' => 'fallo', 'visita' => 'fallo', 'mas_2.5' => 'fallo'])
        ->and(DB::table('cambios_de_hora')->where('fixture_id', $this->adelantado->id)->count())->toBe(2);
});

it('la apuesta de un pronóstico fuera de tiempo espera al usuario, y el fantasma la deja anulada', function () {
    // El fantasma apostó antes de que el inicio se adelantara (en ese momento el pronóstico estaba a tiempo)
    $this->adelantado->update(['kickoff_at' => Carbon::parse('2026-12-05 20:00', 'UTC')]);
    $this->artisan('historial:marcar')->assertSuccessful();
    app(PracticaAutomatica::class)->registrar();
    $fila = DB::table('practica_automatica')->where('fixture_id', $this->adelantado->id)->where('selection', 'local')->first();
    expect($fila->outcome)->toBe('acierto');

    // Se adelanta: fuera de tiempo
    $this->adelantado->update(['kickoff_at' => Carbon::parse('2026-12-05 11:00', 'UTC')]);
    $this->artisan('historial:marcar')->assertSuccessful();

    $liquidador = app(LiquidadorDeApuestas::class);
    $liquidador->liquidarTodas();
    expect($this->apuesta->fresh()->status)->toBe('pendiente')
        ->and($liquidador->esperaAlUsuario($this->apuesta->selections()->first()))->toBeTrue();

    app(PracticaAutomatica::class)->registrar();
    expect(DB::table('practica_automatica')->where('id', $fila->id)->value('outcome'))->toBe('anulada')
        ->and(DB::table('practica_automatica_cambios')->where('practica_automatica_id', $fila->id)->pluck('motivo')->unique()->all())->toBe(['fuera_de_tiempo']);
});
