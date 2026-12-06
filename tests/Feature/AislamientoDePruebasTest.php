<?php

use App\Services\Operacion\CopiaDeLaBase;
use App\Services\Operacion\EjecutorDeTareas;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

// Las pruebas nunca usan las claves reales ni salen a internet (phpunit.xml y tests/TestCase.php)

it('las claves de Telegram, football-data.org y API-Football están vacías en las pruebas', function () {
    expect(config('services.telegram.token'))->toBeEmpty()
        ->and(config('services.telegram.chat_id'))->toBeEmpty()
        ->and(config('services.telegram.canal_id'))->toBeEmpty()
        ->and(config('services.football_data_org.key'))->toBeEmpty()
        ->and(config('services.api_football.key'))->toBeEmpty();
});

it('una llamada a internet sin Http::fake no sale: falla', function () {
    expect(fn () => Http::get('https://api.telegram.org/'))->toThrow(StrayRequestException::class);
});

it('ponerse-al-dia con tareas que fallan y la copia vieja no hace ninguna llamada HTTP', function () {
    Http::fake();
    config(['tareas.lista' => [
        'datos:actualizar' => ['cada' => 'hora', 'depende' => []],
        'csv:proximos' => ['cada' => 'hora', 'depende' => []],
    ]]);
    app()->instance(EjecutorDeTareas::class, new class extends EjecutorDeTareas
    {
        public function ejecutar(string $tarea): array
        {
            return [false, 'No se pudo conectar con football-data.org'];
        }
    });
    $copia = Mockery::mock(CopiaDeLaBase::class);
    $copia->shouldReceive('ultima')->andReturn(['archivo' => 'diaria-2026-12-01.dump', 'bytes' => 5_000_000, 'fecha' => now()->subDays(5)]);
    app()->instance(CopiaDeLaBase::class, $copia);

    $this->artisan('ponerse-al-dia')->assertSuccessful();

    Http::assertNothingSent();
    expect(DB::table('avisos_telegram')->count())->toBe(0);
});
