<?php

namespace Database\Seeders;

use App\Models\Cuenta;
use App\Models\Empresa;
use App\Models\Plan;
use App\Models\User;
use App\Services\Facturacion\CertificadoService;
use App\Services\Facturacion\EmpresaService;
use App\Services\Pos\StockService;
use App\Services\SuscripcionService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Permission\Models\Role;

/**
 * Equipo de prueba para revisar los roles del punto de venta, solo en local.
 *
 * Crea una cuenta con plan Intermedio, dos empresas en beta listas para
 * emitir (MODDATOS y certificado autofirmado) y una persona por cada rol:
 * dueño, administrador y operador de cada empresa, emisor y solo lectura.
 *
 * Todos usan la contraseña de USUARIO_PRUEBA_PASSWORD del .env local; no hay
 * claves en el código. Los correos usan el dominio EQUIPO_PRUEBA_DOMINIO
 * (por defecto prueba.test, que no existe: nunca llega un correo real).
 * Se puede volver a ejecutar: actualiza lo que ya existe.
 *
 *   php artisan db:seed --class=EquipoPruebaSeeder
 */
class EquipoPruebaSeeder extends Seeder
{
    /** RUC ficticios con dígito verificador válido. */
    private const EMPRESAS = [
        'bodega' => ['ruc' => '20000000079', 'razon_social' => 'BODEGA DE PRUEBA S.A.C.', 'comercial' => 'BODEGA PRUEBA', 'pos' => 'market'],
        'hostal' => ['ruc' => '20000000087', 'razon_social' => 'HOSTAL DE PRUEBA S.A.C.', 'comercial' => 'HOSTAL PRUEBA', 'pos' => 'ninguno'],
    ];

    /** Productos del market de prueba: [código de barras, descripción, unidad, precio, costo, stock, botón rápido]. Códigos ficticios. */
    private const PRODUCTOS = [
        ['2000000000015', 'ARROZ EXTRA 1 KG', 'NIU', 4.50, 3.40, 40, false],
        ['2000000000022', 'ACEITE VEGETAL 1 L', 'NIU', 8.90, 7.10, 24, false],
        ['2000000000039', 'LECHE EVAPORADA 400 G', 'NIU', 4.20, 3.30, 48, false],
        ['2000000000046', 'GASEOSA 500 ML', 'NIU', 2.50, 1.60, 36, false],
        ['2000000000053', 'AZUCAR RUBIA 1 KG', 'NIU', 4.80, 3.90, 3, false],
        [null, 'PAN FRANCES', 'NIU', 0.30, 0.18, null, true],
        [null, 'PAPA AMARILLA', 'KGM', 3.20, 2.20, null, true],
        [null, 'TOMATE', 'KGM', 4.00, 2.80, null, true],
    ];

    /** usuario => [nombre, rol en la cuenta, empresa, rol en la empresa] */
    private const PERSONAS = [
        'dueno' => ['Dueño de prueba', 'dueno', null, null],
        'admin.bodega' => ['Administrador Bodega', 'empresa', 'bodega', 'admin'],
        'operador.bodega' => ['Operador Bodega', 'empresa', 'bodega', 'operador'],
        'admin.hostal' => ['Administrador Hostal', 'empresa', 'hostal', 'admin'],
        'operador.hostal' => ['Operador Hostal', 'empresa', 'hostal', 'operador'],
        'emisor' => ['Emisor de prueba', 'emisor', null, null],
        'lectura' => ['Lector de prueba', 'lectura', null, null],
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('EquipoPruebaSeeder no se ejecuta en producción.');
        }

        $password = (string) env('USUARIO_PRUEBA_PASSWORD');
        $dominio = (string) env('EQUIPO_PRUEBA_DOMINIO', 'prueba.test');

        if (strlen($password) < 8) {
            throw new RuntimeException('Define USUARIO_PRUEBA_PASSWORD (mínimo 8 caracteres) en el .env local.');
        }

        DB::transaction(function () use ($password, $dominio) {
            $usuarios = [];
            foreach (self::PERSONAS as $clave => [$nombre]) {
                $usuarios[$clave] = $this->usuario("{$clave}@{$dominio}", $nombre, $password);
            }

            $cuenta = $this->cuenta($usuarios['dueno']);
            $empresas = array_map(fn ($datos) => $this->empresa($cuenta, $datos), self::EMPRESAS);
            $this->productosMarket($empresas['bodega']);

            foreach (self::PERSONAS as $clave => [, $rolCuenta, $empresa, $rolEmpresa]) {
                $user = $usuarios[$clave];
                $actual = $user->cuenta();

                if ($actual && $actual->id !== $cuenta->id) {
                    throw new RuntimeException("{$user->email} ya pertenece a otra cuenta; cambia EQUIPO_PRUEBA_DOMINIO.");
                }

                $actual
                    ? $cuenta->usuarios()->updateExistingPivot($user->id, ['rol' => $rolCuenta])
                    : $cuenta->usuarios()->attach($user->id, ['rol' => $rolCuenta]);

                $user->empresasAsignadas()->sync($empresa ? [$empresas[$empresa]->id => ['rol' => $rolEmpresa]] : []);
            }
        });

        $this->command?->info("Equipo de prueba listo. Usuarios (@{$dominio}): ".implode(', ', array_keys(self::PERSONAS)).'.');
        $this->command?->info('Contraseña: la de USUARIO_PRUEBA_PASSWORD del .env.');
    }

    private function usuario(string $email, string $nombre, string $password): User
    {
        $user = User::updateOrCreate(['email' => $email], [
            'name' => $nombre, 'password' => $password, 'rol' => 'cliente', 'activo' => true,
            'sin_limites' => false, 'debe_cambiar_password' => false,
        ]);

        if (Role::where('name', 'cliente')->where('guard_name', 'web')->exists() && ! $user->hasRole('cliente')) {
            $user->assignRole('cliente');
        }
        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        return $user;
    }

    private function cuenta(User $dueno): Cuenta
    {
        $cuenta = $dueno->cuenta();

        if (! $cuenta) {
            // Datos ficticios: solo identifican la cuenta de prueba.
            $cuenta = Cuenta::create([
                'owner_user_id' => $dueno->id, 'nombre' => 'Grupo de prueba POS',
                'fact_tipo_doc' => '1', 'fact_num_doc' => '00000000', 'fact_nombre' => 'Dueño de prueba',
            ]);
            $cuenta->usuarios()->attach($dueno->id, ['rol' => 'dueno']);
        }

        if (! $cuenta->suscripcionVigente()) {
            if (! Plan::facturacion()->where('slug', 'fact-intermedio-mensual')->exists()) {
                $this->call(PlanFacturacionSeeder::class);
            }
            $plan = Plan::facturacion()->where('slug', 'fact-intermedio-mensual')->firstOrFail();
            app(SuscripcionService::class)->activar($dueno->id, $plan->id, null, $cuenta->id);
        }

        return $cuenta;
    }

    private function empresa(Cuenta $cuenta, array $datos): Empresa
    {
        $empresa = $cuenta->empresas()->where('ruc', $datos['ruc'])->first();

        if (! $empresa) {
            if (EmpresaService::rucRegistrado($datos['ruc'])) {
                throw new RuntimeException("El RUC {$datos['ruc']} ya está en otra cuenta de tu base local.");
            }
            $empresa = app(EmpresaService::class)->crear($cuenta, [
                'ruc' => $datos['ruc'], 'razon_social' => $datos['razon_social'], 'nombre_comercial' => $datos['comercial'],
            ]);
        }

        // Tipo de punto de venta: en local se fija directo, sin depender de que el plan tenga el POS activo.
        $empresa->update(['pos_tipo' => $datos['pos']]);

        if ($empresa->produccion) {
            return $empresa;
        }

        // Domicilio ficticio: solo para que el comprobante tenga los datos obligatorios.
        if (! $empresa->tieneDomicilio()) {
            $empresa->update(['direccion' => 'AV. DE PRUEBA 123', 'ubigeo' => '080101',
                'departamento' => 'CUSCO', 'provincia' => 'CUSCO', 'distrito' => 'CUSCO']);
        }
        if (blank($empresa->sol_usuario)) {
            $empresa->usarSolDePrueba();
        }
        if (blank($empresa->certificado_path)) {
            $empresa->update(app(CertificadoService::class)->generarPrueba($empresa));
        }

        return $empresa->fresh();
    }

    /** Productos con stock y botones rápidos para probar el punto de venta. No repite lo ya creado. */
    private function productosMarket(Empresa $empresa): void
    {
        foreach (self::PRODUCTOS as [$barras, $descripcion, $unidad, $precio, $costo, $stock, $rapido]) {
            $producto = $empresa->productos()->firstOrCreate(['descripcion' => $descripcion], [
                'codigo_barras' => $barras, 'unidad' => $unidad, 'moneda' => 'PEN', 'precio' => $precio, 'costo' => $costo,
                'afectacion' => $empresa->afectacion_defecto ?: '10', 'controla_stock' => $stock !== null,
                'stock_minimo' => $stock !== null ? 5 : 0, 'boton_rapido' => $rapido,
            ]);

            if ($stock !== null) {
                // El origen es único: volver a ejecutar el seeder no suma stock otra vez.
                app(StockService::class)->mover($producto, 'inicial', $stock, 'semilla:'.$producto->id, null, 'Stock de prueba', $costo);
            }
        }
    }
}
