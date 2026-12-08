<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

// Crea (o deja listos) los 2 usuarios del modo prueba: usuarios normales, con correo verificado y una contraseña
// aleatoria larga que no se muestra ni se guarda en ningún lado (entran con el botón del login).
class PruebaUsuarios extends Command
{
    protected $signature = 'prueba:usuarios';

    protected $description = 'Crea los 2 usuarios del modo prueba (Usuario 1 y Usuario 2), sin permisos de administrador';

    public function handle(): int
    {
        foreach (config('prueba.usuarios') as $numero => $datos) {
            $usuario = User::where('prueba', $numero)->first();
            $otro = User::where('email', $datos['correo'])->where(fn ($q) => $q->whereNull('prueba')->orWhere('prueba', '!=', $numero))->first();

            if ($otro) {
                $this->error("{$datos['correo']} ya es de otra cuenta: no se toca. Usuario {$numero} no se creó.");

                continue;
            }

            $nuevo = ! $usuario;
            $usuario ??= new User;
            $usuario->forceFill([
                'name' => $datos['nombre'],
                'email' => $datos['correo'],
                'role' => User::USUARIO,
                'email_verified_at' => $usuario->email_verified_at ?? now(),
                'prueba' => $numero,
            ]);
            // Contraseña solo al crearla: nadie la necesita y no se muestra
            if ($nuevo) {
                $usuario->password = Str::password(48);
            }
            $usuario->save();

            $this->info("{$datos['nombre']} ({$datos['correo']}): ".($nuevo ? 'creado' : 'ya existía, revisado').' · usuario normal.');
        }

        if (! config('prueba.activo')) {
            $this->warn('MODO_PRUEBA está apagado: los botones del login no salen hasta poner MODO_PRUEBA=true en .env.');
        }

        return self::SUCCESS;
    }
}
