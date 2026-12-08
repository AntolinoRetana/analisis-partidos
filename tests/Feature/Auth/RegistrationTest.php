<?php

use App\Models\User;

// El registro está cerrado: las cuentas las crea el administrador
test('/register da 404 y no crea cuentas', function () {
    $this->get('/register')->assertNotFound();

    $this->post('/register', [
        'name' => 'Prueba',
        'email' => 'prueba@example.com',
        'password' => 'clave-segura-123',
        'password_confirmation' => 'clave-segura-123',
    ])->assertNotFound();

    $this->assertGuest();
    expect(User::count())->toBe(0);
});

test('la portada y el login no enlazan al registro', function () {
    $this->get('/login')->assertOk()->assertDontSee('/register');
});
