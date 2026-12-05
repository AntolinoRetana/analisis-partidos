<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Team;
use App\Models\User;
use App\Services\Presentacion\CabeceraDelPartido;
use App\Services\Presentacion\NombreDeOpcion;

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
        ['1x2', 'empate', 0.14, 'baja', 0.27],
        ['1x2', 'visita', 0.08, 'baja', 0.28],
        ['doble_oportunidad', '1x', 0.92, 'alta', 0.72],
        // Remates: ocultos con "Todos", se ven con su filtro
        ['remates_total', 'mas_20.5', 0.90, 'alta', 0.60],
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
        ['1x2', 'empate', 0.30, 'baja', 0.27],
        ['1x2', 'visita', 0.25, 'baja', 0.28],
    ]);

    $this->usuario = User::factory()->create();
});

it('muestra por partido la mejor opción de cada tipo, ordenando por nivel y después sobre lo normal', function () {
    $this->actingAs($this->usuario)->get('/dashboard')
        ->assertOk()
        // Barcelona va primero: su mejor opción (Alta, +33) supera a la de Getafe (Alta, +4), aunque juegue más tarde
        ->assertSeeInOrder(['Barcelona – Celta', 'Resultado final', 'Barcelona', '+33 sobre lo normal', 'Doble oportunidad',
            'Barcelona o Empate', 'Pierdes solo si gana Celta', '+20 sobre lo normal', 'Goles · Más/Menos de', 'Más de 1.5',
            'Celta · Anotará', 'Getafe – Alaves', 'Menos de 3.5', '+4 sobre lo normal'])
        // Casi segura oculta por defecto; nivel mínimo Media-alta por defecto (córners es Media)
        ->assertDontSee('Celta · Goles Más/Menos de')
        ->assertDontSee('En Bet365')
        ->assertDontSee('2-0')
        ->assertSee('Sin datos de bajas');
});

it('filtra por tipo de mercado, por nivel y muestra las casi seguras si se pide', function () {
    $this->actingAs($this->usuario)->get('/dashboard?tipo=por_equipo&casi=0')
        ->assertOk()
        // Con las casi seguras a la vista, la mejor de "goles por equipo" es la de mayor nivel (Alta), aunque esté casi en lo normal
        ->assertSeeInOrder(['Celta · Goles Más/Menos de', 'Menos de 2.5'])
        ->assertSee('(casi segura)')
        ->assertDontSee('+33 sobre lo normal');

    // Córners totales: con la línea como la escribe Bet365
    $this->actingAs($this->usuario)->get('/dashboard?nivel=media&tipo=corners')
        ->assertSeeInOrder(['Tiros de esquina', 'Más de 8.5 (9 o más)', 'En Bet365: Más de 8'])
        ->assertDontSee('Más de 1.5');

    $this->actingAs($this->usuario)->get('/dashboard?tipo=ambos')
        ->assertSee('Ninguna opción con estos filtros');
});

it('la vista de opciones junta todos los partidos en un solo orden', function () {
    $this->actingAs($this->usuario)->get('/dashboard?vista=opciones')
        ->assertOk()
        ->assertSeeInOrder(['+33 sobre lo normal', 'Barcelona o Empate', 'Más de 1.5', 'Menos de 3.5', 'Celta · Anotará']);

    // Un partido ya empezado no entra en la vista de opciones
    $this->travelTo('2026-12-02 19:00');
    $this->actingAs($this->usuario)->get('/dashboard?vista=opciones')
        ->assertDontSee('Menos de 3.5')
        ->assertSee('+33 sobre lo normal');
});

it('dice arriba de cada tarjeta quién es el favorito, la barra 1 / X / 2 y los goles esperados', function () {
    $this->actingAs($this->usuario)->get('/dashboard')
        ->assertOk()
        ->assertSeeInOrder(['Barcelona – Celta', 'Favorito: Barcelona (78 %)', '78 %', '14 %', '8 %',
            'Goles esperados:', '1.5 – 1.0', 'goles en lo normal', '+33 sobre lo normal'])
        // Nadie pasa del 45 %
        ->assertSeeInOrder(['Getafe – Alaves', 'Partido parejo']);

    // La barra se ve aunque el filtro deje fuera al Ganador
    $this->actingAs($this->usuario)->get('/dashboard?tipo=por_equipo')
        ->assertSee('Favorito: Barcelona (78 %)')
        ->assertSeeInOrder(['78 %', '14 %', '8 %'])
        ->assertDontSee('+33 sobre lo normal');
});

it('oculta los remates con "Todos" y los muestra con su filtro', function () {
    $this->actingAs($this->usuario)->get('/dashboard')->assertDontSee('Más de 20.5');
    $this->actingAs($this->usuario)->get('/dashboard?vista=opciones')->assertDontSee('Más de 20.5');
    $this->actingAs($this->usuario)->get('/dashboard?tipo=remates')->assertSeeInOrder(['Remates', 'Más de 20.5']);
});

it('escribe los goles esperados con una frase corta', function () {
    expect(CabeceraDelPartido::goles(2.1, 1.2)['frase'])->toBe('partido de muchos goles')
        ->and(CabeceraDelPartido::goles(1.2, 0.9)['frase'])->toBe('partido de pocos goles')
        ->and(CabeceraDelPartido::goles(1.5, 1.0)['frase'])->toBe('goles en lo normal')
        ->and(CabeceraDelPartido::favorito(['local' => 0.40, 'empate' => 0.20, 'visita' => 0.40], 'A', 'B'))->toBeNull()
        ->and(CabeceraDelPartido::favorito(['local' => 0.30, 'empate' => 0.20, 'visita' => 0.50], 'A', 'B'))
        ->toBe(['equipo' => 'B', 'probabilidad' => 0.50]);
});

it('escribe la doble oportunidad como Bet365, sin "Gana cualquiera"', function () {
    expect(NombreDeOpcion::texto('doble_oportunidad', '1x', 'Barcelona', 'Celta'))->toBe('Doble oportunidad: Barcelona o Empate')
        ->and(NombreDeOpcion::texto('doble_oportunidad', 'x2', 'Barcelona', 'Celta'))->toBe('Doble oportunidad: Empate o Celta')
        ->and(NombreDeOpcion::texto('doble_oportunidad', '12', 'Barcelona', 'Celta'))->toBe('Doble oportunidad: Barcelona o Celta');
});

it('un partido terminado lleva la insignia "Final" y cada opción su ✓ o ✗', function () {
    $barcelona = Fixture::whereHas('homeTeam', fn ($q) => $q->where('name', 'Barcelona'))->sole();
    $barcelona->update(['status' => 'FT', 'home_goals' => 2, 'away_goals' => 0]);
    $mercados = $barcelona->predictions()->sole()->markets();
    (clone $mercados)->where('market', '1x2')->where('selection', 'local')->update(['outcome' => 'acierto']);
    (clone $mercados)->where('market', 'goles')->update(['outcome' => 'fallo']);
    $this->travelTo('2026-12-02 23:00');

    $this->actingAs($this->usuario)->get('/dashboard')
        ->assertOk()
        ->assertSeeInOrder(['Final: 2-0', 'Barcelona – Celta', '+33 sobre lo normal', '✓', 'acertó', 'Más de 1.5', '✗', 'falló'])
        // Ya jugado: sin el aviso de bajas
        ->assertSeeInOrder(['Barcelona – Celta', 'Getafe – Alaves', 'Sin datos de bajas']);
});
