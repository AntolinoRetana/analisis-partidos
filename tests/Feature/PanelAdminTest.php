<?php

use App\Models\User;
use App\Services\ApiFootball\ContadorDeConsultas;

it('muestra al admin las consultas de hoy', function () {
    $this->travelTo('2026-12-02 15:00:00');
    config(['services.api_football.daily_limit' => 100]);
    app(ContadorDeConsultas::class)->reservar('football');
    app(ContadorDeConsultas::class)->reservar('football');

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin')
        ->assertOk()
        ->assertSee('2 de 100')
        ->assertSee('Quedan 98')
        // football-data.org lleva su propia cuenta
        ->assertSee('Consultas a football-data.org hoy')
        ->assertSee('18:00');
});

it('solo muestra el enlace de administración al admin', function () {
    $this->actingAs(User::factory()->create())->get('/dashboard')->assertDontSee(route('admin.index'));
    $this->actingAs(User::factory()->admin()->create())->get('/dashboard')->assertSee(route('admin.index'));
});
