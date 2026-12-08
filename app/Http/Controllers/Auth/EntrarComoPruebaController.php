<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

// Modo prueba: "Entrar como Usuario 1 / 2" (POST con CSRF). Solo puede iniciar sesión como uno de los dos usuarios de
// prueba (columna users.prueba), nunca como otro: del navegador solo se usa el número de la ruta (1 o 2).
class EntrarComoPruebaController extends Controller
{
    public function __invoke(Request $request, int $numero): RedirectResponse
    {
        abort_unless(config('prueba.activo') && isset(config('prueba.usuarios')[$numero]), 404);

        $usuario = User::where('prueba', $numero)->first();
        // Si no existe (falta correr prueba:usuarios) o alguien lo hizo administrador, no se entra
        abort_unless($usuario && ! $usuario->esAdmin(), 404);

        Auth::login($usuario);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }
}
