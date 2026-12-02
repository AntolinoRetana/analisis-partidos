<?php

use App\Models\User;

it('manda al login a quien no ha iniciado sesión', function () {
    $this->get('/dashboard')->assertRedirect('/login');
});

it('pide verificar el correo antes de entrar al panel', function () {
    $this->actingAs(User::factory()->unverified()->create())
        ->get('/dashboard')
        ->assertRedirect('/verify-email');
});
