<?php

use App\Models\User;
use Illuminate\Support\Facades\File;

// Candado de toda la página (HTTP Basic Auth): ACCESO_USUARIO y ACCESO_CLAVE. En phpunit.xml va apagado
// (ACCESO_ACTIVO=false) para las demás pruebas; aquí se enciende.
$conClave = fn () => config(['acceso.activo' => true, 'acceso.usuario' => 'visita', 'acceso.clave' => 'clave-de-prueba']);
$basic = fn (string $usuario, string $clave) => ['Authorization' => 'Basic '.base64_encode("{$usuario}:{$clave}")];

it('sin credenciales responde 401 y pide Basic Auth en todas las páginas, también /up', function () use ($conClave) {
    $conClave();

    foreach (['/', '/login', '/register', '/dashboard', '/historial', '/up'] as $ruta) {
        $this->get($ruta)->assertStatus(401)->assertHeader('WWW-Authenticate', 'Basic realm="Analisis de partidos", charset="UTF-8"');
    }
    // Tampoco se puede entrar por POST (por ejemplo, el login)
    $this->post('/login', ['email' => 'x@example.com', 'password' => 'x'])->assertStatus(401);
});

it('con usuario o clave equivocados responde 401', function () use ($conClave, $basic) {
    $conClave();

    $this->get('/login', $basic('visita', 'otra'))->assertStatus(401);
    $this->get('/login', $basic('otro', 'clave-de-prueba'))->assertStatus(401);
    $this->get('/login', $basic('', ''))->assertStatus(401);
    $this->get('/login', $basic('visita', 'clave-de-prueba '))->assertStatus(401);
});

it('con las credenciales buenas entra, y el login de la página se sigue pidiendo aparte', function () use ($conClave, $basic) {
    $conClave();

    $this->get('/login', $basic('visita', 'clave-de-prueba'))->assertOk();
    $this->get('/up', $basic('visita', 'clave-de-prueba'))->assertOk();
    $this->get('/dashboard', $basic('visita', 'clave-de-prueba'))->assertRedirect('/login');
    $this->actingAs(User::factory()->create())->get('/dashboard', $basic('visita', 'clave-de-prueba'))->assertOk();
});

it('con las variables vacías no entra nadie (ni con usuario y clave vacíos)', function () use ($basic) {
    foreach ([['', ''], ['visita', ''], ['', 'clave-de-prueba']] as [$usuario, $clave]) {
        config(['acceso.activo' => true, 'acceso.usuario' => $usuario, 'acceso.clave' => $clave]);

        $this->get('/login')->assertStatus(401);
        $this->get('/login', $basic($usuario, $clave))->assertStatus(401);
        $this->get('/login', $basic('visita', 'clave-de-prueba'))->assertStatus(401);
    }
});

it('encendido por defecto: sin ACCESO_ACTIVO en el .env, el candado está puesto', function () {
    // phpunit.xml lo apaga a propósito para las demás pruebas; fuera de ellas vale true
    expect(File::get(base_path('config/acceso.php')))->toContain("env('ACCESO_ACTIVO', true)");
});

it('con ACCESO_ACTIVO=false se quita el candado (para volver a la laptop sin internet)', function () {
    config(['acceso.activo' => false, 'acceso.usuario' => '', 'acceso.clave' => '']);

    $this->get('/login')->assertOk();
    $this->get('/dashboard')->assertRedirect('/login');
});

it('detrás de Tailscale Funnel (nginx en la red interna) los enlaces y estilos salen con https y el dominio público', function () use ($conClave, $basic) {
    $conClave();
    $tailscale = ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'laptop.ejemplo.ts.net', 'X-Forwarded-For' => '203.0.113.7'];

    $html = $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.1', 'HTTP_HOST' => 'laptop.ejemplo.ts.net'])
        ->get('/login', [...$basic('visita', 'clave-de-prueba'), ...$tailscale])->assertOk()->getContent();
    expect($html)->toContain('action="https://laptop.ejemplo.ts.net/login"')->not->toContain('http://laptop.ejemplo.ts.net');
});

it('si la visita no llega por la red interna, esos encabezados no se creen', function () use ($conClave, $basic) {
    $conClave();
    $falsos = ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'otro.ejemplo', 'X-Forwarded-For' => '203.0.113.7'];

    $html = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20', 'HTTP_HOST' => 'localhost'])
        ->get('/login', [...$basic('visita', 'clave-de-prueba'), ...$falsos])->assertOk()->getContent();
    expect($html)->toMatch('#action="http://[^"]+/login"#')->not->toContain('otro.ejemplo')->not->toContain('action="https://');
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
