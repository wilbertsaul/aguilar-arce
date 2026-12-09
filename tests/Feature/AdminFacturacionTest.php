<?php

namespace Tests\Feature;

use App\Filament\Pages\ConsumoJsonpe;
use App\Filament\Resources\Cuentas\CuentaResource;
use App\Filament\Resources\Cuentas\Pages\ViewCuenta;
use App\Filament\Resources\Empresas\EmpresaResource;
use App\Filament\Resources\Pedidos\PedidoResource;
use App\Filament\Widgets\ResumenFacturacion;
use App\Models\Cuenta;
use App\Models\Pedido;
use App\Models\Plan;
use App\Models\User;
use App\Services\AdminCuentaService;
use App\Services\Creditos\CapacidadJsonpe;
use App\Services\CupoService;
use App\Services\Facturacion\EmpresaService;
use App\Services\SuscripcionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Panel admin del sistema de facturación: cuentas, empresas, pagos y capacidad json.pe. */
class AdminFacturacionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Cuenta $cuenta;

    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['rol' => 'admin']);
        $this->plan = $this->plan('basico', compras: 100, consultas: 100);
        $this->cuenta = $this->cuenta('dueno@cliente.pe');
        app(SuscripcionService::class)->activar($this->cuenta->owner_user_id, $this->plan->id, null, $this->cuenta->id);
        app(EmpresaService::class)->crear($this->cuenta, ['ruc' => '20000000028', 'razon_social' => 'Empresa Admin SAC']);
    }

    private function plan(string $slug, int $compras, int $consultas): Plan
    {
        return Plan::create(['nombre' => 'Plan '.$slug, 'slug' => 'fact-'.$slug, 'tipo' => 'facturacion', 'periodicidad' => 'mensual',
            'consultas' => 0, 'precio' => 59, 'max_empresas' => 1, 'cupo_comprobantes' => 150, 'cupo_consultas_doc' => $consultas,
            'cupo_compras' => $compras, 'activo' => true]);
    }

    private function cuenta(string $email): Cuenta
    {
        $user = User::factory()->create(['rol' => 'cliente', 'email' => $email]);
        $cuenta = Cuenta::create(['owner_user_id' => $user->id, 'nombre' => 'Cuenta '.$email, 'fact_tipo_doc' => '1',
            'fact_num_doc' => '12345678', 'fact_nombre' => 'CLIENTE', 'estado' => 'pendiente_pago']);
        $cuenta->usuarios()->attach($user->id, ['rol' => 'dueno']);

        return $cuenta;
    }

    public function test_paginas_del_admin_cargan(): void
    {
        $this->actingAs($this->admin);

        $this->get('/admin')->assertOk();
        Livewire::test(ResumenFacturacion::class)->assertSee('Capacidad json.pe vendida')->assertSee('Cuentas con plan pagado');
        $this->get(CuentaResource::getUrl('index'))->assertOk()->assertSee('dueno@cliente.pe');
        $this->get(CuentaResource::getUrl('view', ['record' => $this->cuenta]))->assertOk()->assertSee('Plan basico');
        $this->get(CuentaResource::getUrl('edit', ['record' => $this->cuenta]))->assertOk();
        $this->get(EmpresaResource::getUrl('index'))->assertOk()->assertSee('EMPRESA ADMIN SAC');
        $this->get(PedidoResource::getUrl('index'))->assertOk();
        $this->get(ConsumoJsonpe::getUrl())->assertOk()->assertSee('Capacidad del plan json.pe');
    }

    public function test_un_cliente_no_entra_al_admin(): void
    {
        $this->actingAs($this->cuenta->owner)->get(CuentaResource::getUrl('index'))->assertForbidden();
    }

    public function test_suspender_y_reactivar(): void
    {
        $servicio = app(AdminCuentaService::class);

        $servicio->suspender($this->cuenta, $this->admin, 'Falta de pago');
        $this->assertTrue($this->cuenta->fresh()->estaSuspendida());
        $this->assertFalse(app(CupoService::class)->consumir($this->cuenta->fresh(), 'comprobantes'));

        $servicio->reactivar($this->cuenta->fresh(), $this->admin);
        $this->assertSame('activa', $this->cuenta->fresh()->estado);
    }

    public function test_suspender_desde_la_pagina_de_la_cuenta(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(ViewCuenta::class, ['record' => $this->cuenta->getRouteKey()])
            ->callAction('suspender', data: ['motivo' => 'Uso indebido'])
            ->assertHasNoActionErrors();

        $this->assertTrue($this->cuenta->fresh()->estaSuspendida());
    }

    public function test_activar_plan_manual_deja_constancia_del_pago(): void
    {
        $otra = $this->cuenta('nuevo@cliente.pe');
        $avanzado = $this->plan('avanzado', compras: 2000, consultas: 1500);

        $sub = app(AdminCuentaService::class)->activarPlan($otra, $avanzado, 299, 'Transferencia BCP 123', $this->admin);

        $this->assertSame($avanzado->id, $sub->plan_id);
        $this->assertSame('activa', $otra->fresh()->estado);
        $pedido = Pedido::where('cuenta_id', $otra->id)->sole();
        $this->assertSame('manual', $pedido->metodo);
        $this->assertSame('pagado', $pedido->estado);
        $this->assertSame('pendiente', $pedido->comprobante_estado);
        $this->assertStringContainsString('Transferencia BCP 123', $pedido->notas);
        $this->assertSame(2000, app(CupoService::class)->disponible($otra->fresh(), 'compras'));
    }

    public function test_cortesia_sin_monto_no_genera_comprobante(): void
    {
        $otra = $this->cuenta('cortesia@cliente.pe');

        app(AdminCuentaService::class)->activarPlan($otra, $this->plan, 0, 'Cortesía socio', $this->admin);

        $this->assertSame('no_aplica', Pedido::where('cuenta_id', $otra->id)->sole()->comprobante_estado);
    }

    public function test_no_activa_plan_a_cuenta_suspendida(): void
    {
        $this->cuenta->update(['estado' => 'suspendida']);

        $this->expectExceptionMessage('Reactiva la cuenta');
        app(AdminCuentaService::class)->activarPlan($this->cuenta, $this->plan, 59, 'x', $this->admin);
    }

    public function test_capacidad_json_pe_suma_los_cupos_vendidos(): void
    {
        config(['jsonpe.capacidad_mes' => 2000, 'jsonpe.costo_xml' => 10]);

        // Plan básico vigente: 100 compras × 10 + 100 DNI/RUC = 1.100 créditos.
        $cap = app(CapacidadJsonpe::class)->resumen();
        $this->assertSame(1100, $cap['comprometido']);
        $this->assertSame('ok', $cap['nivel']);

        $otra = $this->cuenta('segunda@cliente.pe');
        app(SuscripcionService::class)->activar($otra->owner_user_id, $this->plan->id, null, $otra->id);
        $this->assertSame('excedido', app(CapacidadJsonpe::class)->resumen()['nivel']);

        // Las suspendidas no cuentan.
        $otra->update(['estado' => 'suspendida']);
        $this->assertSame(1100, app(CapacidadJsonpe::class)->comprometido());
    }
}
