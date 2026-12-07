<?php

use App\Services\Operacion\EjecutorDeTareas;
use App\Services\Operacion\EsperaDeLaBase;
use App\Services\Operacion\TareasProgramadas;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Symfony\Component\Yaml\Yaml;

// Ejecutor falso: anota lo que corre y falla las tareas de $this->sinInternet
beforeEach(function () {
    $this->corridas = [];
    $this->sinInternet = [];
    $prueba = $this;

    app()->instance(EjecutorDeTareas::class, new class($prueba) extends EjecutorDeTareas
    {
        public function __construct(private $prueba) {}

        public function ejecutar(string $tarea): array
        {
            $this->prueba->corridas[] = $tarea;

            return in_array($tarea, $this->prueba->sinInternet, true) ? [false, 'No se pudo conectar con football-data.org.'] : [true, "{$tarea} listo.\n"];
        }
    });

    // referencia:ligas, esperados:pasados, base:copia (al final de la lista) y telegram:resumen se prueban aparte, abajo
    config(['tareas.lista' => array_diff_key(config('tareas.lista'), ['referencia:ligas' => true, 'esperados:pasados' => true, 'base:copia' => true, 'telegram:resumen' => true])]);
    $this->tareas = app(TareasProgramadas::class);
    $this->correr = function () {
        $this->corridas = [];
        $this->artisan('ponerse-al-dia')->assertSuccessful();

        return $this->corridas;
    };
});

const TODAS = ['csv:importar', 'datos:actualizar', 'plantillas:actualizar', 'csv:proximos', 'csv:recientes', 'pronosticos:generar', 'historial:marcar', 'apuestas:liquidar',
    'practica:automatica', 'resultados:recientes'];
// Las diarias de medianoche y la de cada hora (resultados:recientes). csv:recientes es de la mañana (desde las 6:00).
const DIARIAS = ['datos:actualizar', 'csv:proximos', 'pronosticos:generar', 'historial:marcar', 'apuestas:liquidar', 'resultados:recientes'];

it('corre en orden lo que falta y no lo repite en el mismo día', function () {
    // Miércoles 9 de diciembre, 10:00 en El Salvador
    $this->travelTo('2026-12-09 16:00');

    expect(($this->correr)())->toBe(TODAS)
        ->and(($this->correr)())->toBe([]);

    // Otra hora del mismo día: solo la de cada hora
    $this->travelTo('2026-12-09 23:00');
    expect(($this->correr)())->toBe(['resultados:recientes'])
        ->and(($this->correr)())->toBe([]);
});

it('sin internet no marca como hecha la tarea y la reintenta la hora siguiente, sin repetir lo demás', function () {
    $this->travelTo('2026-12-09 14:00');
    $this->sinInternet = ['datos:actualizar', 'csv:proximos'];

    // Los pronósticos e historial se hacen con lo que hay
    expect(($this->correr)())->toBe(TODAS)
        ->and($this->tareas->terminada('datos:actualizar'))->toBeNull()
        ->and(DB::table('tareas_programadas')->where('tarea', 'datos:actualizar')->value('error'))->toContain('No se pudo conectar')
        ->and($this->tareas->terminada('pronosticos:generar'))->not->toBeNull();

    // Sigue sin internet: solo se reintentan las que fallaron
    $this->travelTo('2026-12-09 15:00');
    expect(($this->correr)())->toBe(['datos:actualizar', 'csv:proximos', 'resultados:recientes']);

    // Vuelve la red: llegan los datos y se rehacen los pronósticos y el historial con ellos
    $this->sinInternet = [];
    $this->travelTo('2026-12-09 16:00');
    expect(($this->correr)())->toBe(['datos:actualizar', 'csv:proximos', 'pronosticos:generar', 'historial:marcar', 'apuestas:liquidar', 'resultados:recientes'])
        ->and(DB::table('tareas_programadas')->where('tarea', 'datos:actualizar')->value('error'))->toBeNull()
        ->and(($this->correr)())->toBe([]);
});

it('un día nuevo repite las diarias y csv:importar solo desde el martes', function () {
    // Miércoles
    $this->travelTo('2026-12-09 16:00');
    ($this->correr)();

    // Jueves a las 00:30 en El Salvador (06:30 UTC): las diarias otra vez; la semanal ya está
    $this->travelTo('2026-12-10 06:30');
    expect(($this->correr)())->toBe(DIARIAS);

    // Lunes 23:30 en El Salvador (martes 05:30 UTC): todavía es la semana anterior. csv:recientes no corrió desde el
    // miércoles: le toca
    $this->travelTo('2026-12-15 05:30');
    expect(($this->correr)())->toBe(['datos:actualizar', 'csv:proximos', 'csv:recientes', 'pronosticos:generar', 'historial:marcar',
        'apuestas:liquidar', 'resultados:recientes']);

    // Martes 00:30 en El Salvador: día y semana nuevos; csv:recientes ya corrió en su día (desde el lunes a las 6:00)
    $this->travelTo('2026-12-15 06:30');
    expect(($this->correr)())->toBe(array_values(array_diff(TODAS, ['csv:recientes'])));
});

it('si csv:importar falla el martes, lo reintenta cada hora y al lograrlo rehace lo que depende de él', function () {
    $this->travelTo('2026-12-15 12:00');
    $this->sinInternet = ['csv:importar'];
    ($this->correr)();

    $this->travelTo('2026-12-16 12:00');
    expect(($this->correr)())->toContain('csv:importar');

    $this->sinInternet = [];
    $this->travelTo('2026-12-16 13:00');
    expect(($this->correr)())->toBe(['csv:importar', 'pronosticos:generar', 'historial:marcar', 'apuestas:liquidar', 'practica:automatica', 'resultados:recientes']);
});

it('csv:recientes corre en la mañana y en la misma corrida rehace el historial y las apuestas', function () {
    // Miércoles 10:00 en El Salvador: todo
    $this->travelTo('2026-12-09 16:00');
    ($this->correr)();

    // Jueves 00:30: las diarias de medianoche, sin csv:recientes (su día empieza a las 6:00)
    $this->travelTo('2026-12-10 06:30');
    expect(($this->correr)())->not->toContain('csv:recientes');

    // Jueves 6:30: trae córners, tarjetas y remates, y en seguida se rehacen pronósticos, historial y apuestas
    $this->travelTo('2026-12-10 12:30');
    expect(($this->correr)())->toBe(['csv:recientes', 'pronosticos:generar', 'historial:marcar', 'apuestas:liquidar', 'resultados:recientes'])
        ->and(($this->correr)())->toBe([]);

    // El mismo jueves en la tarde ya no se repite
    $this->travelTo('2026-12-10 22:00');
    expect(($this->correr)())->toBe(['resultados:recientes']);
});

it('calcula el inicio del día y de la semana en hora de El Salvador', function () {
    $inicio = fn ($cada, $ahora) => $this->tareas->inicioDelPeriodo($cada, CarbonImmutable::parse($ahora, 'UTC'))->toDateTimeString();

    // 9 dic 03:00 UTC = 8 dic 21:00 local
    expect($inicio('dia', '2026-12-09 03:00'))->toBe('2026-12-08 06:00:00')
        ->and($inicio('dia', '2026-12-09 07:00'))->toBe('2026-12-09 06:00:00')
        // Martes 8 de diciembre a las 00:00 local
        ->and($inicio('semana', '2026-12-08 07:00'))->toBe('2026-12-08 06:00:00')
        ->and($inicio('semana', '2026-12-14 12:00'))->toBe('2026-12-08 06:00:00')
        ->and($inicio('semana', '2026-12-08 05:00'))->toBe('2026-12-01 06:00:00')
        // Cada hora: desde el inicio de la hora
        ->and($inicio('hora', '2026-12-09 03:47'))->toBe('2026-12-09 03:00:00');

    // Un día que empieza a las 6:00 local (12:00 UTC): antes de esa hora sigue el de ayer
    $desdeLas6 = fn ($ahora) => $this->tareas->inicioDelPeriodo('dia', CarbonImmutable::parse($ahora, 'UTC'), 6)->toDateTimeString();
    expect($desdeLas6('2026-12-09 11:59'))->toBe('2026-12-08 12:00:00')
        ->and($desdeLas6('2026-12-09 12:00'))->toBe('2026-12-09 12:00:00')
        ->and($desdeLas6('2026-12-10 03:00'))->toBe('2026-12-09 12:00:00');
});

it('un error inesperado de un comando cuenta como fallo y no detiene a los demás', function () {
    $this->travelTo('2026-12-09 16:00');
    app()->forgetInstance(EjecutorDeTareas::class);
    config(['tareas.lista' => ['no:existe' => ['cada' => 'dia', 'depende' => []], 'inspire' => ['cada' => 'dia', 'depende' => []]]]);

    $this->artisan('ponerse-al-dia')->assertSuccessful();

    expect($this->tareas->terminada('no:existe'))->toBeNull()
        ->and(DB::table('tareas_programadas')->where('tarea', 'no:existe')->value('error'))->toContain('no:existe')
        ->and($this->tareas->terminada('inspire'))->not->toBeNull();
});

it('--ver solo muestra el estado y no corre nada', function () {
    $this->artisan('ponerse-al-dia', ['--ver' => true])->expectsOutputToContain('FALTA')->assertSuccessful();
    expect($this->corridas)->toBe([]);
});

it('no corre si otra puesta al día tiene el candado', function () {
    $candado = Cache::lock('ponerse-al-dia', 60);
    $candado->get();

    $this->artisan('ponerse-al-dia')->expectsOutputToContain('Ya hay otra puesta al día corriendo')->assertSuccessful();
    expect($this->corridas)->toBe([]);
    $candado->release();
});

it('el scheduler la llama cada hora en lugar de las tareas a hora fija', function () {
    $eventos = collect(app(Schedule::class)->events());
    $puesta = $eventos->first(fn ($e) => str_contains($e->command, 'ponerse-al-dia'));

    expect($puesta)->not->toBeNull()
        ->and($puesta->expression)->toBe('0 * * * *');

    foreach (TODAS as $tarea) {
        expect($eventos->contains(fn ($e) => str_contains($e->command, "'{$tarea}'") || str_ends_with($e->command, " {$tarea}")))->toBeFalse($tarea);
    }
});

it('los contenedores arrancan solos con Docker', function () {
    $compose = Yaml::parseFile(base_path('docker-compose.yml'), Yaml::PARSE_CUSTOM_TAGS);

    foreach (['app', 'nginx', 'postgres', 'queue', 'scheduler', 'mailpit'] as $servicio) {
        expect($compose['services'][$servicio]['restart'] ?? null)->toBe('unless-stopped', $servicio);
    }

    expect($compose['services']['scheduler']['command'])->toContain('ponerse-al-dia --al-arrancar');
});

it('al arrancar el contenedor suelta el candado de una corrida cortada', function () {
    // Una corrida anterior se cortó (la laptop se apagó) y dejó el candado puesto
    Cache::lock('ponerse-al-dia', 3600)->get();
    $this->travelTo('2026-12-09 16:00');

    $this->artisan('ponerse-al-dia', ['--al-arrancar' => true])->assertSuccessful();
    expect($this->corridas)->toBe(TODAS)
        ->and(Cache::lock('ponerse-al-dia', 60)->get())->toBeTrue();
});

// Arranque seguro: después de un corte de luz PostgreSQL tarda en responder
it('al arrancar espera a que la base responda y después corre las tareas', function () {
    Sleep::fake();
    config(['tareas.espera_base' => ['segundos_maximo' => 30, 'cada_segundos' => 3]]);
    $intentos = 0;
    // La base responde al cuarto intento
    app()->instance(EsperaDeLaBase::class, new EsperaDeLaBase(function () use (&$intentos) {
        return ++$intentos >= 4;
    }));
    $this->travelTo('2026-12-09 16:00');

    $this->artisan('ponerse-al-dia', ['--al-arrancar' => true])->assertSuccessful();

    expect($intentos)->toBe(4)
        ->and($this->corridas)->toBe(TODAS);
    Sleep::assertSleptTimes(3);
    Sleep::assertSequence([Sleep::for(3)->seconds(), Sleep::for(3)->seconds(), Sleep::for(3)->seconds()]);
});

it('si la base no responde en el tiempo máximo, no corre nada y avisa', function () {
    Sleep::fake();
    config(['tareas.espera_base' => ['segundos_maximo' => 30, 'cada_segundos' => 3]]);
    $intentos = 0;
    app()->instance(EsperaDeLaBase::class, new EsperaDeLaBase(function () use (&$intentos) {
        $intentos++;

        return false;
    }));

    $this->artisan('ponerse-al-dia', ['--al-arrancar' => true])
        ->expectsOutputToContain('La base de datos no respondió en 30 segundos')
        ->assertFailed();

    // 30 segundos de espera: 11 intentos con 10 pausas de 3 segundos
    expect($intentos)->toBe(11)
        ->and($this->corridas)->toBe([]);
    Sleep::assertSleptTimes(10);
});

it('con la base de verdad responde al primer intento, sin esperar', function () {
    Sleep::fake();

    expect(app(EsperaDeLaBase::class)->esperar())->toBeTrue();
    Sleep::assertNeverSlept();
});

it('la referencia de copas, esperados:pasados y la copia de la base corren cada día, al final', function () {
    $lista = require base_path('config/tareas.php');

    expect(array_slice(array_keys($lista['lista']), -3))->toBe(['referencia:ligas', 'esperados:pasados', 'base:copia'])
        ->and($lista['lista']['referencia:ligas'])->toBe(['cada' => 'dia', 'depende' => ['csv:importar', 'datos:actualizar', 'csv:recientes']])
        ->and($lista['lista']['base:copia'])->toBe(['cada' => 'dia', 'depende' => []])
        ->and($lista['lista']['esperados:pasados'])->toBe(['cada' => 'dia', 'depende' => ['csv:importar', 'datos:actualizar', 'csv:recientes']]);
});

it('el resumen de Telegram va cada día desde las 6:00, justo después de los pronósticos', function () {
    $lista = array_keys((require base_path('config/tareas.php'))['lista']);
    $posicion = array_search('pronosticos:generar', $lista, true);

    expect($lista[$posicion + 1])->toBe('telegram:resumen')
        ->and((require base_path('config/tareas.php'))['lista']['telegram:resumen'])->toBe(['cada' => 'dia', 'desde_hora' => 6, 'depende' => []]);
});
