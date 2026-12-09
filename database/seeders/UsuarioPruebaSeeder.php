<?php

namespace Database\Seeders;

use App\Models\Cuenta;
use App\Models\Plan;
use App\Models\User;
use App\Services\SuscripcionService;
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
 * También le crea una cuenta del sistema de facturación con un plan vigente
 * (por defecto Intermedio mensual; otro con USUARIO_PRUEBA_PLAN=<slug>), sin
 * pasar por el pago, para probar /app sin llaves de Culqi.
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

        if (! $email || ! $password || strlen($password) < 8) {
            throw new RuntimeException('Define USUARIO_PRUEBA_EMAIL y USUARIO_PRUEBA_PASSWORD (mínimo 8 caracteres) en el .env local.');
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

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        $this->cuentaDeFacturacion($user);

        $this->command?->info("Usuario de prueba listo: {$email} (contraseña en USUARIO_PRUEBA_PASSWORD del .env).");
    }

    private function cuentaDeFacturacion(User $user): void
    {
        $cuenta = $user->cuenta();

        if (! $cuenta) {
            // Datos ficticios: solo identifican la cuenta de prueba.
            $cuenta = Cuenta::create([
                'owner_user_id' => $user->id,
                'nombre' => 'Empresa de prueba',
                'fact_tipo_doc' => '1',
                'fact_num_doc' => '00000000',
                'fact_nombre' => 'Usuario de prueba',
                'estado' => 'pendiente_pago',
            ]);
            $cuenta->usuarios()->attach($user->id, ['rol' => 'dueno']);
        }

        if ($cuenta->suscripcionVigente()) {
            $this->command?->info('La cuenta de prueba ya tiene un plan vigente.');

            return;
        }

        $slug = env('USUARIO_PRUEBA_PLAN', 'fact-intermedio-mensual');

        if (! Plan::facturacion()->where('slug', $slug)->exists()) {
            $this->call(PlanFacturacionSeeder::class);
        }

        $plan = Plan::facturacion()->where('slug', $slug)->first();

        if (! $plan) {
            throw new RuntimeException("No existe el plan de facturación '{$slug}'.");
        }

        app(SuscripcionService::class)->activar($user->id, $plan->id, null, $cuenta->id);
        $this->command?->info("Cuenta de prueba con plan {$plan->nombre} ({$plan->periodicidad}) vigente.");
    }
}
