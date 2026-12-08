<?php

use App\Models\User;
use Illuminate\Support\Facades\File;

// Candado de toda la página (HTTP Basic Auth) para publicarla en Railway: ACCESO_USUARIO y ACCESO_CLAVE
$conClave = fn () => config(['acceso.usuario' => 'visita', 'acceso.clave' => 'clave-de-prueba']);
$basic = fn (string $usuario, string $clave) => ['Authorization' => 'Basic '.base64_encode("{$usuario}:{$clave}")];

it('sin las variables no pide nada: la laptop y las pruebas siguen igual', function () {
    $this->get('/login')->assertOk();
    $this->get('/dashboard')->assertRedirect('/login');
});

it('con las variables, sin usuario y clave responde 401 y pide Basic Auth en todas las páginas', function () use ($conClave) {
    $conClave();

    foreach (['/', '/login', '/register', '/dashboard', '/historial'] as $ruta) {
        $this->get($ruta)->assertStatus(401)->assertHeader('WWW-Authenticate', 'Basic realm="Analisis de partidos", charset="UTF-8"');
    }
    // Tampoco se puede entrar por POST (por ejemplo, el login)
    $this->post('/login', ['email' => 'x@example.com', 'password' => 'x'])->assertStatus(401);
});

it('con usuario o clave equivocados, 401; con los correctos, sigue al login de siempre', function () use ($conClave, $basic) {
    $conClave();

    $this->get('/login', $basic('visita', 'otra'))->assertStatus(401);
    $this->get('/login', $basic('otro', 'clave-de-prueba'))->assertStatus(401);
    $this->get('/login', $basic('', ''))->assertStatus(401);

    $this->get('/login', $basic('visita', 'clave-de-prueba'))->assertOk();
    // El login de la página sigue pidiéndose aparte
    $this->get('/dashboard', $basic('visita', 'clave-de-prueba'))->assertRedirect('/login');
    $this->actingAs(User::factory()->create())->get('/dashboard', $basic('visita', 'clave-de-prueba'))->assertOk();
});

it('si falta una de las dos variables no entra nadie (cerrado, no abierto)', function () use ($basic) {
    config(['acceso.usuario' => 'visita', 'acceso.clave' => '']);
    $this->get('/login')->assertStatus(401);
    $this->get('/login', $basic('visita', ''))->assertStatus(401);

    config(['acceso.usuario' => '', 'acceso.clave' => 'clave-de-prueba']);
    $this->get('/login', $basic('', 'clave-de-prueba'))->assertStatus(401);
});

it('/up (revisión de salud del servidor) queda libre', function () use ($conClave) {
    $conClave();
    $this->get('/up')->assertOk();
});

it('los archivos de Railway: producción sin depurar, migraciones solo en web y nada privado en la imagen', function () {
    $docker = File::get(base_path('railway/Dockerfile'));
    expect($docker)->toContain('APP_ENV=production')->toContain('APP_DEBUG=false');

    $web = File::get(base_path('railway/init-app.sh'));
    expect($web)->toContain('php artisan migrate --force')->toContain('config:cache')->toContain('route:cache')->toContain('view:cache');

    $tareas = File::get(base_path('railway/run-worker-cron.sh'));
    expect($tareas)->toContain('queue:work')->toContain('schedule:work')->not->toContain('migrate');

    $fuera = array_map('trim', file(base_path('.dockerignore')));
    expect($fuera)->toContain('.env')->toContain('.env.*')->toContain('storage/app/*')->toContain('*.dump')->toContain('.git');

    // Ningún valor de clave escrito en estos archivos: solo nombres de variables
    foreach (['railway/Dockerfile', 'railway/init-app.sh', 'railway/run-worker-cron.sh', '.dockerignore', 'config/acceso.php'] as $archivo) {
        expect(File::get(base_path($archivo)))->not->toMatch('/(KEY|TOKEN|CLAVE|PASSWORD|USUARIO)\s*=\s*\S/');
    }
});
