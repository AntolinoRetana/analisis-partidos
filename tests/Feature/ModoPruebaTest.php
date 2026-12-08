<?php

use App\Models\Bet;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

// Modo prueba (temporal): botones "Entrar como Usuario 1 / 2" en el login, sin contraseña
$encender = fn () => config(['prueba.activo' => true]);
$entrar = fn ($t, $numero, array $datos = []) => $t->post("/entrar-prueba/{$numero}", $datos);

beforeEach(function () {
    $this->artisan('prueba:usuarios')->assertSuccessful();
    $this->uno = User::where('prueba', 1)->sole();
    $this->dos = User::where('prueba', 2)->sole();
});

it('prueba:usuarios crea Usuario 1 y Usuario 2 como usuarios normales y verificados, sin mostrar contraseña', function () {
    expect([$this->uno->name, $this->uno->email, $this->uno->role])->toBe(['Usuario 1', 'prueba1@prueba.local', 'usuario'])
        ->and([$this->dos->name, $this->dos->email, $this->dos->role])->toBe(['Usuario 2', 'prueba2@prueba.local', 'usuario'])
        ->and($this->uno->hasVerifiedEmail())->toBeTrue()
        ->and($this->uno->password)->not->toBe($this->dos->password);

    // Correrlo otra vez no duplica ni cambia la contraseña
    $clave = $this->uno->password;
    $this->artisan('prueba:usuarios')->doesntExpectOutputToContain($clave)->assertSuccessful();
    expect(User::whereNotNull('prueba')->count())->toBe(2)->and($this->uno->fresh()->password)->toBe($clave);
});

it('con MODO_PRUEBA=false no hay botones y las rutas dan 404', function () use ($entrar) {
    $this->get('/login')->assertOk()->assertDontSee('Entrar como Usuario 1')->assertDontSee('data-modo-prueba', false);

    $entrar($this, 1)->assertNotFound();
    $entrar($this, 2)->assertNotFound();
    $this->get('/entrar-prueba/1')->assertNotFound();
    $this->assertGuest();
});

it('con MODO_PRUEBA=true salen los dos botones (POST con CSRF) y el login normal sigue ahí', function () use ($encender) {
    $encender();

    $html = $this->get('/login')->assertOk()->assertSee('Entrar como Usuario 1')->assertSee('Entrar como Usuario 2')->getContent();
    expect($html)->toContain('action="'.route('prueba.entrar', 1).'"')->toContain('action="'.route('prueba.entrar', 2).'"')
        ->toContain('name="_token"')->toContain('action="'.route('login').'"')->toContain('name="password"')
        // Ningún enlace GET para entrar
        ->not->toContain('href="'.route('prueba.entrar', 1).'"');
    // Un GET nunca inicia sesión
    $this->get('/entrar-prueba/1')->assertNotFound();
    $this->assertGuest();
});

it('cada botón entra como su usuario de prueba', function () use ($encender, $entrar) {
    $encender();

    $entrar($this, 1)->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($this->uno);
    $this->get('/dashboard')->assertOk();

    auth()->logout();
    $entrar($this, 2)->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($this->dos);
});

it('no se puede entrar como otro usuario mandando datos falsos', function () use ($encender, $entrar) {
    $encender();
    $admin = User::factory()->create();
    $admin->forceFill(['role' => User::ADMIN])->save();
    $normal = User::factory()->create();

    // Otro número, el id de otra cuenta en la ruta o datos extra en el formulario
    foreach ([3, 0, $admin->id, $normal->id, 'admin'] as $numero) {
        $entrar($this, $numero)->assertNotFound();
        $this->assertGuest();
    }
    $entrar($this, 1, ['id' => $admin->id, 'user_id' => $admin->id, 'email' => $admin->email, 'prueba' => null])
        ->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($this->uno);

    // Si una cuenta de prueba se volviera administrador, el botón ya no entra con ella
    auth()->logout();
    $this->dos->forceFill(['role' => User::ADMIN])->save();
    $entrar($this, 2)->assertNotFound();
    $this->assertGuest();
});

it('los usuarios de prueba reciben 403 en administración', function () use ($encender, $entrar) {
    $encender();
    $entrar($this, 1);

    $this->get('/admin')->assertForbidden();
    $this->get('/admin/equipos')->assertForbidden();
    $this->get('/admin/partidos/nuevo')->assertForbidden();
});

it('tiene límite de intentos (10 por minuto)', function () use ($encender, $entrar) {
    // Los intentos cuentan aunque el modo esté apagado (404)
    foreach (range(1, 10) as $i) {
        $entrar($this, 1)->assertNotFound();
    }
    $encender();
    $entrar($this, 1)->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('/register da 404', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'clave-segura-123', 'password_confirmation' => 'clave-segura-123'])
        ->assertNotFound();
});

it('prueba:quitar muestra cuántos registros borra, pide confirmación y solo borra lo de prueba', function () {
    $otro = User::factory()->create();
    foreach ([$this->uno, $this->uno, $this->dos, $otro] as $u) {
        Bet::create(['user_id' => $u->id, 'mode' => 'practica', 'units' => 1, 'unit_value' => 5, 'stake' => 5, 'odd' => 2, 'placed_at' => now()]);
        DB::table('sessions')->insert(['id' => uniqid(), 'user_id' => $u->id, 'payload' => '', 'last_activity' => time()]);
    }

    // Si dice que no, no borra nada
    $this->artisan('prueba:quitar')->expectsOutputToContain('Total:')->expectsConfirmation('¿Borrar todo esto?', 'no')
        ->expectsOutput('No se borró nada.')->assertSuccessful();
    expect(User::count())->toBe(3);

    $this->artisan('prueba:quitar')
        ->expectsTable(['Qué', 'Registros'], [['Usuarios de prueba', 2], ['Apuestas', 3], ['Patas de apuestas', 0],
            ['Condiciones (selecciones)', 0], ['Ajustes de apuestas', 0], ['Sesiones abiertas', 3]])
        ->expectsConfirmation('¿Borrar todo esto?', 'yes')->assertSuccessful();

    expect(User::pluck('id')->all())->toBe([$otro->id])
        ->and(Bet::pluck('user_id')->all())->toBe([$otro->id])
        ->and(DB::table('sessions')->pluck('user_id')->all())->toBe([$otro->id]);
});

it('ninguna contraseña escrita en el código del modo prueba', function () {
    foreach (['config/prueba.php', 'app/Console/Commands/PruebaUsuarios.php', 'app/Http/Controllers/Auth/EntrarComoPruebaController.php'] as $archivo) {
        expect(File::get(base_path($archivo)))->not->toMatch("/password'?\s*=>\s*'/");
    }
});
