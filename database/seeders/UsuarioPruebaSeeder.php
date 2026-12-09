<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;
use Spatie\Permission\Models\Role;

/**
 * Usuario de prueba SIN LÍMITES para desarrollo local.
 *
 * Nunca se ejecuta en producción: la cuenta no consume créditos del cliente
 * y podría gastar créditos de json.pe sin tope. Las credenciales se leen del
 * .env local (USUARIO_PRUEBA_EMAIL / USUARIO_PRUEBA_PASSWORD), no del código.
 *
 *   php artisan db:seed --class=UsuarioPruebaSeeder
 */
class UsuarioPruebaSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('UsuarioPruebaSeeder no se ejecuta en producción.');
        }

        $email = env('USUARIO_PRUEBA_EMAIL');
        $password = env('USUARIO_PRUEBA_PASSWORD');

        if (! $email || ! $password || strlen($password) < 12) {
            throw new RuntimeException('Define USUARIO_PRUEBA_EMAIL y USUARIO_PRUEBA_PASSWORD (mínimo 12 caracteres) en el .env local.');
        }

        $user = User::updateOrCreate(
            ['email' => $email],
            [
                'name' => 'Usuario de prueba',
                'password' => $password,
                'rol' => 'cliente',
                'activo' => true,
                'sin_limites' => true,
                'debe_cambiar_password' => false,
            ],
        );

        if ($user->roles()->where('name', 'cliente')->doesntExist() && Role::where('name', 'cliente')->exists()) {
            $user->assignRole('cliente');
        }

        $this->command?->info("Usuario de prueba listo: {$email} (contraseña en USUARIO_PRUEBA_PASSWORD del .env).");
    }
}
