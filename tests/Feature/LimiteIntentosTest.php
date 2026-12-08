<?php

use App\Models\User;

it('bloquea el login tras 5 intentos fallidos', function () {
    $user = User::factory()->create();
    $datos = ['email' => $user->email, 'password' => 'mala'];

    foreach (range(1, 5) as $i) {
        $this->post('/login', $datos);
    }

    // Ni con la contraseña correcta entra mientras dure el bloqueo
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('limita a una IP que prueba muchos correos distintos', function () {
    foreach (range(1, 20) as $i) {
        $this->post('/login', ['email' => "u$i@example.com", 'password' => 'mala']);
    }

    $this->post('/login', ['email' => 'otro@example.com', 'password' => 'mala'])
        ->assertSessionHasErrors('email');
    expect(session('errors')->first('email'))->toContain('Demasiados intentos');
});

it('limita los pedidos de recuperar contraseña', function () {
    foreach (range(1, 5) as $i) {
        $this->post('/forgot-password', ['email' => 'nadie@example.com']);
    }

    $this->post('/forgot-password', ['email' => 'nadie@example.com']);
    expect(session('errors')->first('email'))->toContain('Demasiados intentos');
});
