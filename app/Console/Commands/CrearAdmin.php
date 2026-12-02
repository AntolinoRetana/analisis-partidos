<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CrearAdmin extends Command
{
    protected $signature = 'admin:crear {email : Correo de la cuenta}';

    protected $description = 'Crea un administrador o convierte una cuenta existente';

    public function handle(): int
    {
        $email = strtolower(trim($this->argument('email')));
        $user = User::where('email', $email)->first();

        if ($user) {
            // Solo se promueve una cuenta que ya demostró ser dueña del correo
            if (! $user->hasVerifiedEmail()) {
                $this->error('Esa cuenta todavía no verificó su correo.');

                return self::FAILURE;
            }
        } else {
            $datos = [
                'name' => $this->ask('Nombre'),
                'email' => $email,
                'password' => $this->secret('Contraseña (no se ve al escribir)'),
            ];

            $validacion = Validator::make($datos, [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255'],
                'password' => ['required', Password::defaults()],
            ]);

            if ($validacion->fails()) {
                foreach ($validacion->errors()->all() as $error) {
                    $this->error($error);
                }

                return self::FAILURE;
            }

            $user = User::create($datos);
            $user->markEmailAsVerified();
        }

        // El rol no se puede asignar desde formularios
        $user->forceFill(['role' => User::ADMIN])->save();

        $this->info("Listo: {$user->email} es administrador.");

        return self::SUCCESS;
    }
}
