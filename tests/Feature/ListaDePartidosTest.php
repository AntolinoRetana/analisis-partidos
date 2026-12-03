<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Team;
use App\Models\User;

// Dos partidos por jugar con pronósticos armados a mano: [mercado, opción, probabilidad, nivel, lo normal]
beforeEach(function () {
    $this->travelTo('2026-12-01 12:00');
    $liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $temporada = $liga->seasons()->create(['year' => 2026, 'current' => true]);
    $equipo = fn (string $n) => Team::create(['name' => $n, 'country' => 'Spain']);

    $this->partido = function (string $local, string $visita, string $hora, array $opciones) use ($temporada, $equipo) {
        $f = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $equipo($local)->id,
            'away_team_id' => $equipo($visita)->id, 'kickoff_at' => $hora, 'status' => 'NS']);
        $p = Prediction::create(['fixture_id' => $f->id, 'model_version' => '2.3', 'fingerprint' => 'x', 'model' => 'liga',
            'data_until' => now(), 'expected_home' => 1.5, 'expected_away' => 1.0, 'missing' => ['lesionados'], 'details' => []]);

        foreach ($opciones as [$mercado, $opcion, $prob, $nivel, $normal]) {
            $p->markets()->create(['market' => $mercado, 'selection' => $opcion, 'probability' => $prob, 'confidence' => $nivel, 'usual' => $normal]);
        }

        return $f;
    };

    ($this->partido)('Barcelona', 'Celta', '2026-12-02 20:00', [
        ['1x2', 'local', 0.78, 'alta', 0.45],
        ['doble_oportunidad', '1x', 0.92, 'alta', 0.72],
        ['goles', 'mas_1.5', 0.80, 'alta', 0.75],
        // Casi segura: en la liga pasa casi siempre
        ['goles_visita', 'menos_2.5', 0.95, 'alta', 0.93],
        ['goles_visita', 'marca', 0.66, 'media_alta', 0.70],
        ['corners_total', 'mas_8.5', 0.70, 'media', 0.65],
        ['marcador', '2-0', 0.12, null, null],
    ]);
    ($this->partido)('Getafe', 'Alaves', '2026-12-02 18:00', [
        ['goles', 'menos_3.5', 0.82, 'alta', 0.78],
        ['1x2', 'local', 0.45, 'baja', 0.45],
    ]);

    $this->usuario = User::factory()->create();
});

it('muestra por partido la mejor opción de cada tipo, ordenando por nivel y después sobre lo normal', function () {
    $this->actingAs($this->usuario)->get('/dashboard')
        ->assertOk()
        // Barcelona va primero: su mejor opción (Alta, +33) supera a la de Getafe (Alta, +4), aunque juegue más tarde
        ->assertSeeInOrder(['Barcelona – Celta', 'Ganador', 'Gana Barcelona', '+33 sobre lo normal', 'Doble oportunidad',
            'Barcelona o empate (1X)', '+20 sobre lo normal', 'Goles totales', 'Más de 1.5 goles', 'Goles por equipo',
            'Celta: marca', 'Getafe – Alaves', 'Menos de 3.5 goles', '+4 sobre lo normal'])
        // Casi segura oculta por defecto; nivel mínimo Media-alta por defecto (córners es Media)
        ->assertDontSee('Celta: menos de 2.5 goles')
        ->assertDontSee('córners')
        ->assertDontSee('2-0')
        ->assertSee('Sin datos de bajas');
});

it('filtra por tipo de mercado, por nivel y muestra las casi seguras si se pide', function () {
    $this->actingAs($this->usuario)->get('/dashboard?tipo=por_equipo&casi=0')
        ->assertOk()
        // Con las casi seguras a la vista, la mejor de "goles por equipo" es la de mayor nivel (Alta), aunque esté casi en lo normal
        ->assertSee('Celta: menos de 2.5 goles')
        ->assertSee('(casi segura)')
        ->assertDontSee('Gana Barcelona');

    $this->actingAs($this->usuario)->get('/dashboard?nivel=media&tipo=corners')
        ->assertSee('Más de 8.5 córners')
        ->assertDontSee('Más de 1.5 goles');

    $this->actingAs($this->usuario)->get('/dashboard?tipo=ambos')
        ->assertSee('Ninguna opción con estos filtros');
});

it('la vista de opciones junta todos los partidos en un solo orden', function () {
    $this->actingAs($this->usuario)->get('/dashboard?vista=opciones')
        ->assertOk()
        ->assertSeeInOrder(['Gana Barcelona', 'Barcelona o empate (1X)', 'Más de 1.5 goles', 'Menos de 3.5 goles', 'Celta: marca']);

    // Un partido ya empezado no entra en la vista de opciones
    $this->travelTo('2026-12-02 19:00');
    $this->actingAs($this->usuario)->get('/dashboard?vista=opciones')
        ->assertDontSee('Menos de 3.5 goles')
        ->assertSee('Gana Barcelona');
});
