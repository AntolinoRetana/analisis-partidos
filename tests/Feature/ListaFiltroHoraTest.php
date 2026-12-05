<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Carbon;

// Filtro "Hora" (hora de El Salvador) y "Solo los que faltan" en la lista y en "Mejores opciones"
beforeEach(function () {
    // Sábado 12 de diciembre, 10:00 en El Salvador (16:00 UTC)
    $this->travelTo(Carbon::parse('2026-12-12 16:00', 'UTC'));
    $liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $temporada = $liga->seasons()->create(['year' => 2026, 'current' => true]);
    $this->usuario = User::factory()->create();

    // [local, visita, hora local] con un pronóstico vigente (Alta en el local)
    foreach ([['Sevilla', 'Betis', '07:00'], ['Celta', 'Getafe', '08:59'], ['Elche', 'Osasuna', '09:00'],
        ['Girona', 'Mallorca', '11:30'], ['Alaves', 'Espanol', '12:00'], ['Levante', 'Oviedo', '14:00']] as [$l, $v, $hora]) {
        $f = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => Team::create(['name' => $l])->id,
            'away_team_id' => Team::create(['name' => $v])->id, 'kickoff_at' => Carbon::parse("2026-12-13 {$hora}", 'America/El_Salvador')->utc(), 'status' => 'NS']);
        $p = Prediction::create(['fixture_id' => $f->id, 'model_version' => config('modelo.version'), 'fingerprint' => 'x', 'model' => 'liga',
            'data_until' => '2026-12-12', 'expected_home' => 1.8, 'expected_away' => 0.8, 'missing' => [], 'details' => []]);
        $p->forceFill(['updated_at' => now()->subHour()])->save();
        $p->markets()->create(['market' => '1x2', 'selection' => 'local', 'probability' => 0.78, 'confidence' => 'alta', 'usual' => 0.45]);
    }

    // Uno de hoy que ya empezó (8:00 en El Salvador)
    $hoy = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => Team::create(['name' => 'Valencia'])->id,
        'away_team_id' => Team::create(['name' => 'Rayo'])->id, 'kickoff_at' => Carbon::parse('2026-12-12 08:00', 'America/El_Salvador')->utc(), 'status' => '1H']);
});

$equipos = ['Sevilla', 'Celta', 'Elche', 'Girona', 'Alaves', 'Levante', 'Valencia'];

it('filtra por hora de El Salvador con los rangos de config/presentacion.php', function () use ($equipos) {
    $ver = function (string $q) use ($equipos) {
        $html = $this->actingAs($this->usuario)->get("/dashboard{$q}")->assertOk()->getContent();

        return array_values(array_filter($equipos, fn ($e) => str_contains($html, "{$e} – ") || str_contains($html, ">{$e}<")
            || preg_match("/{$e}\\s*<\\/span>/", $html)));
    };

    expect($ver('?hora=temprano'))->toBe(['Sevilla', 'Celta', 'Valencia'])
        ->and($ver('?hora=media_manana'))->toBe(['Elche', 'Girona'])
        ->and($ver('?hora=tarde'))->toBe(['Alaves', 'Levante'])
        // "Solo los que faltan" quita el de hoy que ya empezó
        ->and($ver('?hora=temprano&faltan=1'))->toBe(['Sevilla', 'Celta'])
        // Un valor raro es "Todas"
        ->and($ver('?hora=noche'))->toBe($equipos);

    // En "Mejores opciones" también; los filtros quedan en la URL
    $this->actingAs($this->usuario)->get('/dashboard?vista=opciones&hora=media_manana&faltan=1')->assertOk()
        ->assertSee('Elche – Osasuna')->assertSee('Girona – Mallorca')->assertDontSee('Sevilla – Betis')->assertDontSee('Levante – Oviedo')
        ->assertSeeText('Hora: Media mañana')
        ->assertSee('hora=media_manana', false)->assertSee('faltan=1', false);
});

it('muestra el menú y la casilla, apagada por defecto', function () {
    $this->actingAs($this->usuario)->get('/dashboard')->assertOk()
        ->assertSeeTextInOrder(['Hora:', 'Todas', 'Temprano (antes de 9:00)', 'Media mañana (9:00 a 12:00)', 'Mediodía y tarde (desde 12:00)',
            'Ocultar casi seguras', 'Solo los que faltan'])
        ->assertSee('aria-checked="false"', false);
});
