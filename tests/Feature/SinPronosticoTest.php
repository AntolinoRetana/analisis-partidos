<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Team;
use App\Models\User;
use App\Services\Presentacion\SinPronostico;
use Illuminate\Support\Carbon;

// Partido por jugar sin pronóstico: se dice por qué cuando el modelo no lo puede calcular
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-05 12:00', 'UTC'));
    $liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $temporada = $liga->seasons()->create(['year' => 2026, 'current' => true]);
    $champions = Competition::create(['name' => 'UEFA Champions League', 'country' => 'World', 'type' => 'copa', 'active' => true]);
    $this->copa = $champions->seasons()->create(['year' => 2026, 'current' => true]);
    $this->liga = $temporada;

    $equipo = fn (string $n) => Team::create(['name' => $n]);
    [$this->villarreal, $this->betis] = [$equipo('Villarreal'), $equipo('Betis')];
    [$this->sabah, $this->slavia] = [$equipo('Sabah FK'), $equipo('Slavia Praha')];

    // Villarreal y Betis jugaron su liga; Sabah y Slavia no tienen liga con datos
    Fixture::create(['season_id' => $temporada->id, 'home_team_id' => $this->villarreal->id, 'away_team_id' => $this->betis->id,
        'kickoff_at' => '2026-11-30 20:00', 'status' => 'FT', 'home_goals' => 1, 'away_goals' => 1]);

    $this->partido = fn ($temporada, Team $local, Team $visita) => Fixture::create(['season_id' => $temporada->id,
        'home_team_id' => $local->id, 'away_team_id' => $visita->id, 'kickoff_at' => '2026-12-09 20:00', 'status' => 'NS']);
});

it('con la misma comprobación del modelo de copas: sin liga con datos, no hay pronóstico', function () {
    $motivo = fn (Fixture $f) => app(SinPronostico::class)->motivo($f->fresh());

    expect($motivo(($this->partido)($this->copa, $this->villarreal, $this->sabah)))->toBe('Sin pronóstico: Sabah FK no tiene datos de su liga')
        ->and($motivo(($this->partido)($this->copa, $this->sabah, $this->slavia)))->toBe('Sin pronóstico: Sabah FK y Slavia Praha no tienen datos de su liga')
        // Los dos con liga: se va a poder calcular
        ->and($motivo(($this->partido)($this->copa, $this->betis, $this->villarreal)))->toBeNull()
        // En una liga con CSV, el modelo de liga siempre lo calcula
        ->and($motivo(($this->partido)($this->liga, $this->betis, $this->villarreal)))->toBeNull();
});

it('la lista y el reporte dicen el motivo; si se va a poder calcular, "Pronóstico en camino"', function () {
    $sin = ($this->partido)($this->copa, $this->villarreal, $this->sabah);
    $camino = ($this->partido)($this->copa, $this->betis, $this->villarreal);
    $usuario = User::factory()->create();

    $this->actingAs($usuario)->get('/dashboard')->assertOk()
        ->assertSeeText('Sin pronóstico: Sabah FK no tiene datos de su liga')
        ->assertSeeText('Pronóstico en camino');
    $this->actingAs($usuario)->get("/partidos/{$sin->id}")->assertOk()
        ->assertSeeText('Sin pronóstico: Sabah FK no tiene datos de su liga')
        ->assertDontSeeText('Pronóstico en camino');
    $this->actingAs($usuario)->get("/partidos/{$camino->id}")->assertOk()
        ->assertSeeText('Pronóstico en camino')
        ->assertDontSeeText('no tiene datos de su liga');
});
