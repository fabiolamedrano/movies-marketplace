<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Crea un administrador desde la terminal. Es la ÚNICA forma de obtener el rol admin:
 * la API nunca lo permite (el campo 'role' no es fillable ni se valida en el registro).
 *
 * Uso:  php artisan marketplace:create-admin admin@marketplace.test Admin123!
 */
class CreateAdmin extends Command
{
    protected $signature = 'marketplace:create-admin
                            {email=admin@marketplace.test : Correo del administrador}
                            {password=Admin123! : Contraseña (mínimo 8 caracteres), solo si el usuario es nuevo}
                            {--name=Administrador : Nombre, solo si el usuario es nuevo}';

    protected $description = 'Crea un usuario administrador (o convierte en admin a un usuario existente)';

    public function handle(): int
    {
        $email = $this->argument('email');
        $user = User::where('email', $email)->first();

        // Si el usuario ya existe solo se le sube el rol: no se le cambia la contraseña
        if ($user) {
            $user->forceFill(['role' => UserRole::Admin, 'suspended_at' => null])->save();
            $this->info("El usuario {$email} ahora es administrador (su contraseña no se modificó).");

            return self::SUCCESS;
        }

        $password = $this->argument('password');

        if (strlen($password) < 8) {
            $this->error('La contraseña debe tener al menos 8 caracteres.');

            return self::FAILURE;
        }

        // El cast 'hashed' del modelo cifra la contraseña automáticamente
        $user = new User([
            'name'     => $this->option('name'),
            'email'    => $email,
            'password' => $password,
        ]);
        $user->forceFill(['role' => UserRole::Admin])->save();

        $this->info("Administrador creado: {$email}");

        return self::SUCCESS;
    }
}
