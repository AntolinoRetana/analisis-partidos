<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Team;
use App\Models\User;
use App\Services\Presentacion\FormaDelEquipo;
use App\Services\Presentacion\FuerzaDelRival;
use Illuminate\Support\Carbon;

// "Cómo llegan": F / M / D por el puesto del rival en su tabla justo antes de ese partido
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-09-15 12:00', 'UTC'));
    $liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $this->temporada = $liga->seasons()->create(['year' => 2026, 'current' => true]);
    $copa = Competition::create(['name' => 'Copa del Rey', 'country' => 'Spain', 'type' => 'copa', 'active' => true]);
    $this->copa = $copa->seasons()->create(['year' => 2026, 'current' => true]);
    $this->t = collect(range(1, 6))->map(fn ($i) => Team::create(['name' => "Equipo {$i}"]))->all();
    $this->sabah = Team::create(['name' => 'Sabah FK']);

    // Ida y vuelta, un partido por día desde el 1 de agosto; siempre gana el de número más bajo (tabla 1 a 6)
    $dia = 0;
    foreach ($this->t as $i => $a) {
        foreach ($this->t as $j => $b) {
            if ($i !== $j) {
                Fixture::create(['season_id' => $this->temporada->id, 'home_team_id' => $a->id, 'away_team_id' => $b->id,
                    'kickoff_at' => Carbon::parse('2026-08-01 18:00', 'UTC')->addDays($dia++), 'status' => 'FT',
                    'home_goals' => $i < $j ? 2 : 0, 'away_goals' => $i < $j ? 0 : 2]);
            }
        }
    }
});

it('tercio de arriba F, del medio M, de abajo D', function () {
    expect(array_map(fn ($p) => FuerzaDelRival::letra($p, 20), [1, 6, 7, 13, 14, 20]))->toBe(['F', 'F', 'M', 'M', 'D', 'D'])
        ->and(array_map(fn ($p) => FuerzaDelRival::letra($p, 6), range(1, 6)))->toBe(['F', 'F', 'M', 'M', 'D', 'D']);
});

it('usa la tabla de antes de ese partido, la liga propia del rival en copa y "—" sin tabla', function () {
    $fuerza = app(FuerzaDelRival::class);
    $en = fn (string $fecha) => Carbon::parse($fecha, 'UTC');

    // Liga: el 6 es último a mitad de septiembre; el 2 es segundo
    expect($fuerza->de($this->t[5]->id, $en('2026-09-10 18:00'), $this->temporada))->toBe(['letra' => 'D', 'puesto' => 6, 'de' => 6])
        ->and($fuerza->de($this->t[1]->id, $en('2026-09-10 18:00'), $this->temporada))->toBe(['letra' => 'F', 'puesto' => 2, 'de' => 6])
        // Primeras jornadas: el 6 llevaba menos de 5 partidos
        ->and($fuerza->de($this->t[5]->id, $en('2026-08-05 18:00'), $this->temporada)['letra'])->toBeNull()
        // Copa: el puesto del rival en su propia liga
        ->and($fuerza->de($this->t[4]->id, $en('2026-09-10 18:00'), $this->copa))->toBe(['letra' => 'D', 'puesto' => 5, 'de' => 6])
        // Rival sin liga con datos
        ->and($fuerza->de($this->sabah->id, $en('2026-09-10 18:00'), $this->copa))->toBe(['letra' => null, 'puesto' => null, 'de' => null]);

    // La tabla es la de antes del partido, no la de hoy: el 31 de agosto el 6 aún no había perdido todos
    $partido = Fixture::create(['season_id' => $this->copa->id, 'home_team_id' => $this->t[2]->id, 'away_team_id' => $this->t[4]->id,
        'kickoff_at' => '2026-09-10 18:00', 'status' => 'FT', 'home_goals' => 1, 'away_goals' => 1]);
    $forma = $fuerza->agregar(['local' => app(FormaDelEquipo::class)->ultimos($this->t[2], Carbon::parse('2026-09-12', 'UTC'))])['local'];
    expect($forma[0]['rival'])->toBe('Equipo 5')->and($forma[0]['fuerza'])->toBe(['letra' => 'D', 'puesto' => 5, 'de' => 6]);
});

it('el reporte muestra la letra, el detalle (rival, marcador, local o visita, puesto) y la leyenda', function () {
    $partido = Fixture::create(['season_id' => $this->copa->id, 'home_team_id' => $this->t[0]->id, 'away_team_id' => $this->sabah->id,
        'kickoff_at' => '2026-09-20 18:00', 'status' => 'NS']);

    $html = $this->actingAs(User::factory()->create())->get("/partidos/{$partido->id}")->assertOk()
        ->assertSeeText('F fuerte · M medio · D débil (puesto del rival en la tabla antes de ese partido)')
        ->getContent();

    // El último partido del 1: de visita contra el 6 (sexto de 6)
    expect($html)->toContain('Equipo 6 · 2-0 · visita · puesto 6 de 6')
        ->toMatch('/w-8 h-8[^>]*>G<\/span>\s*<span[^>]*>D<\/span>/');
});
