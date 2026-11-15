<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class UsuarioPruebaSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::updateOrCreate(
            ['email' => 'prueba@bytsolution.com'],
            [
                'name' => 'Usuario de prueba',
                'password' => 'prueba2026',
                'rol' => 'cliente',
                'activo' => true,
                'sin_limites' => true,
                'debe_cambiar_password' => false,
            ],
        );

        if ($user->roles()->where('name', 'cliente')->doesntExist() && \Spatie\Permission\Models\Role::where('name', 'cliente')->exists()) {
            $user->assignRole('cliente');
        }
    }
};
