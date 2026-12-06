<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Team;
use App\Models\User;
use App\Services\Presentacion\CabeceraDelPartido;

// "Ambos marcan" como dato en la tarjeta y en el reporte (solo presentación): la probabilidad del Sí y su nivel guardado
beforeEach(function () {
    $this->travelTo('2026-12-01 12:00');
    $temporada = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true])
        ->seasons()->create(['year' => 2026, 'current' => true]);

    // [mercado, opción, probabilidad, nivel, lo normal]
    $this->partido = function (string $local, string $visita, array $opciones) use ($temporada) {
        $f = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => Team::create(['name' => $local])->id,
            'away_team_id' => Team::create(['name' => $visita])->id, 'kickoff_at' => '2026-12-02 20:00', 'status' => 'NS']);
        $p = Prediction::create(['fixture_id' => $f->id, 'model_version' => config('modelo.version'), 'fingerprint' => 'x', 'model' => 'liga',
            'data_until' => now(), 'expected_home' => 1.5, 'expected_away' => 1.0, 'missing' => [], 'details' => [
                'localia' => 1.1, 'local' => ['ataque' => 1.0, 'recibe' => 1.0, 'partidos' => 10], 'visita' => ['ataque' => 1.0, 'recibe' => 1.0, 'partidos' => 10],
                'conteos' => ['corners' => ['local' => 5.0, 'visita' => 4.4], 'tarjetas' => ['local' => 2.0, 'visita' => 2.2]]]]);

        foreach ($opciones as [$mercado, $opcion, $prob, $nivel, $normal]) {
            $p->markets()->create(['market' => $mercado, 'selection' => $opcion, 'probability' => $prob, 'confidence' => $nivel, 'usual' => $normal]);
        }

        return $f;
    };

    // El 1X2 completo y más/menos 2.5, como en cualquier pronóstico (los usa "En resumen")
    $comunes = [['1x2', 'empate', 0.14, 'baja', 0.27], ['1x2', 'visita', 0.08, 'baja', 0.28], ['goles', 'mas_2.5', 0.52, 'baja', 0.50]];
    $this->conAmbos = ($this->partido)('Barcelona', 'Celta', [
        ...$comunes,
        ['1x2', 'local', 0.78, 'alta', 0.45],
        ['ambos_marcan', 'si', 0.554, 'media', 0.50],
        ['ambos_marcan', 'no', 0.446, 'baja', 0.50],
    ]);
    $this->sinAmbos = ($this->partido)('Getafe', 'Alaves', [...$comunes, ['1x2', 'local', 0.70, 'media_alta', 0.45]]);
    $this->usuario = User::factory()->create();
});

it('la tarjeta muestra la probabilidad del Sí y su nivel; sin ese mercado no hay cuadro', function () {
    $html = $this->actingAs($this->usuario)->get('/dashboard')->assertOk()->getContent();

    // Un solo cuadro (el de Barcelona – Celta), neutro y con su ayuda
    expect(substr_count($html, 'data-ambos'))->toBe(1);
    preg_match('/<div data-ambos[^>]*>(.*?)<\/div>/s', $html, $cuadro);
    expect(preg_replace('/\s+/', ' ', strip_tags($cuadro[1])))->toBe(' Ambos marcan 55 % Sí · Media ')
        ->and($cuadro[0])->toContain('title="'.CabeceraDelPartido::AYUDA_AMBOS.'"')
        ->not->toContain('acento');

    // No cambia los picks: con el nivel por defecto (Media-alta) no sale como opción
    expect($html)->not->toContain('Ambos equipos anotarán: Sí');
});

it('el reporte muestra Ambos marcan en "Lo que se espera" solo si el pronóstico lo tiene', function () {
    $this->actingAs($this->usuario)->get("/partidos/{$this->conAmbos->id}")->assertOk()
        ->assertSeeInOrder(['Lo que se espera', 'Goles', 'Ambos marcan', '55 %', 'Sí · Media'])
        ->assertSee(lcfirst(CabeceraDelPartido::AYUDA_AMBOS));

    $this->actingAs($this->usuario)->get("/partidos/{$this->sinAmbos->id}")->assertOk()
        ->assertDontSee('data-ambos', false)->assertDontSee(lcfirst(CabeceraDelPartido::AYUDA_AMBOS))
        ->assertSee('Es más probable que haya más de 2.5 goles (52 %).')->assertDontSee('que marquen los dos');
});

it('el aviso del filtro sale solo cuando la lista queda vacía por el nivel', function () {
    $this->actingAs($this->usuario);
    $aviso = 'Este mercado llega como máximo a Media (precaución).';

    // Mercado Ambos con el nivel por defecto (Media-alta): vacía, con el enlace que solo cambia el nivel
    $html = $this->get('/dashboard?tipo=ambos')->assertOk()->assertSee($aviso)->getContent();
    expect($html)->toMatch('/data-aviso-ambos.*?href="[^"]*tipo=ambos[^"]*nivel=media"/s');
    $this->get('/dashboard?tipo=ambos&vista=opciones')->assertSee($aviso)->assertDontSee('Ninguna opción con estos filtros.');

    // Con Nivel: Media sí hay opciones: no hay aviso
    $this->get('/dashboard?tipo=ambos&nivel=media')->assertOk()->assertDontSee($aviso)->assertSee('Ambos equipos anotarán');
    // Otro mercado vacío o sin filtro de mercado: tampoco
    $this->get('/dashboard?tipo=goleador')->assertDontSee($aviso);
    $this->get('/dashboard')->assertDontSee($aviso);

    // Si alguna opción de Ambos pasara de Media, la lista no queda vacía y no se avisa
    Prediction::where('fixture_id', $this->sinAmbos->id)->sole()->markets()
        ->create(['market' => 'ambos_marcan', 'selection' => 'si', 'probability' => 0.70, 'confidence' => 'media_alta', 'usual' => 0.50]);
    $this->get('/dashboard?tipo=ambos')->assertDontSee($aviso);
});
