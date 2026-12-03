<?php

use App\Services\ApiFootball\ClienteApiFootball;
use App\Services\ApiFootball\ContadorDeConsultas;
use App\Services\ApiFootball\ErrorDeApiFootball;
use App\Services\ApiFootball\LimiteDeConsultasAlcanzado;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    // Nunca llamar a la API real ni usar la clave real
    Http::preventStrayRequests();
    config(['services.api_football.key' => 'clave-de-prueba', 'services.api_football.daily_limit' => 3]);
});

function pedir(): array
{
    return app(ClienteApiFootball::class)->get('/status');
}

function usadas(): int
{
    return app(ContadorDeConsultas::class)->usadas('football');
}

it('manda la clave en el encabezado y cuenta la consulta', function () {
    Http::fake(['*' => Http::response(['errors' => [], 'response' => []])]);

    pedir();

    Http::assertSent(fn ($r) => $r->url() === 'https://v3.football.api-sports.io/status'
        && $r->hasHeader('x-apisports-key', 'clave-de-prueba'));
    expect(usadas())->toBe(1);
});

it('bloquea al llegar al límite sin llamar a la API', function () {
    Http::fake(['*' => Http::response(['errors' => []])]);

    pedir();
    pedir();
    pedir();

    expect(fn () => pedir())->toThrow(LimiteDeConsultasAlcanzado::class);
    Http::assertSentCount(3);
    expect(usadas())->toBe(3);
});

it('reinicia la cuenta a las 00:00 UTC', function () {
    Http::fake(['*' => Http::response(['errors' => []])]);
    $this->travelTo('2026-12-02 23:59:00');
    pedir();
    pedir();
    pedir();

    $this->travelTo('2026-12-03 00:00:00');
    pedir();

    expect(usadas())->toBe(1);
});

it('cuenta las consultas fallidas', function () {
    Http::fake(['*' => Http::response([], 500)]);

    expect(fn () => pedir())->toThrow(ErrorDeApiFootball::class);
    expect(usadas())->toBe(1);
});

it('avisa cuando la respuesta trae errores adentro', function () {
    Http::fake(['*' => Http::response(['errors' => ['token' => 'Clave inválida']])]);

    expect(fn () => pedir())->toThrow(ErrorDeApiFootball::class, 'Clave inválida');
});

it('respeta el número de consultas que informa la API', function () {
    Http::fake(['*' => Http::response(['errors' => []], 200, [
        'x-ratelimit-requests-limit' => '100',
        'x-ratelimit-requests-remaining' => '98',
    ])]);

    pedir();

    expect(usadas())->toBe(2);
});

it('no gasta nada si falta la clave', function () {
    config(['services.api_football.key' => '']);

    expect(fn () => pedir())->toThrow(ErrorDeApiFootball::class);
    expect(usadas())->toBe(0);
});

it('espera cuando se llena el límite por minuto en vez de fallar', function () {
    config(['services.api_football.per_minute' => 2]);
    Sleep::fake();
    Http::fake(['*' => Http::response(['errors' => [], 'response' => []])]);

    pedir();
    pedir();
    // La tercera del minuto espera a que se libere un turno
    Sleep::whenFakingSleep(fn () => $this->travel(61)->seconds());
    pedir();

    Http::assertSentCount(3);
    Sleep::assertSleptTimes(1);
});

it('cuenta el límite en los últimos 60 segundos, no por minuto fijo', function () {
    config(['services.api_football.per_minute' => 2, 'services.api_football.daily_limit' => 10]);
    Sleep::fake();
    Http::fake(['*' => Http::response(['errors' => [], 'response' => []])]);

    pedir();
    $this->travel(50)->seconds();
    pedir();
    // Segundo 61: la primera ya salió de la ventana, queda un turno
    $this->travel(11)->seconds();
    pedir();
    Sleep::assertSleptTimes(0);

    // La del segundo 50 y la del 61 siguen dentro: la cuarta espera
    Sleep::whenFakingSleep(fn ($espera) => $this->travel(60)->seconds());
    pedir();

    Http::assertSentCount(4);
    Sleep::assertSleptTimes(1);
});
