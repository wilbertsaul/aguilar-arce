<?php

namespace Tests\Feature;

use App\Filament\Pages\ComprobanteBytPage;
use App\Jobs\EnviarComprobante;
use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Models\Empresa;
use App\Models\Pedido;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\User;
use App\Services\AdminCuentaService;
use App\Services\Facturacion\CertificadoService;
use App\Services\Facturacion\ComprobanteByt;
use App\Services\Facturacion\EmpresaService;
use App\Services\SuscripcionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Comprobante de BYT SOLUTION por cada pago de plan (Greenter no se llama: el envío queda en cola simulada). */
class ComprobanteBytTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Empresa $byt;

    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Bus::fake([EnviarComprobante::class]);

        $this->admin = User::factory()->create(['rol' => 'admin']);
        $this->plan = Plan::create(['nombre' => 'Intermedio', 'slug' => 'fact-int', 'tipo' => 'facturacion', 'periodicidad' => 'mensual',
            'consultas' => 0, 'precio' => 129, 'max_empresas' => 3, 'cupo_comprobantes' => 800, 'cupo_consultas_doc' => 400, 'activo' => true]);

        // Cuenta de BYT SOLUTION: un cliente más del sistema, con su empresa lista para emitir (beta).
        $cuentaByt = $this->cuenta('facturacion@byt.test', '6', '20000000036', 'BYT SOLUTION SAC');
        app(AdminCuentaService::class)->marcarInterna($cuentaByt, $this->admin);
        $this->byt = app(EmpresaService::class)->crear($cuentaByt, ['ruc' => '20000000044', 'razon_social' => 'Emisora Prueba SAC']);
        $this->byt->update(['direccion' => 'AV. DEMO 123', 'ubigeo' => '080101', 'departamento' => 'CUSCO', 'provincia' => 'CUSCO',
            'distrito' => 'CUSCO', 'sol_usuario' => 'MODDATOS', 'sol_clave' => 'moddatos']);
        $this->byt->update(app(CertificadoService::class)->generarPrueba($this->byt));
        $this->byt->refresh();
    }

    private function cuenta(string $email, string $tipoDoc, string $numDoc, string $nombre): Cuenta
    {
        $user = User::factory()->create(['rol' => 'cliente', 'email' => $email]);
        $cuenta = Cuenta::create(['owner_user_id' => $user->id, 'nombre' => $nombre, 'fact_tipo_doc' => $tipoDoc,
            'fact_num_doc' => $numDoc, 'fact_nombre' => $nombre, 'fact_direccion' => 'JR. CLIENTE 1', 'estado' => 'pendiente_pago']);
        $cuenta->usuarios()->attach($user->id, ['rol' => 'dueno']);

        return $cuenta;
    }

    private function activar(): void
    {
        app(ComprobanteByt::class)->configurar($this->byt->id, true);
    }

    /** Pago manual confirmado (mismo camino que deja el webhook: pedido pagado y comprobante pendiente). */
    private function pagar(Cuenta $cuenta, float $monto = 129): Pedido
    {
        app(AdminCuentaService::class)->activarPlan($cuenta, $this->plan, $monto, 'Transferencia', $this->admin);

        return Pedido::where('cuenta_id', $cuenta->id)->latest('id')->first();
    }

    public function test_desactivado_el_pago_se_activa_y_queda_pendiente(): void
    {
        $cliente = $this->cuenta('cliente@x.test', '1', '44556677', 'JUAN PEREZ');

        $pedido = $this->pagar($cliente);

        $this->assertSame('activa', $cliente->fresh()->estado);
        $this->assertSame('pendiente', $pedido->comprobante_estado);
        $this->assertSame(0, Comprobante::count());
    }

    public function test_activado_emite_factura_al_cliente_con_ruc(): void
    {
        $this->activar();
        $cliente = $this->cuenta('empresa@x.test', '6', '20000000052', 'CLIENTE SAC');

        $pedido = $this->pagar($cliente, 129);

        $this->assertSame('emitido', $pedido->comprobante_estado);
        $c = $pedido->comprobante;
        $this->assertSame('01', $c->tipo_doc);
        $this->assertSame($this->byt->id, $c->empresa_id);
        $this->assertSame('20000000052', $c->cli_num_doc);
        $this->assertSame('empresa@x.test', $c->cli_email);
        $this->assertSame(129.0, (float) $c->total);
        $this->assertStringContainsString('Plan Intermedio', $c->items()->first()->descripcion);
        Bus::assertDispatched(EnviarComprobante::class);
    }

    public function test_activado_emite_boleta_al_cliente_con_dni(): void
    {
        $this->activar();
        $cliente = $this->cuenta('persona@x.test', '1', '44556677', 'JUAN PEREZ');

        $c = $this->pagar($cliente, 59)->comprobante;

        $this->assertSame('03', $c->tipo_doc);
        $this->assertSame('1', $c->cli_tipo_doc);
    }

    public function test_cortesia_no_emite(): void
    {
        $this->activar();
        $cliente = $this->cuenta('cortesia@x.test', '1', '44556677', 'JUAN PEREZ');

        $this->assertSame('no_aplica', $this->pagar($cliente, 0)->comprobante_estado);
        $this->assertSame(0, Comprobante::count());
    }

    public function test_no_emite_dos_veces(): void
    {
        $this->activar();
        $pedido = $this->pagar($this->cuenta('doble@x.test', '1', '44556677', 'JUAN'));

        $this->assertSame('omitido', app(ComprobanteByt::class)->emitir($pedido->fresh()));
        $this->assertSame(1, Comprobante::count());
    }

    public function test_si_falla_queda_con_error_y_el_plan_activo(): void
    {
        $this->activar();
        $cliente = $this->cuenta('falla@x.test', '1', '44556677', 'JUAN');
        // Datos de facturación inválidos: la emisión falla (validación) después de cobrar.
        $cliente->update(['fact_nombre' => '', 'nombre' => '']);

        $pedido = $this->pagar($cliente);

        $this->assertSame('activa', $cliente->fresh()->estado);
        $this->assertSame('error', $pedido->comprobante_estado);
        $this->assertStringContainsString('Comprobante BYT:', $pedido->notas);

        $cliente->update(['fact_nombre' => 'JUAN']);
        $this->artisan('byt:comprobantes')->assertSuccessful();
        $this->assertSame('emitido', $pedido->fresh()->comprobante_estado);
    }

    public function test_pagos_anteriores_a_la_activacion_solo_con_la_opcion_todos(): void
    {
        $pedido = $this->pagar($this->cuenta('antiguo@x.test', '1', '44556677', 'JUAN'));
        $this->travel(1)->minutes();
        $this->activar();

        $this->artisan('byt:comprobantes')->assertSuccessful();
        $this->assertSame('pendiente', $pedido->fresh()->comprobante_estado);

        $this->artisan('byt:comprobantes', ['--todos' => true])->assertSuccessful();
        $this->assertSame('emitido', $pedido->fresh()->comprobante_estado);
    }

    public function test_no_se_activa_si_la_emisora_no_esta_lista(): void
    {
        $this->byt->series()->where('tipo_doc', '01')->update(['activa' => false]);

        $this->expectExceptionMessage('serie de factura');
        $this->activar();
    }

    public function test_la_cuenta_interna_no_tiene_plan_ni_cuenta_en_metricas(): void
    {
        $cuenta = $this->byt->cuenta->fresh();

        $this->assertTrue($cuenta->interna);
        $this->assertSame('activa', $cuenta->estado);
        $this->assertTrue($cuenta->suscripcionVigente()->plan->esInterno());
        $this->assertGreaterThan(100000, app(\App\Services\CupoService::class)->disponible($cuenta, 'comprobantes'));
        $this->assertSame(0, app(\App\Services\Creditos\CapacidadJsonpe::class)->comprometido());

        $this->expectExceptionMessage('no lleva planes');
        app(AdminCuentaService::class)->activarPlan($cuenta, $this->plan, 129, 'x', $this->admin);
    }

    public function test_solo_una_cuenta_interna(): void
    {
        $this->expectExceptionMessage('Ya hay una cuenta interna');
        app(AdminCuentaService::class)->marcarInterna($this->cuenta('otra@byt.test', '1', '44556677', 'OTRA'), $this->admin);
    }

    public function test_la_emisora_debe_ser_de_la_cuenta_interna(): void
    {
        $cliente = $this->cuenta('cli@x.test', '6', '20000000052', 'CLIENTE SAC');
        app(SuscripcionService::class)->activar($cliente->owner_user_id, $this->plan->id, null, $cliente->id);
        $empresa = app(EmpresaService::class)->crear($cliente, ['ruc' => '20000000061', 'razon_social' => 'Ajena SAC']);

        $this->assertStringContainsString('cuenta interna', app(ComprobanteByt::class)->motivoNoLista($empresa));
    }

    public function test_pagina_del_admin(): void
    {
        $this->actingAs($this->admin)->get(ComprobanteBytPage::getUrl())->assertOk()->assertSee('Desactivado');

        $this->activar();
        $this->actingAs($this->admin)->get(ComprobanteBytPage::getUrl())->assertOk()->assertSee('EMISORA PRUEBA SAC');
        $this->assertSame('1', Setting::get(ComprobanteByt::CLAVE_ACTIVO));
    }
}
