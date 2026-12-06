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
use App\Telegram\ResumenDelDia;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

// Fase 6A: avisos por Telegram (solo enviar). Sin llamadas reales: todo con Http::fake.
const TOKEN = '123456:SECRETO-de-prueba_xyz';

beforeEach(function () {
    // Domingo 6 de diciembre, 7:00 en El Salvador (13:00 UTC)
    $this->travelTo(Carbon::parse('2026-12-06 13:00', 'UTC'));
    config(['services.telegram.token' => TOKEN, 'services.telegram.chat_id' => '999', 'services.telegram.espera_ms' => 0,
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
        '<b>Resumen del día · domingo 6 dic</b>',
        '',
        '<b>Premier League</b>',
        '09:00 · Arsenal – Chelsea · Resultado final: Arsenal · Alta',
        '09:00 · Arsenal – Chelsea · Doble oportunidad: Arsenal o Empate · Media-alta',
        '',
        '<b>UEFA Champions League</b>',
        '08:00 · Benfica – Ajax · Resultado final: Ajax · Media-alta',
        '',
        '<i>Las 2 mejores opciones de Bet365 de cada partido, como en la lista. Horas de El Salvador.</i>',
    ])]);
});

it('sin picks lo dice; correrlo dos veces manda un solo mensaje y nunca días pasados', function () {
    ($this->partido)('Everton', 'Fulham', '2026-12-06 11:00', [['1x2', 'local', 0.60, 'media', 0.45]]);

    $this->artisan('telegram:resumen')->assertSuccessful();
    $this->artisan('telegram:resumen')->expectsOutput('El resumen de hoy ya se envió.')->assertSuccessful();
    // ponerse-al-dia lo corre desde las 6:00 y tampoco lo repite
    config(['tareas.lista' => ['telegram:resumen' => ['cada' => 'dia', 'desde_hora' => 6, 'depende' => []]]]);
    $this->artisan('ponerse-al-dia')->assertSuccessful();

    expect(($this->mensajes)())->toBe(["<b>Resumen del día · domingo 6 dic</b>\n\n".ResumenDelDia::SIN_PICKS])
        ->and(DB::table('avisos_telegram')->where('tipo', 'dia')->pluck('clave')->all())->toBe(['2026-12-06']);

    // Otro día solo se puede ver, no enviar
    $this->artisan('telegram:resumen --fecha=2026-12-05')->assertFailed();
    expect(($this->mensajes)())->toHaveCount(1);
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
        '<b>Resultados de tus apuestas</b>',
        '',
        '<b>Reales</b>',
        '❌ Perdida · Spurs 2-1 Brentford · Resultado final: Spurs',
        '',
        '<b>Práctica</b>',
        '✅ Ganada · Leeds 2-1 Wolves · Resultado final: Leeds',
    ])])
        ->and($mensajes[0])->not->toContain('1.87')->not->toContain('1,87')->not->toMatch('/cuota/i');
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
    expect($fallos)->toBe(["⚠️ <b>Falló datos:actualizar</b>\nError 403 con la clave ***: no se pudo conectar.\nSe reintenta la próxima hora."]);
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
        "⚠️ <b>La copia de la base falló</b>\npg_dump terminó con error.\nSe reintenta la próxima hora.",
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
    ] : []]);

    $this->artisan('telegram:vincular')->expectsOutputToContain('4242')->assertSuccessful();
    $this->artisan('telegram:probar')->assertSuccessful();

    expect(($this->mensajes)())->toBe(['Conexión lista ✅'])
        ->and(file_get_contents(base_path('.env.example')))->toBe($env)
        ->and($env)->toContain("TELEGRAM_BOT_TOKEN=\n")->toContain("TELEGRAM_CHAT_ID=\n")
        ->toContain('TELEGRAM_AVISO_DIA=true')->toContain('TELEGRAM_AVISO_RESULTADOS=true')->toContain('TELEGRAM_AVISO_FALLOS=true');
});
