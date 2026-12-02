<?php

use Illuminate\Support\Facades\Http;

it('muestra el plan sin los datos personales de la cuenta', function () {
    Http::preventStrayRequests();
    config(['services.api_football.key' => 'clave-de-prueba']);
    Http::fake(['*' => Http::response(['errors' => [], 'response' => [
        'account' => ['email' => 'privado@example.com'],
        'subscription' => ['plan' => 'Free', 'active' => true, 'end' => '2027-01-01'],
        'requests' => ['current' => 1, 'limit_day' => 100],
    ]])]);

    $this->artisan('api:estado')
        ->expectsOutputToContain('Free')
        ->doesntExpectOutputToContain('privado@example.com')
        ->assertSuccessful();
});
