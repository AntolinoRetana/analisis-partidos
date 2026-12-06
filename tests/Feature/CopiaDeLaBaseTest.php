<?php

use App\Models\User;
use App\Services\Operacion\CopiaDeLaBase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;

// Copias de seguridad: sin pg_dump de verdad (las pruebas usan SQLite); se prueba la carpeta, la limpieza y el panel
beforeEach(function () {
    $this->carpeta = sys_get_temp_dir().'/copias-prueba-'.uniqid();
    File::makeDirectory($this->carpeta);
    config(['respaldos.carpeta' => $this->carpeta, 'respaldos.configurada' => true]);
    // Archivo de N bytes con fecha de modificación
    $this->archivo = function (string $nombre, int $bytes = 2_000_000, ?string $fecha = null) {
        file_put_contents("{$this->carpeta}/{$nombre}", str_repeat('x', $bytes));
        if ($fecha) {
            touch("{$this->carpeta}/{$nombre}", Carbon::parse($fecha)->getTimestamp());
        }
    };
});

afterEach(fn () => File::deleteDirectory($this->carpeta));

it('deja las últimas 7 diarias y 4 semanales y nunca toca otros archivos', function () {
    foreach (range(1, 10) as $d) {
        ($this->archivo)(sprintf('diaria-2026-11-%02d.dump', $d), 10);
    }
    foreach (['2026-10-04', '2026-10-11', '2026-10-18', '2026-10-25', '2026-11-01', '2026-11-08'] as $f) {
        ($this->archivo)("semanal-{$f}.dump", 10);
    }
    foreach (['otro.txt', 'antes-de-restaurar-2026-11-01-1200.dump', 'diaria-vieja.dump', 'diaria-2026-11-01.dump.parcial', 'midiaria-2026-01-01.dump'] as $f) {
        ($this->archivo)($f, 10);
    }

    $borrados = app(CopiaDeLaBase::class)->limpiar();

    expect($borrados)->toEqualCanonicalizing(['diaria-2026-11-01.dump', 'diaria-2026-11-02.dump', 'diaria-2026-11-03.dump',
        'semanal-2026-10-04.dump', 'semanal-2026-10-11.dump']);
    $quedan = collect(scandir($this->carpeta))->reject(fn ($f) => in_array($f, ['.', '..']))->values()->all();
    expect($quedan)->toContain('diaria-2026-11-04.dump', 'diaria-2026-11-10.dump', 'semanal-2026-10-18.dump', 'semanal-2026-11-08.dump',
        'otro.txt', 'antes-de-restaurar-2026-11-01-1200.dump', 'diaria-vieja.dump', 'diaria-2026-11-01.dump.parcial', 'midiaria-2026-01-01.dump')
        ->and(count($quedan))->toBe(7 + 4 + 5);
});

it('la última copia buena ignora las de menos de 1 MB y los otros archivos', function () {
    ($this->archivo)('diaria-2026-12-03.dump', 2_000_000, '2026-12-03 06:00');
    ($this->archivo)('diaria-2026-12-04.dump', 500, '2026-12-04 06:00');
    ($this->archivo)('antes-de-restaurar-2026-12-05-0900.dump', 3_000_000, '2026-12-05 09:00');

    $ultima = app(CopiaDeLaBase::class)->ultima();

    expect($ultima['archivo'])->toBe('diaria-2026-12-03.dump')->and($ultima['bytes'])->toBe(2_000_000);
});

it('base:copia falla sin BACKUP_DIR y no deja nada', function () {
    config(['respaldos.configurada' => false]);

    $this->artisan('base:copia')->expectsOutputToContain('Falta BACKUP_DIR')->assertFailed();
    expect(array_diff(scandir($this->carpeta), ['.', '..']))->toBeEmpty();
});

it('base:restaurar rechaza un archivo que no existe o con carpetas', function () {
    $this->artisan('base:restaurar', ['archivo' => 'diaria-2026-12-01.dump'])->expectsOutputToContain('No existe')->assertFailed();
    $this->artisan('base:restaurar', ['archivo' => '../.env'])->expectsOutputToContain('No existe')->assertFailed();
});

it('base:restaurar no hace nada si el nombre de la base no coincide', function () {
    // El archivo existe pero no es una copia: pg_restore --list lo rechaza antes de preguntar
    ($this->archivo)('diaria-2026-12-01.dump', 10);
    $this->artisan('base:restaurar', ['archivo' => 'diaria-2026-12-01.dump'])->assertFailed();

    // Con un archivo válido (sin pg_restore no se puede): se prueba la pregunta con un doble del servicio
    $doble = new class extends CopiaDeLaBase
    {
        public array $llamadas = [];

        public function archivo(string $archivo): string
        {
            return $archivo;
        }

        public function copiaAntesDeRestaurar(string $base, ?Carbon $ahora = null): string
        {
            $this->llamadas[] = 'copia';

            return 'antes.dump';
        }

        public function restaurar(string $archivo, string $base): void
        {
            $this->llamadas[] = 'restaurar';
        }
    };
    $this->app->instance(CopiaDeLaBase::class, $doble);
    config(['database.connections.pgsql.database' => 'analisis']);

    $this->artisan('base:restaurar', ['archivo' => 'x.dump'])
        ->expectsQuestion('Para seguir, escribe el nombre de la base', 'otra')
        ->expectsOutputToContain('no se restauró nada')->assertFailed();
    expect($doble->llamadas)->toBe([]);

    // Con el nombre correcto: primero la copia de lo que hay y después restaurar
    $this->artisan('base:restaurar', ['archivo' => 'x.dump'])
        ->expectsQuestion('Para seguir, escribe el nombre de la base', 'analisis')
        ->assertSuccessful();
    expect($doble->llamadas)->toBe(['copia', 'restaurar']);
});

it('panel: fecha y tamaño de la última copia, y aviso en ámbar si tiene más de 2 días', function () {
    $this->travelTo(Carbon::parse('2026-12-05 18:00', 'UTC'));
    $admin = User::factory()->admin()->create();
    ($this->archivo)('diaria-2026-12-04.dump', 5_200_000, '2026-12-04 12:30 UTC');

    $this->actingAs($admin)->get('/admin')->assertOk()
        ->assertSee('Última copia de la base')->assertSee('04/12/2026 06:30')->assertSee('5.2 MB')
        ->assertDontSee('tiene más de 2 días');

    $this->travelTo(Carbon::parse('2026-12-07 18:00', 'UTC'));
    $this->actingAs($admin)->get('/admin')->assertOk()
        ->assertSeeHtml('text-ambar')->assertSee('La última copia tiene más de 2 días.');

    File::cleanDirectory($this->carpeta);
    $this->actingAs($admin)->get('/admin')->assertSee('Todavía no hay ninguna copia buena.');
});

it('la clave de la base nunca va en la línea de comandos ni en el código', function () {
    $codigo = file_get_contents(app_path('Services/Operacion/CopiaDeLaBase.php'));

    expect($codigo)->toContain("'PGPASSWORD' =>")->not->toMatch('/--password|-W\b|postgres(ql)?:\/\//');
});
