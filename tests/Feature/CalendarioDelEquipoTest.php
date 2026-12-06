<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Team;
use App\Models\User;
use App\Services\Presentacion\Calendario;
use Illuminate\Support\Carbon;

// Calendario: partido anterior y siguiente de cada equipo y "posibles rotaciones" (solo presentación)
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-10 12:00', 'UTC'));
    $this->usuario = User::factory()->create();
    $liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $this->liga = $liga->seasons()->create(['year' => 2026, 'current' => true]);
    $champions = Competition::create(['name' => 'UEFA Champions League', 'country' => 'World', 'type' => 'copa', 'active' => true]);
    $this->champions = $champions->seasons()->create(['year' => 2026, 'current' => true]);
    $copa = Competition::create(['name' => 'Copa del Rey', 'country' => 'Spain', 'type' => 'copa', 'active' => true]);
    $this->copa = $copa->seasons()->create(['year' => 2026, 'current' => true]);
    $this->partido = fn ($temporada, string $l, string $v, string $inicio, string $estado = 'NS', ?string $ronda = null) => Fixture::create([
        'season_id' => $temporada->id, 'home_team_id' => Team::firstOrCreate(['name' => $l])->id, 'round' => $ronda,
        'away_team_id' => Team::firstOrCreate(['name' => $v])->id, 'kickoff_at' => Carbon::parse($inicio, 'America/El_Salvador')->utc(), 'status' => $estado,
        'home_goals' => $estado === 'FT' ? 1 : null, 'away_goals' => $estado === 'FT' ? 0 : null]);
    $this->texto = fn (string $html) => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html))));
    $this->aviso = 'Aviso por calendario: las rotaciones se confirman con las alineaciones (1 hora antes)';
});

it('antes y después; rotaciones si el siguiente es de otra competición a 4 días o menos', function () {
    $hoy = ($this->partido)($this->liga, 'Sevilla', 'Betis', '2026-12-13 14:00');
    // Sevilla: liga hace 7 días; Champions a los 3 (el aplazado de antes no cuenta)
    ($this->partido)($this->liga, 'Celta', 'Sevilla', '2026-12-06 14:00', 'FT');
    ($this->partido)($this->champions, 'Sevilla', 'Benfica', '2026-12-15 13:00', 'PST');
    ($this->partido)($this->champions, 'Real Madrid', 'Sevilla', '2026-12-16 13:00');
    // Betis: liga a los 7 días (sin rotaciones)
    ($this->partido)($this->liga, 'Celta', 'Betis', '2026-12-20 10:00');

    $html = $this->actingAs($this->usuario)->get("/partidos/{$hoy->id}")->assertOk()->getContent();

    expect(($this->texto)($html))->toContain("Antes: La Liga hace 7 días Después: Real Madrid (Champions) en 3 días posibles rotaciones {$this->aviso}")
        ->toContain('Después: Celta (La Liga) en 7 días')
        ->toContain('(solo ligas y Champions;')
        ->and(substr_count($html, '>posibles rotaciones</span>'))->toBe(1);
});

it('también si el anterior fue de otra competición importante a 4 días o menos', function () {
    $hoy = ($this->partido)($this->liga, 'Sevilla', 'Betis', '2026-12-13 14:00');
    ($this->partido)($this->champions, 'Sevilla', 'Benfica', '2026-12-10 13:00', 'FT');
    ($this->partido)($this->liga, 'Sevilla', 'Celta', '2026-12-20 14:00');

    $html = $this->actingAs($this->usuario)->get("/partidos/{$hoy->id}")->assertOk()->getContent();

    expect(($this->texto)($html))->toContain("Antes: Champions hace 3 días Después: Celta (La Liga) en 7 días posibles rotaciones {$this->aviso}");
});

it('copas nacionales: importantes solo de cuartos en adelante; la misma competición no cuenta', function () {
    $antesCopa = fn (string $ronda) => ($this->partido)($this->copa, 'Sevilla', 'Elche', '2026-12-10 13:00', 'FT', $ronda);
    $hoy = ($this->partido)($this->liga, 'Sevilla', 'Betis', '2026-12-13 14:00');

    $ronda16 = $antesCopa('Round of 16');
    expect(Calendario::de(collect([$hoy]))[$hoy->id]['rotaciones'])->toBeFalse();

    $ronda16->update(['round' => 'Quarter-finals']);
    expect(Calendario::de(collect([$hoy]))[$hoy->id]['rotaciones'])->toBeTrue()
        ->and(Calendario::importante($this->copa->competition, 'Semi-finals'))->toBeTrue()
        ->and(Calendario::importante($this->copa->competition, 'Final'))->toBeTrue()
        ->and(Calendario::importante($this->copa->competition, null))->toBeFalse()
        ->and(Calendario::importante($this->champions->competition, 'League Stage'))->toBeTrue();

    // Liga antes y liga después, aunque sea pronto: no
    $ronda16->delete();
    ($this->partido)($this->liga, 'Sevilla', 'Celta', '2026-12-10 13:00', 'FT');
    ($this->partido)($this->liga, 'Osasuna', 'Sevilla', '2026-12-16 13:00');
    expect(Calendario::de(collect([$hoy]))[$hoy->id]['rotaciones'])->toBeFalse();
});

it('la lista pone el chip en la tarjeta', function () {
    ($this->partido)($this->liga, 'Sevilla', 'Betis', '2026-12-13 14:00');
    ($this->partido)($this->liga, 'Celta', 'Getafe', '2026-12-13 16:00');
    ($this->partido)($this->champions, 'Real Madrid', 'Sevilla', '2026-12-16 13:00');

    $html = $this->actingAs($this->usuario)->get('/dashboard')->assertOk()->getContent();

    // Solo Sevilla – Betis: el de Champions viene de liga (no importante) y Celta – Getafe no tiene nada cerca
    expect(substr_count($html, '>posibles rotaciones</span>'))->toBe(1)
        ->and(($this->texto)($html))->toMatch('/Sevilla – Betis posibles rotaciones/u')
        ->and($html)->toContain('title="'.$this->aviso.'"');
});

it('historial: aciertos con posibles rotaciones contra los demás, en "Más detalles"', function () {
    foreach ([['Sevilla', 'Betis', '2026-12-06 14:00', 'acierto'], ['Celta', 'Getafe', '2026-12-06 16:00', 'fallo']] as [$l, $v, $inicio, $resultado]) {
        $f = ($this->partido)($this->liga, $l, $v, $inicio, 'FT');
        $p = Prediction::create(['fixture_id' => $f->id, 'model_version' => '2.6.1', 'fingerprint' => 'x', 'model' => 'liga',
            'data_until' => '2026-12-01', 'expected_home' => 1.5, 'expected_away' => 1.0, 'missing' => [], 'details' => []]);
        $p->forceFill(['updated_at' => $f->kickoff_at->copy()->subDay()])->save();
        $p->markets()->create(['market' => '1x2', 'selection' => 'local', 'probability' => 0.7, 'confidence' => 'media_alta', 'outcome' => $resultado, 'usual' => 0.45]);
    }
    ($this->partido)($this->champions, 'Sevilla', 'Benfica', '2026-12-03 13:00', 'FT');

    $texto = ($this->texto)($this->actingAs($this->usuario)->get('/historial')->assertOk()->getContent());

    expect($texto)->toMatch('/Posibles rotaciones y los demás Partidos Opc\. Part\. Dijo Pasó Diferencia Con rotaciones 1 1 70\.0 % 100\.0 %.*Otros 1 1 70\.0 % 0\.0 %/u');
});
