<?php

use App\Models\Bet;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Team;
use App\Models\User;
use App\Services\Operacion\CopiaDeLaBase;
use App\Services\Operacion\EjecutorDeTareas;
use App\Telegram\ClienteTelegram;
use App\Telegram\FallosDelSistema;
use App\Telegram\ResumenDelDia;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

// Fase 6A: avisos por Telegram (solo enviar). Sin llamadas reales: todo con Http::fake.
const TOKEN = '123456:SECRETO-de-prueba_xyz';
const PIE = ['', '<i>⚽ goles · 🚩 córners · 🟨 tarjetas · 👟 remates · 🎯 al arco</i>', '<i>🟢 Alta · 🟡 Media-alta · Horas de El Salvador</i>'];

beforeEach(function () {
    // Domingo 6 de diciembre, 7:00 en El Salvador (13:00 UTC)
    $this->travelTo(Carbon::parse('2026-12-06 13:00', 'UTC'));
    // Sin canal, salvo en las pruebas del canal (el .env de la máquina no cuenta)
    config(['services.telegram.token' => TOKEN, 'services.telegram.chat_id' => '999', 'services.telegram.canal_id' => null, 'services.telegram.espera_ms' => 0,
        'services.telegram.avisos' => ['dia' => true, 'resultados' => true, 'fallos' => true]]);
    // Respuesta de Telegram, que cada prueba puede cambiar (con Http::fake gana la primera que se registró)
    $this->respuesta = fn () => Http::response(['ok' => true, 'result' => []]);
    Http::fake(fn (Request $r) => ($this->respuesta)($r));

    $liga = Competition::create(['name' => 'Premier League', 'country' => 'England', 'type' => 'liga', 'csv_code' => 'E0', 'active' => true]);
    $this->temporada = $liga->seasons()->create(['year' => 2026, 'current' => true]);
    $this->admin = User::factory()->admin()->create();

    // Partido en hora local con un pronóstico: [mercado, opción, probabilidad, nivel, lo normal]
    $this->partido = function (string $l, string $v, string $inicio, array $opciones, ?string $version = null, string $estado = 'NS') {
        $f = Fixture::create(['season_id' => $this->temporada->id, 'home_team_id' => Team::firstOrCreate(['name' => $l])->id,
            'away_team_id' => Team::firstOrCreate(['name' => $v])->id, 'kickoff_at' => Carbon::parse($inicio, 'America/El_Salvador')->utc(),
            'status' => $estado, 'home_goals' => $estado === 'FT' ? 2 : null, 'away_goals' => $estado === 'FT' ? 1 : null]);
        $p = Prediction::create(['fixture_id' => $f->id, 'model_version' => $version ?? config('modelo.version'), 'fingerprint' => 'x',
            'model' => 'liga', 'data_until' => '2026-12-05', 'expected_home' => 1.8, 'expected_away' => 0.8, 'missing' => [], 'details' => []]);
        $p->forceFill(['updated_at' => $f->kickoff_at->copy()->subDay()])->save();

        foreach ($opciones as [$mercado, $opcion, $prob, $nivel, $normal]) {
            $p->markets()->create(['market' => $mercado, 'selection' => $opcion, 'probability' => $prob, 'confidence' => $nivel, 'usual' => $normal]);
        }

        return [$f, $p];
    };

    // Apuesta del administrador sobre la opción "1x2 local" de un pronóstico, con cuota 1.87
    $this->apuesta = function (Prediction $p, string $modo = Bet::PRACTICA, ?User $usuario = null) {
        $b = Bet::create(['user_id' => ($usuario ?? $this->admin)->id, 'mode' => $modo, 'units' => 1, 'unit_value' => 10, 'stake' => 10,
            'odd' => 1.87, 'status' => 'pendiente', 'placed_at' => now()->subDays(2)]);
        $b->selections()->create(['fixture_id' => $p->fixture_id, 'prediction_id' => $p->id, 'market' => '1x2', 'selection' => 'local',
            'probability' => 0.78, 'confidence' => 'alta', 'model_version' => $p->model_version, 'odd' => 1.87]);

        return $b;
    };

    $this->mensajes = fn () => collect(Http::recorded())->map(fn ($r) => $r[0])
        ->filter(fn (Request $r) => str_ends_with($r->url(), '/sendMessage'))->map(fn (Request $r) => $r['text'])->values()->all();
    // [chat_id, texto] de cada mensaje
    $this->enviados = fn () => collect(Http::recorded())->map(fn ($r) => $r[0])
        ->filter(fn (Request $r) => str_ends_with($r->url(), '/sendMessage'))->map(fn (Request $r) => [(string) $r['chat_id'], $r['text']])->values()->all();
});

it('sin token o sin chat no envía nada y nada falla', function () {
    config(['services.telegram.token' => null]);
    ($this->partido)('Arsenal', 'Chelsea', '2026-12-06 09:00', [['1x2', 'local', 0.80, 'alta', 0.45]]);
    [, $p] = ($this->partido)('Leeds', 'Wolves', '2026-12-04 09:00', [['1x2', 'local', 0.80, 'alta', 0.45]], null, 'FT');
    $p->markets()->update(['outcome' => 'acierto']);
    ($this->apuesta)($p);

    $this->artisan('telegram:resumen')->assertSuccessful();
    $this->artisan('apuestas:liquidar')->assertSuccessful();
    config(['services.telegram.token' => TOKEN, 'services.telegram.chat_id' => '']);
    $this->artisan('telegram:resumen')->assertSuccessful();

    Http::assertNothingSent();
    expect(DB::table('avisos_telegram')->count())->toBe(0)
        ->and(Bet::sole()->status)->toBe('ganada');
});

it('el resumen trae solo Alta y Media-alta de hoy, del pronóstico vigente, agrupado por liga', function () {
    $champions = Competition::create(['name' => 'UEFA Champions League', 'country' => 'World', 'type' => 'copa', 'active' => true]);
    $temporadaUcl = $champions->seasons()->create(['year' => 2026, 'current' => true]);

    ($this->partido)('Arsenal', 'Chelsea', '2026-12-06 09:00', [
        ['1x2', 'local', 0.80, 'alta', 0.45], ['doble_oportunidad', '1x', 0.70, 'media_alta', 0.60],
        ['goles', 'mas_2.5', 0.60, 'media', 0.50]]);
    // Media nada más: no sale
    ($this->partido)('Everton', 'Fulham', '2026-12-06 11:00', [['1x2', 'local', 0.60, 'media', 0.45]]);
    // Por jugar con un pronóstico de una versión vieja: no se muestra (PronosticoVigente)
    ($this->partido)('Leeds', 'Wolves', '2026-12-06 12:00', [['1x2', 'local', 0.85, 'alta', 0.45]], '2.5');
    // Mañana: no sale
    ($this->partido)('Spurs', 'Brentford', '2026-12-07 09:00', [['1x2', 'local', 0.85, 'alta', 0.45]]);
    // Champions, más temprano pero va después de la Premier
    [$ucl] = ($this->partido)('Benfica', 'Ajax', '2026-12-06 08:00', [['1x2', 'visita', 0.70, 'media_alta', 0.30]]);
    $ucl->update(['season_id' => $temporadaUcl->id]);

    $this->artisan('telegram:resumen')->assertSuccessful();

    expect(($this->mensajes)())->toBe([implode("\n", [
        '☀️ <b>Resumen · domingo 6 dic</b>',
        '2 partidos · 3 picks (1 🟢 · 2 🟡)',
        '',
        '🏴󠁧󠁢󠁥󠁮󠁧󠁿 <b>Premier League</b>',
        '<code>09:00</code> · <b>Arsenal – Chelsea</b>',
        '   ⚽ 2.6',
        '   🟢 Resultado final: Arsenal',
        '   🟡 Doble oportunidad: Arsenal o Empate',
        '',
        '⭐ <b>Champions</b>',
        '<code>08:00</code> · <b>Benfica – Ajax</b>',
        '   ⚽ 2.6',
        '   🟡 Resultado final: Ajax',
        ...PIE,
    ])]);
});

it('sin picks lo dice; correrlo dos veces manda un solo mensaje y nunca días pasados', function () {
    ($this->partido)('Everton', 'Fulham', '2026-12-06 11:00', [['1x2', 'local', 0.60, 'media', 0.45]]);

    $this->artisan('telegram:resumen')->assertSuccessful();
    $this->artisan('telegram:resumen')->expectsOutput('El resumen de hoy ya se envió.')->assertSuccessful();
    // ponerse-al-dia lo corre desde las 6:00 y tampoco lo repite
    config(['tareas.lista' => ['telegram:resumen' => ['cada' => 'dia', 'desde_hora' => 6, 'depende' => []]]]);
    $this->artisan('ponerse-al-dia')->assertSuccessful();

    expect(($this->mensajes)())->toBe(["☀️ <b>Resumen · domingo 6 dic</b>\n\nHoy no hay picks Alta ni Media-alta. 😴"])
        ->and(DB::table('avisos_telegram')->where('tipo', 'dia')->pluck('clave')->all())->toBe(['2026-12-06']);

    // Otro día solo se puede ver, no enviar
    $this->artisan('telegram:resumen --fecha=2026-12-05')->assertFailed();
    expect(($this->mensajes)())->toHaveCount(1);
});

it('los partidos que ya empezaron van al final, plegados en "Ya empezaron"', function () {
    $champions = Competition::create(['name' => 'UEFA Champions League', 'country' => 'World', 'type' => 'copa', 'active' => true]);
    $temporadaUcl = $champions->seasons()->create(['year' => 2026, 'current' => true]);
    ($this->partido)('Arsenal', 'Chelsea', '2026-12-06 09:00', [['1x2', 'local', 0.80, 'alta', 0.45]]);
    ($this->partido)('Everton', 'Fulham', '2026-12-06 11:00', [['1x2', 'local', 0.80, 'alta', 0.45]]);
    [$ucl] = ($this->partido)('Benfica', 'Ajax', '2026-12-06 08:00', [['1x2', 'visita', 0.80, 'alta', 0.30]]);
    $ucl->update(['season_id' => $temporadaUcl->id]);
    // La laptop se encendió a las 10:00
    $this->travelTo(Carbon::parse('2026-12-06 10:00', 'America/El_Salvador'));

    $this->artisan('telegram:resumen')->assertSuccessful();

    expect(($this->mensajes)())->toBe([implode("\n", [
        '☀️ <b>Resumen · domingo 6 dic</b>',
        '3 partidos · 3 picks (3 🟢)',
        '',
        '🏴󠁧󠁢󠁥󠁮󠁧󠁿 <b>Premier League</b>',
        '<code>11:00</code> · <b>Everton – Fulham</b>',
        '   ⚽ 2.6',
        '   🟢 Resultado final: Everton',
        '',
        '<blockquote expandable>⏱ Ya empezaron (2)',
        '',
        '🏴󠁧󠁢󠁥󠁮󠁧󠁿 <b>Premier League</b>',
        '<code>09:00</code> · <b>Arsenal – Chelsea</b>',
        '   ⚽ 2.6',
        '   🟢 Resultado final: Arsenal',
        '',
        '⭐ <b>Champions</b>',
        '<code>08:00</code> · <b>Benfica – Ajax</b>',
        '   ⚽ 2.6',
        '   🟢 Resultado final: Ajax</blockquote>',
        ...PIE,
    ])]);
});

it('si todos ya empezaron lo dice y van en el bloque plegado', function () {
    ($this->partido)('Arsenal', 'Chelsea', '2026-12-06 09:00', [['1x2', 'local', 0.80, 'alta', 0.45]]);
    ($this->partido)('Everton', 'Fulham', '2026-12-06 11:00', [['1x2', 'local', 0.70, 'media_alta', 0.45]]);

    $texto = ResumenDelDia::texto('2026-12-06', Carbon::parse('2026-12-06 12:00', 'America/El_Salvador'));

    expect($texto)->toBe(implode("\n", [
        '☀️ <b>Resumen · domingo 6 dic</b>',
        '2 partidos · 2 picks (1 🟢 · 1 🟡)',
        '',
        'Todos los partidos de hoy ya empezaron',
        '',
        '<blockquote expandable>⏱ Ya empezaron (2)',
        '',
        '🏴󠁧󠁢󠁥󠁮󠁧󠁿 <b>Premier League</b>',
        '<code>09:00</code> · <b>Arsenal – Chelsea</b>',
        '   ⚽ 2.6',
        '   🟢 Resultado final: Arsenal',
        '<code>11:00</code> · <b>Everton – Fulham</b>',
        '   ⚽ 2.6',
        '   🟡 Resultado final: Everton</blockquote>',
        ...PIE,
    ]));
});

it('cada liga lleva su bandera y las demás un balón', function () {
    $hora = 8;

    foreach (['La Liga', 'Serie A', 'Bundesliga', 'Ligue 1', 'Eredivisie'] as $i => $nombre) {
        $temporada = Competition::create(['name' => $nombre, 'country' => 'X', 'type' => 'liga', 'active' => true])
            ->seasons()->create(['year' => 2026, 'current' => true]);
        [$f] = ($this->partido)("Local {$i}", "Visita {$i}", '2026-12-06 '.($hora + $i).':00', [['1x2', 'local', 0.80, 'alta', 0.45]]);
        $f->update(['season_id' => $temporada->id]);
    }

    expect(ResumenDelDia::texto('2026-12-06'))
        ->toContain('🇪🇸 <b>La Liga</b>')->toContain('🇮🇹 <b>Serie A</b>')->toContain('🇩🇪 <b>Bundesliga</b>')
        ->toContain('🇫🇷 <b>Ligue 1</b>')->toContain('⚽ <b>Eredivisie</b>');
});

it('de cada partido: la mejor opción de cada tipo (también córners y remates), hasta 4, y lo que se espera', function () {
    [, $p] = ($this->partido)('Arsenal', 'Chelsea', '2026-12-06 09:00', [
        ['1x2', 'local', 0.80, 'alta', 0.45], ['doble_oportunidad', '1x', 0.90, 'alta', 0.60], ['goles', 'mas_1.5', 0.80, 'alta', 0.75],
        ['corners_total', 'mas_9.5', 0.78, 'alta', 0.40], ['remates_total', 'mas_24.5', 0.77, 'alta', 0.30],
        ['remates_a_puerta_total', 'mas_8.5', 0.80, 'alta', 0.50], ['tarjetas_total', 'menos_5.5', 0.70, 'media_alta', 0.60],
        // "Mayor número" de córners: no es un total del partido
        ['corners_quien_mas', 'local', 0.80, 'alta', 0.20],
    ]);
    $p->forceFill(['details' => ['conteos' => [
        'corners' => ['local' => 5.1, 'visita' => 4.2], 'tarjetas' => ['local' => 1.6, 'visita' => 1.9],
        'remates' => ['local' => 14.0, 'visita' => 10.1], 'remates_a_puerta' => ['local' => 5.0, 'visita' => 3.2],
    ]]])->save();

    expect(ResumenDelDia::texto('2026-12-06'))->toBe(implode("\n", [
        '☀️ <b>Resumen · domingo 6 dic</b>',
        '1 partido · 4 picks (4 🟢)',
        '',
        '🏴󠁧󠁢󠁥󠁮󠁧󠁿 <b>Premier League</b>',
        '<code>09:00</code> · <b>Arsenal – Chelsea</b>',
        '   ⚽ 2.6 · 🚩 9.3 · 🟨 3.5 · 👟 24.1 · 🎯 8.2',
        '   🟢 Remates: Más de 24.5',
        '   🟢 Tiros de esquina: Más de 9.5 (10 o más)',
        '   🟢 Resultado final: Arsenal',
        '   🟢 Doble oportunidad: Arsenal o Empate',
        ...PIE,
    ]));
});

it('con más de 6 partidos cada liga va plegada; lleva la frase de Lo destacado y la línea de las copas', function () {
    // Arsenal ganó sus últimos 4 en casa: "Lo destacado" tiene una racha
    foreach (['Leeds', 'Wolves', 'Spurs', 'Brentford'] as $i => $rival) {
        ($this->partido)('Arsenal', $rival, '2026-11-'.(10 + $i * 5).' 09:00', [], null, 'FT');
    }

    foreach (['Arsenal', 'Everton', 'Burnley', 'Luton', 'Watford', 'Ipswich', 'Norwich'] as $i => $local) {
        ($this->partido)($local, "Rival {$i}", '2026-12-06 '.(9 + $i).':00', [['1x2', 'local', 0.80, 'alta', 0.45]]);
    }

    // Champions de mañana: tope Media, no trae picks pero se cuenta
    $champions = Competition::create(['name' => 'UEFA Champions League', 'country' => 'World', 'type' => 'copa', 'active' => true]);
    $ucl = $champions->seasons()->create(['year' => 2026, 'current' => true]);

    foreach ([['Benfica', 'Ajax', 'media'], ['Porto', 'Celtic', 'media'], ['Inter', 'Lazio', 'baja']] as [$l, $v, $nivel]) {
        [$f] = ($this->partido)($l, $v, '2026-12-07 12:00', [['1x2', 'local', 0.60, $nivel, 0.45]]);
        $f->update(['season_id' => $ucl->id]);
    }

    $texto = ResumenDelDia::texto('2026-12-06');

    expect($texto)->toStartWith(implode("\n", [
        '☀️ <b>Resumen · domingo 6 dic</b>',
        '7 partidos · 7 picks (7 🟢)',
        '',
        '<blockquote expandable>🏴󠁧󠁢󠁥󠁮󠁧󠁿 <b>Premier League</b>',
        '<code>09:00</code> · <b>Arsenal – Rival 0</b>',
        '   ⚽ 2.6',
        '   🟢 Resultado final: Arsenal',
        '   💡 <i>Arsenal: 4 victorias seguidas de local: 8 goles a favor y 4 en contra</i>',
    ]))
        ->toContain("   🟢 Resultado final: Norwich</blockquote>\n\n⭐ Champions (lunes): 2 partidos con opciones Media → ver en la página\n")
        ->and(substr_count($texto, '💡'))->toBe(1);

    // Con 6 partidos o menos, las ligas van sueltas
    Fixture::whereHas('homeTeam', fn ($q) => $q->where('name', 'Norwich'))->delete();
    expect(ResumenDelDia::texto('2026-12-06'))->not->toContain('<blockquote');
});

it('sin picks también avisa las copas del día siguiente', function () {
    $champions = Competition::create(['name' => 'UEFA Champions League', 'country' => 'World', 'type' => 'copa', 'active' => true]);
    [$f] = ($this->partido)('Benfica', 'Ajax', '2026-12-07 12:00', [['1x2', 'local', 0.60, 'media', 0.45]]);
    $f->update(['season_id' => $champions->seasons()->create(['year' => 2026, 'current' => true])->id]);

    expect(ResumenDelDia::texto('2026-12-06'))->toBe(implode("\n", [
        '☀️ <b>Resumen · domingo 6 dic</b>',
        '',
        'Hoy no hay picks Alta ni Media-alta. 😴',
        '',
        '⭐ Champions (lunes): 1 partido con opciones Media → ver en la página',
    ]));
});

it('--prueba manda el resumen sin anotarlo; --ver lo muestra con etiquetas', function () {
    ($this->partido)('Arsenal', 'Chelsea', '2026-12-07 09:00', [['1x2', 'local', 0.80, 'alta', 0.45]]);

    $this->artisan('telegram:resumen --ver --fecha=2026-12-07')->expectsOutputToContain('<code>09:00</code> · <b>Arsenal – Chelsea</b>')->assertSuccessful();
    Http::assertNothingSent();

    $this->artisan('telegram:resumen --prueba --fecha=2026-12-07')->assertSuccessful();

    expect(($this->enviados)())->toHaveCount(1)
        ->and(($this->enviados)()[0][0])->toBe('999')
        ->and(($this->enviados)()[0][1])->toContain('Resumen · lunes 7 dic')
        ->and(DB::table('avisos_telegram')->count())->toBe(0);
});

it('con canal, el resumen va al chat y al canal (anotados aparte); resultados y fallos nunca al canal', function () {
    config(['services.telegram.canal_id' => '-1007777']);
    ($this->partido)('Arsenal', 'Chelsea', '2026-12-06 09:00', [['1x2', 'local', 0.80, 'alta', 0.45]]);
    [, $p] = ($this->partido)('Leeds', 'Wolves', '2026-12-05 09:00', [['1x2', 'local', 0.80, 'alta', 0.45]], null, 'FT');
    $p->markets()->update(['outcome' => 'acierto']);
    ($this->apuesta)($p);

    // El canal falla la primera vez: el chat no se repite y el canal se intenta otra vez
    $this->respuesta = fn (Request $r) => $r['chat_id'] === '-1007777'
        ? Http::response(['ok' => false, 'description' => 'Bad Request'], 400)
        : Http::response(['ok' => true, 'result' => []]);
    $this->artisan('telegram:resumen')->assertFailed();
    $this->respuesta = fn () => Http::response(['ok' => true, 'result' => []]);
    $this->artisan('telegram:resumen')->assertSuccessful();
    $this->artisan('telegram:resumen')->expectsOutput('El resumen de hoy ya se envió.')->assertSuccessful();

    $this->artisan('apuestas:liquidar')->assertSuccessful();
    app(FallosDelSistema::class)->tareaFallida('datos:actualizar', 'Error 500');
    $this->artisan('telegram:probar --canal')->assertSuccessful();

    $enviados = collect(($this->enviados)());
    $resumen = $enviados->filter(fn ($e) => str_contains($e[1], 'Resumen ·'));
    expect($resumen->where(0, '999')->count())->toBe(1)
        ->and($resumen->where(0, '-1007777')->pluck(1)->all())->toHaveCount(2)
        ->and($resumen->where(0, '-1007777')->last()[1])->toEndWith("\n\n<i>Solo información del modelo, no es consejo de apuesta.</i>")
        ->and($resumen->where(0, '999')->first()[1])->not->toContain('consejo de apuesta')
        ->and($enviados->filter(fn ($e) => str_contains($e[1], 'Resultados de tus apuestas') || str_contains($e[1], 'Falló'))->pluck(0)->unique()->all())->toBe(['999'])
        ->and($enviados->last())->toBe(['-1007777', 'Conexión lista ✅'])
        ->and(DB::table('avisos_telegram')->whereIn('tipo', ['dia', 'dia_canal'])->pluck('tipo')->sort()->values()->all())->toBe(['dia', 'dia_canal']);
});

it('avisa las apuestas liquidadas en un solo mensaje, reales y práctica aparte, una sola vez y sin cuotas', function () {
    [, $p1] = ($this->partido)('Leeds', 'Wolves', '2026-12-05 09:00', [['1x2', 'local', 0.80, 'alta', 0.45]], null, 'FT');
    [, $p2] = ($this->partido)('Spurs', 'Brentford', '2026-12-05 11:00', [['1x2', 'local', 0.70, 'media_alta', 0.45]], null, 'FT');
    $p1->markets()->update(['outcome' => 'acierto']);
    $p2->markets()->update(['outcome' => 'fallo']);
    ($this->apuesta)($p1);
    ($this->apuesta)($p2, Bet::REAL);
    // Las de otro usuario no van al chat del administrador
    ($this->apuesta)($p1, Bet::PRACTICA, User::factory()->create());

    $this->artisan('apuestas:liquidar')->assertSuccessful();
    $this->artisan('apuestas:liquidar')->assertSuccessful();

    $mensajes = ($this->mensajes)();
    expect($mensajes)->toBe([implode("\n", [
        '🏁 <b>Resultados de tus apuestas</b>',
        '',
        '💵 <b>Reales</b> · 1 ❌',
        '❌ <b>Spurs 2-1 Brentford</b>',
        '   Resultado final: Spurs',
        '',
        '🧪 <b>Práctica</b> · 1 ✅',
        '✅ <b>Leeds 2-1 Wolves</b>',
        '   Resultado final: Leeds',
    ])])
        ->and($mensajes[0])->not->toContain('1.87')->not->toContain('1,87')->not->toMatch('/cuota/i');
});

it('un fold lleva cuántas ganó (sin contar las anuladas) y cada selección con su resultado', function () {
    // [local, visita, mercado, opción, resultado del historial]
    $selecciones = [
        ['Leeds', 'Wolves', 'doble_oportunidad', '1x', 'acierto'],
        ['Spurs', 'Brentford', 'goles', 'mas_1.5', 'acierto'],
        ['Everton', 'Fulham', '1x2', 'local', 'fallo'],
        ['Burnley', 'Luton', '1x2', 'visita', 'anulada'],
    ];
    $b = Bet::create(['user_id' => $this->admin->id, 'mode' => Bet::PRACTICA, 'units' => 1, 'unit_value' => 10, 'stake' => 10,
        'odd' => 5.2, 'status' => 'pendiente', 'placed_at' => now()->subDays(2)]);

    foreach ($selecciones as $i => [$l, $v, $mercado, $opcion, $resultado]) {
        [, $p] = ($this->partido)($l, $v, '2026-12-05 0'.($i + 6).':00', [[$mercado, $opcion, 0.80, 'alta', 0.45]], null, 'FT');
        $p->markets()->update(['outcome' => $resultado]);
        $b->selections()->create(['fixture_id' => $p->fixture_id, 'prediction_id' => $p->id, 'market' => $mercado, 'selection' => $opcion,
            'probability' => 0.8, 'confidence' => 'alta', 'model_version' => $p->model_version, 'odd' => 1.7]);
    }

    $this->artisan('apuestas:liquidar')->assertSuccessful();

    $mensaje = ($this->mensajes)();
    expect($mensaje)->toBe([implode("\n", [
        '🏁 <b>Resultados de tus apuestas</b>',
        '',
        '🧪 <b>Práctica</b> · 1 ❌',
        '❌ <b>Fold de 4</b> · 2 de 3',
        '   ✅ Leeds 2-1 Wolves · Doble oportunidad: Leeds o Empate',
        '   ✅ Spurs 2-1 Brentford · Goles: Más de 1.5',
        '   ❌ Everton 2-1 Fulham · Resultado final: Everton',
        '   ↩️ Burnley 2-1 Luton · Resultado final: Luton',
    ])])
        ->and($mensaje[0])->not->toContain('5.2')->not->toContain('1.7')->not->toMatch('/\b(cuota|unidad|ganancia)/i');
});

it('si Telegram falla, liquidar termina bien y el aviso se intenta otra vez después', function () {
    [, $p] = ($this->partido)('Leeds', 'Wolves', '2026-12-05 09:00', [['1x2', 'local', 0.80, 'alta', 0.45]], null, 'FT');
    $p->markets()->update(['outcome' => 'acierto']);
    ($this->apuesta)($p);
    $this->respuesta = fn () => Http::response(['ok' => false, 'description' => 'Internal error'], 500);

    $this->artisan('apuestas:liquidar')->assertSuccessful();

    // 1 intento y 2 reintentos; la apuesta quedó liquidada y el aviso no quedó marcado
    expect(collect(Http::recorded())->count())->toBe(3)
        ->and(Bet::sole()->status)->toBe('ganada')
        ->and(DB::table('avisos_telegram')->count())->toBe(0);

    $this->respuesta = fn () => Http::response(['ok' => true, 'result' => []]);
    $this->artisan('apuestas:liquidar')->assertSuccessful();
    expect(DB::table('avisos_telegram')->where('tipo', 'resultado')->count())->toBe(1);
});

it('sin internet el resumen queda pendiente y el token no aparece en ningún log', function () {
    $log = storage_path('logs/telegram-prueba.log');
    @unlink($log);
    config(['logging.default' => 'telegram_prueba', 'logging.channels.telegram_prueba' => ['driver' => 'single', 'path' => $log, 'level' => 'debug']]);
    $this->respuesta = Http::failedConnection('cURL error 7: Failed to connect for https://api.telegram.org/bot'.TOKEN.'/sendMessage');

    $this->artisan('telegram:resumen')->assertFailed();
    $this->artisan('telegram:probar')->assertFailed();
    $this->artisan('telegram:vincular')->assertFailed();

    $texto = file_get_contents($log);
    @unlink($log);
    expect($texto)->toContain('Telegram: no se pudo conectar')->toContain('bot***')
        ->not->toContain(TOKEN)->not->toContain('SECRETO')
        ->and(DB::table('avisos_telegram')->count())->toBe(0);
});

it('parte los mensajes de más de 4096 caracteres', function () {
    $largo = implode("\n", array_fill(0, 300, str_repeat('a', 30)));
    $partes = ClienteTelegram::partir($largo);

    expect($partes)->toHaveCount(3)
        ->and(max(array_map('mb_strlen', $partes)))->toBeLessThanOrEqual(4096)
        ->and(implode("\n", $partes))->toBe($largo)
        ->and(ClienteTelegram::partir(str_repeat('b', 9000)))->toHaveCount(3);

    expect((new ClienteTelegram)->enviar($largo))->toBeTrue()
        ->and(($this->mensajes)())->toHaveCount(3);
});

it('al partir un mensaje largo cada parte queda con sus etiquetas cerradas y los picks con su partido', function () {
    $liga = fn (string $nombre, int $n) => ['', '⚽ <b>'.$nombre.'</b>', ...array_merge(...array_map(fn ($i) => [
        "<code>1{$i}:00</code> · <b>Local {$i} – Visita {$i}</b>",
        '   🟢 Resultado final: Local '.$i,
        '   🟡 Goles: Más de 1.5',
    ], range(1, $n)))];
    $texto = implode("\n", [
        '☀️ <b>Resumen · domingo 6 dic</b>',
        ...$liga('Liga A', 30), ...$liga('Liga B', 30),
        '',
        '<blockquote expandable>⏱ Ya empezaron (60)',
        ...$liga('Liga C', 30), ...$liga('Liga D', 30),
    ]).'</blockquote>';

    $partes = ClienteTelegram::partir($texto);

    expect(count($partes))->toBeGreaterThan(2);

    foreach ($partes as $parte) {
        expect(mb_strlen($parte))->toBeLessThanOrEqual(4096);

        foreach (['b', 'code', 'i', 'blockquote'] as $etiqueta) {
            expect(preg_match_all("/<{$etiqueta}[ >]/", $parte))->toBe(substr_count($parte, "</{$etiqueta}>"));
        }

        // Nunca empieza con un pick suelto: cada parte arranca en una liga o en un partido
        expect(strip_tags(explode("\n", $parte)[0]))->not->toStartWith(' ');
    }

    // Lo de las ligas C y D sigue plegado en todas sus partes; no se pierde ni se repite ningún renglón
    $renglones = fn ($t) => array_values(array_filter(explode("\n", strip_tags($t)), fn ($r) => $r !== ''));
    $plegadas = collect($partes)->filter(fn ($p) => str_contains($p, 'Liga C') || str_contains($p, 'Liga D'));
    expect(array_merge(...array_map($renglones, $partes)))->toBe($renglones($texto))
        ->and($plegadas)->not->toBeEmpty()
        ->and($plegadas->every(fn ($p) => str_starts_with($p, '<blockquote expandable>') && str_ends_with($p, '</blockquote>')))->toBeTrue()
        // El título "Ya empezaron" nunca queda solo: va con la primera liga del bloque
        ->and(collect($partes)->first(fn ($p) => str_contains($p, 'Ya empezaron')))->toContain('Liga C');
});

it('avisa una vez al día si una tarea de ponerse-al-dia falla, sin datos sensibles', function () {
    config(['tareas.lista' => ['datos:actualizar' => ['cada' => 'hora', 'depende' => []]], 'services.football_data_org.key' => 'clave-fd-777']);
    app()->instance(EjecutorDeTareas::class, new class extends EjecutorDeTareas
    {
        public function ejecutar(string $tarea): array
        {
            return [false, "Descargando…\nError 403 con la clave clave-fd-777: no se pudo conectar."];
        }
    });

    $this->artisan('ponerse-al-dia')->assertSuccessful();
    $this->travel(1)->hours();
    $this->artisan('ponerse-al-dia')->assertSuccessful();

    $fallos = array_values(array_filter(($this->mensajes)(), fn ($m) => str_contains($m, 'Falló')));
    expect($fallos)->toBe(["⚠️ <b>Falló datos:actualizar</b>\n<code>Error 403 con la clave ***: no se pudo conectar.</code>\nSe reintenta la próxima hora."]);
});

it('avisa si la copia de la base falla o si la última tiene más de 36 horas', function () {
    $copia = Mockery::mock(CopiaDeLaBase::class);
    $copia->shouldReceive('copiaDiaria')->andThrow(new RuntimeException('pg_dump terminó con error.'));
    $copia->shouldReceive('ultima')->andReturn(['archivo' => 'diaria-2026-12-04.dump', 'bytes' => 5_000_000, 'fecha' => now()->subHours(40)]);
    app()->instance(CopiaDeLaBase::class, $copia);
    config(['tareas.lista' => ['base:copia' => ['cada' => 'dia', 'depende' => []]]]);

    $this->artisan('base:copia')->assertFailed();
    $this->artisan('ponerse-al-dia')->assertSuccessful();
    $this->artisan('ponerse-al-dia')->assertSuccessful();

    expect(($this->mensajes)())->toBe([
        "⚠️ <b>La copia de la base falló</b>\n<code>pg_dump terminó con error.</code>\nSe reintenta la próxima hora.",
        "⚠️ <b>La última copia de la base tiene más de 36 horas</b>\nEs del 04/12 15:00.",
    ]);
});

it('cada aviso se apaga con su interruptor', function () {
    config(['services.telegram.avisos.dia' => false]);
    ($this->partido)('Arsenal', 'Chelsea', '2026-12-06 09:00', [['1x2', 'local', 0.80, 'alta', 0.45]]);

    $this->artisan('telegram:resumen')->assertSuccessful();
    Http::assertNothingSent();
});

it('vincular muestra el chat_id sin escribir el .env; probar manda el mensaje de prueba', function () {
    $env = file_get_contents(base_path('.env.example'));
    $this->respuesta = fn (Request $r) => Http::response(['ok' => true, 'result' => str_ends_with($r->url(), '/getUpdates') ? [
        ['update_id' => 1, 'message' => ['chat' => ['id' => 4242, 'first_name' => 'Prueba', 'type' => 'private'], 'text' => 'hola']],
        ['update_id' => 2, 'channel_post' => ['chat' => ['id' => -100555, 'title' => 'Picks del día', 'type' => 'channel'], 'text' => 'hola']],
        ['update_id' => 3, 'my_chat_member' => ['chat' => ['id' => -100666, 'title' => 'Otro canal', 'type' => 'channel']]],
    ] : []]);

    // Un dato por fila de la tabla (cada renglón de la salida cuenta una sola vez)
    $this->artisan('telegram:vincular')->expectsOutputToContain('4242')->expectsOutputToContain('-100555 | Picks del día | channel')
        ->expectsOutputToContain('Otro canal')->expectsOutputToContain('TELEGRAM_CANAL_ID')->assertSuccessful();
    $this->artisan('telegram:probar')->assertSuccessful();

    expect(($this->mensajes)())->toBe(['Conexión lista ✅'])
        ->and(file_get_contents(base_path('.env.example')))->toBe($env)
        ->and($env)->toContain("TELEGRAM_BOT_TOKEN=\n")->toContain("TELEGRAM_CHAT_ID=\n")->toContain("TELEGRAM_CANAL_ID=\n")
        ->toContain('TELEGRAM_AVISO_DIA=true')->toContain('TELEGRAM_AVISO_RESULTADOS=true')->toContain('TELEGRAM_AVISO_FALLOS=true');
});
