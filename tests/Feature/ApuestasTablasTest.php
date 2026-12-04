<?php

use App\Models\Bet;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;

// Fase 5, paso 1: tablas de apuestas
beforeEach(function () {
    $liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $temporada = $liga->seasons()->create(['year' => 2026]);
    [$a, $b, $c] = [Team::create(['name' => 'A']), Team::create(['name' => 'B']), Team::create(['name' => 'C'])];
    $this->partidos = collect([[$a, $b], [$b, $c]])->map(fn ($x) => Fixture::create(['season_id' => $temporada->id,
        'home_team_id' => $x[0]->id, 'away_team_id' => $x[1]->id, 'kickoff_at' => Carbon::parse('2026-12-12 15:00', 'UTC'), 'status' => 'NS']));
    $this->pronosticos = $this->partidos->map(fn ($f) => Prediction::create(['fixture_id' => $f->id, 'model_version' => '2.6.1',
        'fingerprint' => 'x', 'model' => 'liga', 'data_until' => '2026-12-11', 'expected_home' => 1.5, 'expected_away' => 1.0, 'missing' => [], 'details' => []]));

    $this->apuesta = fn (User $u, array $partidos) => tap(Bet::create(['user_id' => $u->id, 'mode' => Bet::PRACTICA, 'units' => 1,
        'unit_value' => 5, 'stake' => 5, 'odd' => 1.8, 'placed_at' => now()]), function (Bet $bet) use ($partidos) {
            foreach ($partidos as $i) {
                $bet->selections()->create(['fixture_id' => $this->partidos[$i]->id, 'prediction_id' => $this->pronosticos[$i]->id,
                    'market' => '1x2', 'selection' => 'local', 'probability' => 0.6, 'confidence' => 'media', 'usual' => 0.45,
                    'model_version' => '2.6.1', 'odd' => 1.8]);
            }
        });
});

it('guarda la apuesta con la copia del pronóstico y cada usuario ve solo las suyas', function () {
    [$yo, $otro] = [User::factory()->create(), User::factory()->create()];
    ($this->apuesta)($yo, [0]);
    ($this->apuesta)($yo, [0, 1]);
    ($this->apuesta)($otro, [1]);

    expect(Bet::de($yo)->count())->toBe(2)
        ->and($yo->bets()->count())->toBe(2)
        ->and(Bet::de($otro)->sole()->selections->sole()->confidence)->toBe('media')
        ->and(Bet::de($yo)->get()->map->esFold()->all())->toBe([false, true])
        ->and(Bet::de($yo)->first()->status)->toBe('pendiente');
});

it('no deja dos selecciones del mismo partido en un fold', function () {
    expect(fn () => ($this->apuesta)(User::factory()->create(), [0, 0]))->toThrow(QueryException::class);
});

it('guarda cada cambio de ajustes como una fila con su fecha', function () {
    $yo = User::factory()->create();
    $yo->betSettings()->create(['valid_from' => '2026-12-04', 'bankroll' => 500]);
    $yo->betSettings()->create(['valid_from' => '2026-12-07', 'bankroll' => 500, 'stake_percent' => 2]);

    $ajuste = $yo->betSettings()->orderBy('valid_from')->first()->fresh();
    expect([$ajuste->stake_percent, $ajuste->daily_limit, $ajuste->weekly_limit, $ajuste->fold_max])->toBe([1.0, 3.0, 6.0, 3])
        ->and(fn () => $yo->betSettings()->create(['valid_from' => '2026-12-07', 'bankroll' => 600]))->toThrow(QueryException::class);
});
