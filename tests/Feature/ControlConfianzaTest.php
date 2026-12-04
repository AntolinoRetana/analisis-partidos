<?php

use App\Futbol\Calibracion\ControlDeConfianza;
use App\Futbol\Confianza\EscalaDeConfianza;
use App\Futbol\Pronostico\Pronosticador;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Team;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;

// Liga de 6 equipos con córners y tarjetas: historia (2021) y las dos temporadas de estudio
beforeEach(function () {
    $this->liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true, 'calibration' => true]);
    $this->equipos = collect(range(1, 6))->map(fn ($i) => Team::create(['name' => "Equipo {$i}"]));

    foreach ([2021, 2022, 2023, 2024] as $anio) {
        $this->temporadas[$anio] = $this->liga->seasons()->create(['year' => $anio]);
    }

    $this->jugar = function (int $anio, ?Closure $marcador = null) {
        $dia = 0;

        foreach ($this->equipos as $local) {
            foreach ($this->equipos as $visita) {
                if ($local->isNot($visita)) {
                    [$gl, $gv] = $marcador ? $marcador($dia) : [1 + $dia % 3, $dia % 2];
                    $f = Fixture::create(['season_id' => $this->temporadas[$anio]->id, 'home_team_id' => $local->id, 'away_team_id' => $visita->id,
                        'kickoff_at' => Carbon::parse("{$anio}-08-15")->addDays(7 * $dia++), 'status' => 'FT', 'home_goals' => $gl, 'away_goals' => $gv]);
                    $f->stats()->create(['team_id' => $local->id, 'corners' => 5 + $dia % 3, 'yellow_cards' => 2, 'red_cards' => 0]);
                    $f->stats()->create(['team_id' => $visita->id, 'corners' => 3 + $dia % 4, 'yellow_cards' => 1 + $dia % 3, 'red_cards' => 0]);
                }
            }
        }
    };

    foreach ([2021, 2022, 2023] as $anio) {
        ($this->jugar)($anio);
    }
});

it('revisa la escala solo con las temporadas de estudio y no cambia nada', function () {
    $control = function () {
        expect(Artisan::call('confianza:control'))->toBe(0);

        return Artisan::output();
    };
    $antes = $control();

    expect($antes)->toContain('La Liga · 60 partidos')
        ->and($antes)->toContain('C: señales si 2+ en contra')
        ->and($antes)->toContain('Promedio por jornada');

    // Resultados absurdos en la temporada de examen: el control no los lee
    ($this->jugar)(2024, fn () => [9, 9]);

    expect($control())->toBe($antes);
});

it('revisa las mismas opciones que guarda un pronóstico', function () {
    $partido = Fixture::create(['season_id' => $this->temporadas[2023]->id, 'home_team_id' => $this->equipos[0]->id,
        'away_team_id' => $this->equipos[1]->id, 'kickoff_at' => '2024-06-01 18:00', 'status' => 'NS']);
    $pronostico = app(Pronosticador::class)->pronosticar($partido->load('season.competition'), Carbon::parse('2024-05-31')->getTimestamp());
    $delPronostico = collect($pronostico->mercados)
        ->filter(fn ($m) => EscalaDeConfianza::llevaNivel($m['mercado']) && ! str_starts_with($m['mercado'], 'goleador_'))
        ->map(fn ($m) => "{$m['mercado']}|{$m['opcion']}")->values()->all();

    $control = app(ControlDeConfianza::class);
    $delControl = $control->opcionesDeGoles(1.5, 1.1);

    foreach (['corners', 'tarjetas'] as $dato) {
        $delControl = [...$delControl, ...$control->opcionesDeConteo($dato, 5.0, 4.0)];
    }

    expect(array_map(fn ($o) => "{$o[0]}|{$o[1]}", $delControl))->toEqualCanonicalizing($delPronostico);
});
