<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Carbon;

// "Cómo llegan": el próximo partido de cada equipo y "posibles rotaciones" (solo presentación)
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-10 12:00', 'UTC'));
    $liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $this->liga = $liga->seasons()->create(['year' => 2026, 'current' => true]);
    $copa = Competition::create(['name' => 'UEFA Champions League', 'country' => 'World', 'type' => 'copa', 'active' => true]);
    $this->copa = $copa->seasons()->create(['year' => 2026, 'current' => true]);
    $this->partido = fn ($temporada, string $l, string $v, string $inicio, string $estado = 'NS') => Fixture::create([
        'season_id' => $temporada->id, 'home_team_id' => Team::firstOrCreate(['name' => $l])->id,
        'away_team_id' => Team::firstOrCreate(['name' => $v])->id, 'kickoff_at' => Carbon::parse($inicio, 'America/El_Salvador')->utc(), 'status' => $estado]);
});

it('dice el próximo partido y marca posibles rotaciones si es de otra competición en 4 días o menos', function () {
    $hoy = ($this->partido)($this->liga, 'Sevilla', 'Betis', '2026-12-13 14:00');
    // Sevilla: Champions a los 3 días (el aplazado de antes no cuenta)
    ($this->partido)($this->copa, 'Sevilla', 'Benfica', '2026-12-15 13:00', 'PST');
    ($this->partido)($this->copa, 'Real Madrid', 'Sevilla', '2026-12-16 13:00');
    // Betis: liga a los 7 días, y una Champions a los 8 (no se mira)
    ($this->partido)($this->liga, 'Celta', 'Betis', '2026-12-20 10:00');
    ($this->partido)($this->copa, 'Betis', 'Ajax', '2026-12-21 13:00');

    $html = $this->actingAs(User::factory()->create())->get("/partidos/{$hoy->id}")->assertOk()->getContent();
    $texto = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html))));

    expect($texto)->toContain('Después: Real Madrid (Champions) en 3 días posibles rotaciones')
        ->toContain('Después: Celta (La Liga) en 7 días')
        ->toContain('(solo ligas y Champions;')
        ->and(substr_count($texto, 'posibles rotaciones'))->toBe(1);
});

it('sin rotaciones si es la misma competición, aunque sea pronto; sin próximo, no dice nada', function () {
    $hoy = ($this->partido)($this->liga, 'Sevilla', 'Betis', '2026-12-13 14:00');
    ($this->partido)($this->liga, 'Sevilla', 'Celta', '2026-12-16 14:00');

    $texto = strip_tags($this->actingAs(User::factory()->create())->get("/partidos/{$hoy->id}")->assertOk()->getContent());

    expect(preg_replace('/\s+/u', ' ', $texto))->toContain('Después: Celta (La Liga) en 3 días')
        ->not->toContain('posibles rotaciones')
        ->and(substr_count($texto, 'Después: '))->toBe(1);
});
