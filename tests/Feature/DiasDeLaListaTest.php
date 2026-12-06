<?php

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Team;
use App\Models\User;
use App\Services\Presentacion\DiasDeLaLista;
use Illuminate\Support\Carbon;

// Lista de partidos agrupada por día (hora de El Salvador), con encabezados desplegables. Solo presentación.
beforeEach(function () {
    // Sábado 5 de diciembre, 10:00 en El Salvador (16:00 UTC)
    $this->travelTo(Carbon::parse('2026-12-05 16:00', 'UTC'));
    $liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $this->temporada = $liga->seasons()->create(['year' => 2026, 'current' => true]);
    $this->usuario = User::factory()->create();

    // Partido en hora local, con un pronóstico vigente de nivel $nivel (o sin pronóstico)
    $this->partido = function (string $l, string $v, string $inicio, string $estado = 'NS', ?string $nivel = 'alta') {
        $f = Fixture::create(['season_id' => $this->temporada->id, 'home_team_id' => Team::create(['name' => $l])->id,
            'away_team_id' => Team::create(['name' => $v])->id, 'kickoff_at' => Carbon::parse($inicio, 'America/El_Salvador')->utc(),
            'status' => $estado, 'home_goals' => $estado === 'FT' ? 2 : null, 'away_goals' => $estado === 'FT' ? 1 : null]);

        if ($nivel) {
            $p = Prediction::create(['fixture_id' => $f->id, 'model_version' => config('modelo.version'), 'fingerprint' => 'x', 'model' => 'liga',
                'data_until' => '2026-12-04', 'expected_home' => 1.8, 'expected_away' => 0.8, 'missing' => [], 'details' => []]);
            $p->forceFill(['updated_at' => $f->kickoff_at->copy()->subHours(3)])->save();
            $p->markets()->create(['market' => '1x2', 'selection' => 'local', 'probability' => $nivel === 'alta' ? 0.78 : 0.70,
                'confidence' => $nivel, 'usual' => 0.45]);
        }

        return $f;
    };
    $this->texto = fn (string $html) => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html))));
    $this->dias = fn (string $q = '') => collect($this->actingAs($this->usuario)->get("/dashboard{$q}")->assertOk()->viewData('diasDeLaLista'));
});

it('agrupa por día en hora de El Salvador, también cerca de la medianoche', function () {
    // 23:30 del sábado en El Salvador = 05:30 UTC del domingo: va en el sábado
    ($this->partido)('Sevilla', 'Betis', '2026-12-05 23:30');
    // 00:15 del domingo en El Salvador = 06:15 UTC: va en el domingo
    ($this->partido)('Celta', 'Getafe', '2026-12-06 00:15');
    ($this->partido)('Elche', 'Osasuna', '2026-12-07 14:00');

    $porDia = DiasDeLaLista::agrupar(Fixture::with('homeTeam')->get());
    expect($porDia->keys()->all())->toBe(['2026-12-05', '2026-12-06', '2026-12-07'])
        ->and($porDia['2026-12-05']->pluck('homeTeam.name')->all())->toBe(['Sevilla'])
        ->and($porDia['2026-12-06']->pluck('homeTeam.name')->all())->toBe(['Celta']);

    $dias = ($this->dias)();
    expect($dias->pluck('etiqueta')->all())->toBe(['Hoy · sábado 5 dic', 'Mañana · domingo 6 dic', 'Lunes 7 dic'])
        ->and($dias->pluck('chip')->all())->toBe(['Hoy', 'Mañana', 'Lun 7']);

    $html = $this->actingAs($this->usuario)->get('/dashboard')->getContent();
    expect(($this->texto)($html))->toMatch('/Hoy · sábado 5 dic 1 partido · 1 Alta 23:30 La Liga( Derbi)? 23:30 Sevilla – Betis.*Mañana · domingo 6 dic 1 partido · 1 Alta 00:15 La Liga 00:15 Celta – Getafe/u');
});

it('cuenta partidos, Alta y terminados; sin terminados, esa parte no sale', function () {
    ($this->partido)('Sevilla', 'Betis', '2026-12-05 07:00', 'FT');
    ($this->partido)('Celta', 'Getafe', '2026-12-05 09:00', '1H', 'media_alta');
    ($this->partido)('Elche', 'Osasuna', '2026-12-05 14:00');
    ($this->partido)('Girona', 'Mallorca', '2026-12-05 16:00', 'NS', null);
    ($this->partido)('Alaves', 'Espanol', '2026-12-06 14:00', 'NS', 'media_alta');

    $dias = ($this->dias)();
    expect($dias[0])->toMatchArray(['fecha' => '2026-12-05', 'partidos' => 4, 'alta' => 2, 'terminados' => 1, 'conteo' => '4 partidos · 2 Alta · 1 terminado'])
        ->and($dias[1])->toMatchArray(['partidos' => 1, 'alta' => 0, 'terminados' => 0, 'conteo' => '1 partido · 0 Alta'])
        ->and(DiasDeLaLista::conteo(['partidos' => 14, 'alta' => 9, 'terminados' => 8]))->toBe('14 partidos · 9 Alta · 8 terminados');

    // Con "Solo los que faltan" los números cambian (sin el terminado ni el que va en juego)
    expect(($this->dias)('?faltan=1')[0])->toMatchArray(['partidos' => 2, 'alta' => 1, 'terminados' => 0, 'conteo' => '2 partidos · 1 Alta']);
});

it('hoy abierto y los demás cerrados; si todos los de hoy terminaron, también el siguiente con partidos por jugar', function () {
    ($this->partido)('Sevilla', 'Betis', '2026-12-05 07:00', 'FT');
    ($this->partido)('Celta', 'Getafe', '2026-12-05 18:00');
    ($this->partido)('Elche', 'Osasuna', '2026-12-06 14:00');
    ($this->partido)('Girona', 'Mallorca', '2026-12-07 14:00');

    expect(($this->dias)()->pluck('abierto', 'fecha')->all())->toBe(['2026-12-05' => true, '2026-12-06' => false, '2026-12-07' => false]);

    $html = $this->actingAs($this->usuario)->get('/dashboard')->getContent();
    expect($html)->toContain('aria-controls="partidos-2026-12-05"')
        ->toContain('<div id="partidos-2026-12-06" x-show="abierto(\'2026-12-06\')"  style="display: none"')
        ->not->toContain('<div id="partidos-2026-12-05" x-show="abierto(\'2026-12-05\')"  style="display: none"');

    // Termina el de hoy que faltaba: se abre también el domingo
    Fixture::where('home_team_id', Team::where('name', 'Celta')->value('id'))->update(['status' => 'FT', 'home_goals' => 0, 'away_goals' => 0]);
    expect(($this->dias)()->pluck('abierto', 'fecha')->all())->toBe(['2026-12-05' => true, '2026-12-06' => true, '2026-12-07' => false]);
});

it('un día que se queda sin partidos por el filtro no sale, ni su chip', function () {
    ($this->partido)('Sevilla', 'Betis', '2026-12-05 07:00', 'FT');
    ($this->partido)('Elche', 'Osasuna', '2026-12-06 14:00');

    $dias = ($this->dias)('?faltan=1');
    expect($dias->pluck('fecha')->all())->toBe(['2026-12-06'])
        // Hoy no queda ninguno: se abre el primer día con partidos por jugar
        ->and($dias[0]['abierto'])->toBeTrue();

    $this->actingAs($this->usuario)->get('/dashboard?faltan=1')->assertDontSee('data-chip="2026-12-05"', false)->assertSee('data-chip="2026-12-06"', false)
        ->assertDontSee('Hoy · sábado');
});

it('todos los encabezados usan la misma flecha SVG y los menús de filtros van encima de la barra de días', function () {
    ($this->partido)('Sevilla', 'Betis', '2026-12-05 18:00');
    ($this->partido)('Elche', 'Osasuna', '2026-12-06 14:00');
    ($this->partido)('Girona', 'Mallorca', '2026-12-07 14:00');

    $html = $this->actingAs($this->usuario)->get('/dashboard')->assertOk()->getContent();

    preg_match_all('/<svg[^>]*data-flecha[^>]*>\s*<path d="M9 6l6 6-6 6"/', $html, $flechas);
    expect(count($flechas[0]))->toBe(3)
        ->and($html)->not->toContain('▶')->not->toContain('▼')
        // Solo el de hoy viene girado (abierto)
        ->and(substr_count($html, 'transition-transform rotate-90'))->toBe(1)
        // Menús: z-[35] (la barra de días es z-30) y se cierran al hacer scroll o al tocar un chip
        ->and(substr_count($html, 'absolute top-full z-[35]'))->toBe(4)
        ->and(substr_count($html, '@scroll.window.passive="abierto = false" @cerrar-menus.window="abierto = false"'))->toBe(4)
        ->and($html)->toContain('sticky top-12 z-30');
});

it('dentro de cada día, por hora; a la misma hora, por liga y después por local; el de las 23:30 al final de su día', function () {
    $ligas = [];
    foreach (['Premier League' => 'E0', 'Serie A' => 'I1', 'UEFA Champions League' => null] as $nombre => $csv) {
        $c = Competition::create(['name' => $nombre, 'country' => 'X', 'type' => $csv ? 'liga' : 'copa', 'csv_code' => $csv, 'active' => true]);
        $ligas[$nombre] = $c->seasons()->create(['year' => 2026, 'current' => true]);
    }
    $en = function ($temporada, string $l, string $v, string $inicio) {
        return Fixture::create(['season_id' => $temporada->id, 'home_team_id' => Team::create(['name' => $l])->id,
            'away_team_id' => Team::create(['name' => $v])->id, 'kickoff_at' => Carbon::parse($inicio, 'America/El_Salvador')->utc(), 'status' => 'NS']);
    };

    // Creados en desorden a propósito
    ($this->partido)('Sevilla', 'Betis', '2026-12-05 23:30');
    $en($ligas['UEFA Champions League'], 'Benfica', 'Ajax', '2026-12-05 14:00');
    $en($ligas['Serie A'], 'Inter', 'Lazio', '2026-12-05 14:00');
    ($this->partido)('Valencia', 'Elche', '2026-12-05 14:00');
    ($this->partido)('Celta', 'Getafe', '2026-12-05 14:00');
    $en($ligas['Premier League'], 'Wolves', 'Fulham', '2026-12-05 14:00');
    $en($ligas['Premier League'], 'Arsenal', 'Chelsea', '2026-12-05 09:15');
    ($this->partido)('Girona', 'Mallorca', '2026-12-06 00:30');

    $locales = fn (string $q = '') => collect($this->actingAs($this->usuario)->get("/dashboard{$q}")->assertOk()->viewData('porDia'))
        ->map(fn ($dia) => $dia->pluck('homeTeam.name')->all())->all();
    $hoy = ['Arsenal', 'Wolves', 'Celta', 'Valencia', 'Inter', 'Benfica', 'Sevilla'];

    expect($locales())->toBe(['2026-12-05' => $hoy, '2026-12-06' => ['Girona']])
        // Igual con cualquier filtro: nivel, mercado, hora y "Solo los que faltan"
        ->and($locales('?nivel=baja&tipo=goles&faltan=1'))->toBe(['2026-12-05' => ['Wolves', 'Celta', 'Valencia', 'Inter', 'Benfica', 'Sevilla'], '2026-12-06' => ['Girona']])
        ->and($locales('?hora=tarde')['2026-12-05'])->toBe(['Wolves', 'Celta', 'Valencia', 'Inter', 'Benfica', 'Sevilla']);

    // Una etiqueta por hora distinta, antes de su tanda; la vista "Mejores opciones" no la lleva
    $texto = ($this->texto)($this->actingAs($this->usuario)->get('/dashboard')->getContent());
    expect($texto)->toMatch('/Hoy · sábado 5 dic .*? 09:15 Premier League 09:15 Arsenal – Chelsea Sin pronóstico 14:00 Premier League 14:00 Wolves – Fulham.*?Celta – Getafe.*?Valencia – Elche.*?Inter – Lazio.*?Benfica – Ajax.*? 23:30 La Liga( Derbi)? 23:30 Sevilla – Betis/u')
        ->and(substr_count($this->actingAs($this->usuario)->get('/dashboard')->getContent(), 'data-hora'))->toBe(4)
        ->and($this->actingAs($this->usuario)->get('/dashboard?vista=opciones')->getContent())->not->toContain('data-hora');

    // El menú "Liga" en el mismo orden
    expect($this->actingAs($this->usuario)->get('/dashboard')->viewData('competiciones')->pluck('name')->all())
        ->toBe(['Premier League', 'La Liga', 'Serie A', 'UEFA Champions League']);
});

it('"Mejores opciones" mantiene su orden por nivel y sobre lo normal, no por hora', function () {
    ($this->partido)('Celta', 'Getafe', '2026-12-05 12:00', 'NS', 'media_alta');
    ($this->partido)('Sevilla', 'Betis', '2026-12-05 20:00');

    $this->actingAs($this->usuario)->get('/dashboard?vista=opciones')->assertOk()
        ->assertSeeInOrder(['Sevilla – Betis', 'Celta – Getafe']);
    $this->actingAs($this->usuario)->get('/dashboard')->assertSeeInOrder(['Celta – Getafe', 'Sevilla – Betis']);
});
