<?php

namespace Database\Seeders;

use App\Models\Cuenta;
use App\Models\Plan;
use App\Models\User;
use App\Services\Facturacion\CertificadoService;
use App\Services\Facturacion\EmpresaService;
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
 * Y una empresa en ambiente beta lista para emitir: RUC ficticio
 * (USUARIO_PRUEBA_RUC, por defecto 20000000001), usuario SOL público de
 * SUNAT para beta (MODDATOS) y un certificado autofirmado generado aquí.
 * Los comprobantes van a los servidores de prueba de SUNAT, sin validez.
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

        $cuenta = $this->cuentaDeFacturacion($user);
        $this->empresaBeta($cuenta);

        $this->command?->info("Usuario de prueba listo: {$email} (contraseña en USUARIO_PRUEBA_PASSWORD del .env).");
    }

    private function cuentaDeFacturacion(User $user): Cuenta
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

            return $cuenta;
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

        return $cuenta;
    }

    private function empresaBeta(Cuenta $cuenta): void
    {
        $ruc = (string) env('USUARIO_PRUEBA_RUC', '20000000001');

        if (! EmpresaService::rucValido($ruc)) {
            throw new RuntimeException("USUARIO_PRUEBA_RUC '{$ruc}' no es un RUC válido.");
        }

        $empresa = $cuenta->empresas()->where('ruc', $ruc)->first();

        if (! $empresa) {
            $empresas = app(EmpresaService::class);

            $motivo = $empresas->motivoNoPuedeCrear($cuenta)
                ?? (EmpresaService::rucRegistrado($ruc) ? "El RUC {$ruc} ya está registrado en otra cuenta; usa otro en USUARIO_PRUEBA_RUC." : null);

            if ($motivo) {
                $this->command?->warn("No se creó la empresa de prueba: {$motivo}");

                return;
            }

            $empresa = $empresas->crear($cuenta, ['ruc' => $ruc, 'razon_social' => 'EMPRESA DE PRUEBA BETA S.A.C.']);
        }

        if ($empresa->produccion) {
            $this->command?->info('La empresa de prueba ya está en producción; no se modifica.');

            return;
        }

        // Domicilio ficticio, solo para que el comprobante tenga los datos obligatorios.
        if (! $empresa->tieneDomicilio()) {
            $empresa->update([
                'nombre_comercial' => 'PRUEBA BETA',
                'direccion' => 'AV. DE PRUEBA 123',
                'ubigeo' => '080101',
                'departamento' => 'CUSCO',
                'provincia' => 'CUSCO',
                'distrito' => 'CUSCO',
            ]);
        }

        if (blank($empresa->sol_usuario)) {
            $empresa->usarSolDePrueba();
        }

        if (blank($empresa->certificado_path)) {
            $empresa->update(app(CertificadoService::class)->generarPrueba($empresa));
        }

        $empresa->refresh();
        $this->command?->info("Empresa de prueba {$empresa->ruc} en beta: ".($empresa->listaParaEmitir() ? 'lista para emitir.' : 'falta completar su configuración.'));
    }
}
