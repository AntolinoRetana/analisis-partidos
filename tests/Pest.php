<?php

use App\Futbol\Pronostico\VersionDelModelo;
use App\Models\Bet;
use App\Models\BetSelection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

// Los exámenes solo corren con el modelo congelado (versión 2.6, con el árbitro en las tarjetas). Para probar el
// motor del examen con datos de prueba, el modelo actual pasa por congelado, con el árbitro encendido como en la 2.6.
function congelarModeloParaPruebas(): void
{
    config(['modelo.arbitro_en_tarjetas' => true]);
    config(['examenes.congelado.version' => VersionDelModelo::version(),
        'examenes.congelado.huella' => VersionDelModelo::huella()]);
}

// Una selección de prueba como su propia pata, con su cuota y su resultado (como dejó la migración las de antes)
function pataDePrueba(Bet $apuesta, array $seleccion): BetSelection
{
    $pata = $apuesta->legs()->create([
        'fixture_id' => $seleccion['fixture_id'] ?? null,
        'odd' => $seleccion['odd'] ?? 1.5,
        'outcome' => $seleccion['outcome'] ?? null,
        'manual' => $seleccion['manual'] ?? false,
    ]);

    return $pata->conditions()->create($seleccion + ['bet_id' => $apuesta->id]);
}
