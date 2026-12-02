<?php

use App\Models\User;

it('crea cuentas nuevas con rol usuario', function () {
    $this->post('/register', [
        'name' => 'Prueba',
        'email' => 'prueba@example.com',
        'password' => 'clave-segura-123',
        'password_confirmation' => 'clave-segura-123',
        'role' => 'admin',
    ]);

    expect(User::sole()->role)->toBe('usuario');
});

it('bloquea la zona de administración a un usuario normal', function () {
    $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
});

it('deja entrar al administrador', function () {
    $this->actingAs(User::factory()->admin()->create())->get('/admin')->assertOk();
});

it('crea un administrador desde la consola', function () {
    $this->artisan('admin:crear', ['email' => 'jefe@example.com'])
        ->expectsQuestion('Nombre', 'Jefe')
        ->expectsQuestion('Contraseña (no se ve al escribir)', 'clave-segura-123')
        ->assertSuccessful();

    expect(User::sole()->esAdmin())->toBeTrue()
        ->and(User::sole()->hasVerifiedEmail())->toBeTrue();
});

it('no promueve una cuenta sin correo verificado', function () {
    $user = User::factory()->unverified()->create();

    $this->artisan('admin:crear', ['email' => $user->email])->assertFailed();

    expect($user->fresh()->esAdmin())->toBeFalse();
});
