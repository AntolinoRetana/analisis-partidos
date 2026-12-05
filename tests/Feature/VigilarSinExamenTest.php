<?php

use App\Console\Commands\VigilarSinExamen;
use App\Futbol\Conteos\MercadosDeConteo;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Team;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;

// Un partido de liga ya jugado (con árbitro de historial, xG y goleador) y uno de copa (modelo cruzado), con los
// pronósticos guardados antes del inicio (el historial solo cuenta esos)
beforeEach(function () {
    $this->travelTo('2026-11-28 10:00');
    $liga = Competition::create(['name' => 'Premier League', 'country' => 'England', 'type' => 'liga', 'csv_code' => 'E0', 'active' => true]);
    $copa = Competition::create(['name' => 'FA Cup', 'country' => 'England', 'type' => 'copa', 'active' => true]);
    [$a, $b] = [Team::create(['name' => 'A']), Team::create(['name' => 'B'])];

    $pronostico = function (Competition $c, string $modelo, array $detalles, array $opciones) use ($a, $b) {
        $f = Fixture::create(['season_id' => $c->seasons()->create(['year' => 2026])->id, 'home_team_id' => $a->id, 'away_team_id' => $b->id,
            'kickoff_at' => Carbon::parse('2026-11-28 15:00', 'UTC'), 'status' => 'FT', 'home_goals' => 2, 'away_goals' => 1]);
        $p = Prediction::create(['fixture_id' => $f->id, 'model_version' => '2.6', 'fingerprint' => 'x', 'model' => $modelo,
            'data_until' => '2026-11-28', 'expected_home' => 1.6, 'expected_away' => 1.1, 'missing' => [], 'details' => $detalles]);

        foreach ($opciones as [$mercado, $opcion, $prob, $nivel, $resultado, $usual]) {
            $p->markets()->create(['market' => $mercado, 'selection' => $opcion, 'probability' => $prob, 'confidence' => $nivel,
                'outcome' => $resultado, 'usual' => $usual]);
        }
    };

    // Tarjetas con árbitro: medias 2.2 y 2.0 ya multiplicadas por su factor 1.1
    $this->m = (new MercadosDeConteo(2.2, 2.0, null))->todos(config('modelo.lineas.tarjetas'));
    $pronostico($liga, 'liga', [
        'conteos' => ['tarjetas' => ['local' => 2.2, 'visita' => 2.0, 'arbitro' => 'M Oliver', 'factor_arbitro' => 1.1, 'partidos_arbitro' => 40]],
        'xg' => ['local' => 0.5, 'empate' => 0.25, 'visita' => 0.25, 'mas_2.5' => 0.6, 'ambos' => 0.55],
    ], [
        ['tarjetas_total', 'mas_3.5', $this->m['total_mas']['3.5'], 'media', 'acierto', 0.6],
        ['tarjetas_local', 'mas_0.5', $this->m['local_mas']['0.5'], 'media', 'acierto', 0.8],
        ['goleador_local', 'Jugador', 0.42, 'baja', 'acierto', null],
        ['doblete_local', 'Jugador', 0.06, null, 'fallo', null],
        ['1x2', 'local', 0.55, 'media', 'acierto', 0.45],
        ['1x2', 'empate', 0.25, 'baja', 'fallo', 0.27],
        ['1x2', 'visita', 0.20, 'baja', 'fallo', 0.28],
        ['goles', 'mas_2.5', 0.52, 'baja', 'acierto', 0.5],
        ['ambos_marcan', 'si', 0.5, 'baja', 'acierto', 0.5],
    ]);
    $pronostico($copa, 'cruzado', [], [['1x2', 'local', 0.6, 'media', 'acierto', 0.45], ['1x2', 'visita', 0.2, 'baja', 'fallo', 0.3]]);
    $this->travelBack();
});

it('da la probabilidad de cada opción de tarjetas', function () {
    expect(VigilarSinExamen::probabilidadDeTarjetas($this->m, 'tarjetas_total', 'menos_4.5'))->toEqualWithDelta(1 - $this->m['total_mas']['4.5'], 1e-12)
        ->and(VigilarSinExamen::probabilidadDeTarjetas($this->m, 'tarjetas_visita', 'mas_1.5'))->toBe($this->m['visita_mas']['1.5'])
        ->and(VigilarSinExamen::probabilidadDeTarjetas($this->m, 'tarjetas_ambos', 'no'))->toEqualWithDelta(1 - $this->m['ambos_al_menos_uno'], 1e-12)
        ->and(VigilarSinExamen::probabilidadDeTarjetas($this->m, 'tarjetas_quien_mas', 'iguales'))->toBe($this->m['quien_mas']['iguales'])
        ->and(VigilarSinExamen::probabilidadDeTarjetas($this->m, 'tarjetas_total', 'mas_9.5'))->toBeNull();
});

it('desde la 2.6.1 mide qué habría pasado con el árbitro, que ya no entra en las tarjetas', function () {
    // Mismo partido, pero guardado sin el árbitro: medias 2.0 y 1.8 (con él serían × 1.1 = 2.2 y 1.98)
    $p = Prediction::where('model', 'liga')->first();
    Prediction::withoutTimestamps(fn () => $p->update(['details' => ['conteos' => ['tarjetas' => ['local' => 2.0, 'visita' => 1.8,
        'arbitro' => 'M Oliver', 'factor_arbitro' => 1.1, 'partidos_arbitro' => 40, 'arbitro_aplicado' => false]]]]));
    $sin = (new MercadosDeConteo(2.0, 1.8, null))->todos(config('modelo.lineas.tarjetas'));
    $con = (new MercadosDeConteo(2.2, 1.98, null))->todos(config('modelo.lineas.tarjetas'));
    $p->markets()->where('market', 'tarjetas_local')->update(['probability' => $sin['local_mas']['0.5']]);
    $p->markets()->where('market', 'tarjetas_total')->update(['probability' => $sin['total_mas']['3.5']]);

    // Pasaron las dos: con el árbitro (más tarjetas) el Brier habría sido mejor
    $esperado = (((1 - $sin['local_mas']['0.5']) ** 2 - (1 - $con['local_mas']['0.5']) ** 2)
        + ((1 - $sin['total_mas']['3.5']) ** 2 - (1 - $con['total_mas']['3.5']) ** 2)) / 2;

    expect(Artisan::call('historial:vigilar'))->toBe(0)
        ->and(Artisan::output())->toContain(sprintf('sin árbitro − con árbitro: %+.4f', $esperado))
        ->toContain('Desde la versión 2.6.1 el árbitro no cambia las tarjetas');
});

it('cuenta cuánto falta para cada cosa sin examinar', function () {
    expect(Artisan::call('historial:vigilar'))->toBe(0);

    // Sin el árbitro, las tarjetas esperadas bajan: "más de" baja y, como pasó, el Brier sin árbitro es peor
    $sin = (new MercadosDeConteo(2.2 / 1.1, 2.0 / 1.1, null))->todos(config('modelo.lineas.tarjetas'));
    expect($sin['local_mas']['0.5'])->toBeLessThan($this->m['local_mas']['0.5']);

    expect(Artisan::output())
        ->toContain('1 de 1,000 opciones (faltan 999)')
        ->toContain('1 de 300 opciones (35 % o más juntas)')
        ->toContain('Partidos con baja marcada: 0 de 100 partidos')
        ->toContain('Partidos con árbitro conocido (y con historial): 1 de 360 partidos')
        ->toMatch('/Brier de tarjetas sin árbitro − con árbitro: \+0\.\d{4} ± 0\.0000 .* en 2 opciones · pocos datos/')
        ->toContain('Partidos de copa: 1 de 300 partidos')
        ->toContain('Partidos con las dos lecturas: 1 de 760 partidos')
        ->toContain('Ganador 1X2 (cada opción)')
        ->toContain('=== 6. Sin forma de medirlo todavía');
});
