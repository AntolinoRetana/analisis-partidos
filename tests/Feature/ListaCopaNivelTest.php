<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Carbon;

// Copas: con nivel mayor que Media, la tarjeta explica el tope y lleva a "Nivel: Media" (solo presentación)
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-12 16:00', 'UTC'));
    $this->usuario = User::factory()->create();
    $partido = function (string $tipo, string $local, string $visita, string $nivel) {
        $c = Competition::create(['name' => $tipo === 'copa' ? 'UEFA Champions League' : 'La Liga', 'country' => 'X', 'type' => $tipo, 'active' => true]);
        $f = Fixture::create(['season_id' => $c->seasons()->create(['year' => 2026, 'current' => true])->id,
            'home_team_id' => Team::create(['name' => $local])->id, 'away_team_id' => Team::create(['name' => $visita])->id,
            'kickoff_at' => '2026-12-13 20:00', 'status' => 'NS']);
        $p = Prediction::create(['fixture_id' => $f->id, 'model_version' => config('modelo.version'), 'fingerprint' => 'x', 'model' => $tipo === 'copa' ? 'cruzado' : 'liga',
            'data_until' => '2026-12-12', 'expected_home' => 1.8, 'expected_away' => 0.8, 'missing' => [], 'details' => []]);
        $p->markets()->create(['market' => '1x2', 'selection' => 'local', 'probability' => 0.62, 'confidence' => $nivel, 'usual' => 0.45]);
    };
    $partido('copa', 'Villarreal', 'Sabah FK', 'media');
    $partido('liga', 'Celta', 'Getafe', 'baja');
});

it('copa con nivel mayor que Media: explica el tope y el enlace cambia solo el nivel', function () {
    $html = $this->actingAs($this->usuario)->get('/dashboard?dias=14&hora=tarde&nivel=alta')->assertOk()->getContent();

    expect($html)->toContain('En copas el nivel máximo es Media (faltan alineaciones).')
        ->and(substr_count($html, 'En copas el nivel máximo es Media'))->toBe(1)
        // La liga sigue con el texto de siempre
        ->and($html)->toContain('Ninguna opción con estos filtros');
    preg_match('/href="([^"]+)"[^>]*>Ver con Nivel: Media</', $html, $m);
    parse_str(parse_url(html_entity_decode($m[1]), PHP_URL_QUERY), $q);
    expect($q)->toMatchArray(['dias' => '14', 'hora' => 'tarde', 'nivel' => 'media']);
});

it('con Nivel: Media la copa muestra sus opciones y no el aviso', function () {
    $this->actingAs($this->usuario)->get('/dashboard?nivel=media')->assertOk()
        ->assertDontSee('En copas el nivel máximo es Media')->assertSee('Villarreal');
});
