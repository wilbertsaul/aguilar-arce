<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolPermisoSeeder extends Seeder
{
    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $permisos = [
            'ver dashboard',
            'gestionar usuarios',
            'gestionar planes',
            'gestionar clientes',
            'ver consumo jsonpe',
            'gestionar articulos',
            'gestionar servicios',
            'gestionar testimonios',
        ];

        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }

        $admin = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin->syncPermissions($permisos);

        $operador = Role::firstOrCreate(['name' => 'operador', 'guard_name' => 'web']);
        $operador->syncPermissions(['ver dashboard', 'gestionar clientes', 'ver consumo jsonpe']);

        $cliente = Role::firstOrCreate(['name' => 'cliente', 'guard_name' => 'web']);
        // clientes no acceden al panel admin
    }
}
