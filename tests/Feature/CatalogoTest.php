<?php

namespace Tests\Feature;

use App\Livewire\Catalogo\Clientes;
use App\Livewire\Catalogo\Productos;
use App\Livewire\Ventas\Emitir;
use App\Models\Cliente;
use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Models\Empresa;
use App\Models\Plan;
use App\Models\Producto;
use App\Models\User;
use App\Services\Facturacion\CertificadoService;
use App\Services\Facturacion\EmpresaService;
use App\Services\SuscripcionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Catálogos de clientes y productos por empresa, y su uso al emitir. */
class CatalogoTest extends TestCase
{
    use RefreshDatabase;

    private Cuenta $cuenta;

    private Empresa $empresa;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $user = User::factory()->create(['rol' => 'cliente']);
        $this->cuenta = Cuenta::create(['owner_user_id' => $user->id, 'nombre' => 'X', 'fact_tipo_doc' => '1', 'fact_num_doc' => '12345678', 'fact_nombre' => 'X']);
        $this->cuenta->usuarios()->attach($user->id, ['rol' => 'dueno']);
        $plan = Plan::create(['nombre' => 'P', 'slug' => 'f-p', 'tipo' => 'facturacion', 'periodicidad' => 'mensual', 'consultas' => 0,
            'precio' => 49, 'max_empresas' => 2, 'cupo_comprobantes' => 50, 'cupo_consultas_doc' => 5]);
        app(SuscripcionService::class)->activar($user->id, $plan->id, null, $this->cuenta->id);

        $this->empresa = app(EmpresaService::class)->crear($this->cuenta, ['ruc' => '20000000001', 'razon_social' => 'Empresa Demo SAC']);
    }

    private function otraCuenta(): array
    {
        $otro = User::factory()->create(['rol' => 'cliente']);
        $cuenta = Cuenta::create(['owner_user_id' => $otro->id, 'nombre' => 'Y', 'fact_tipo_doc' => '1', 'fact_num_doc' => '87654321', 'fact_nombre' => 'Y']);
        $cuenta->usuarios()->attach($otro->id, ['rol' => 'dueno']);

        return [$otro, $cuenta];
    }

    public function test_paginas_cargan_con_el_menu(): void
    {
        $this->actingAs($this->cuenta->owner)->get(route('app.clientes'))->assertOk()->assertSee('Clientes')->assertSee('Productos');
        $this->actingAs($this->cuenta->owner)->get(route('app.productos'))->assertOk()->assertSee('Nuevo producto');
    }

    public function test_crear_editar_y_eliminar_cliente(): void
    {
        $lw = Livewire::actingAs($this->cuenta->owner)->test(Clientes::class)
            ->call('nuevo')
            ->set('form.tipo_doc', '6')->set('form.num_doc', '20100070970')->set('form.nombre', 'Supermercados Peruanos')
            ->set('form.telefono', '987 654 321')
            ->call('guardar')->assertHasNoErrors()->assertSee('SUPERMERCADOS PERUANOS');

        $c = Cliente::firstOrFail();
        $this->assertSame([$this->empresa->id, 'SUPERMERCADOS PERUANOS', '51987654321'], [$c->empresa_id, $c->nombre, $c->telefono]);

        // Duplicado y documento inválido.
        $lw->call('nuevo')->set('form.tipo_doc', '6')->set('form.num_doc', '20100070970')->set('form.nombre', 'Otro')
            ->call('guardar')->assertHasErrors(['form.num_doc']);
        $lw->set('form.tipo_doc', '1')->set('form.num_doc', '123')->call('guardar')->assertHasErrors(['form.num_doc']);

        $lw->call('editar', $c->id)->set('form.email', 'compras@cliente.pe')->call('guardar')->assertHasNoErrors();
        $this->assertSame('compras@cliente.pe', $c->fresh()->email);

        $lw->call('eliminar', $c->id);
        $this->assertDatabaseCount('clientes', 0);
    }

    public function test_eliminar_cliente_no_cambia_sus_comprobantes(): void
    {
        $c = Cliente::create(['empresa_id' => $this->empresa->id, 'tipo_doc' => '1', 'num_doc' => '44556677', 'nombre' => 'JUAN']);
        $cpe = Comprobante::create(['empresa_id' => $this->empresa->id, 'cliente_id' => $c->id, 'tipo_doc' => '03', 'serie' => 'BP01', 'numero' => 1,
            'ambiente' => 'beta', 'fecha_emision' => today(), 'cli_tipo_doc' => '1', 'cli_num_doc' => '44556677', 'cli_nombre' => 'JUAN',
            'op_gravadas' => 10, 'op_exoneradas' => 0, 'op_inafectas' => 0, 'igv' => 1.8, 'total' => 11.8, 'estado' => 'aceptado']);

        Livewire::actingAs($this->cuenta->owner)->test(Clientes::class)->assertSee('JUAN')->call('eliminar', $c->id);

        $cpe->refresh();
        $this->assertNull($cpe->cliente_id);
        $this->assertSame('JUAN', $cpe->cli_nombre);
    }

    public function test_no_ve_ni_toca_clientes_de_otra_cuenta(): void
    {
        $ajeno = Cliente::create(['empresa_id' => $this->empresa->id, 'tipo_doc' => '1', 'num_doc' => '44556677', 'nombre' => 'CLIENTE AJENO']);
        [$otro] = $this->otraCuenta();

        // Aunque pida la empresa de otra cuenta por URL, solo ve las suyas (y no tiene ninguna).
        Livewire::actingAs($otro)->withQueryParams(['empresa' => $this->empresa->id])->test(Clientes::class)
            ->assertDontSee('CLIENTE AJENO')
            ->call('editar', $ajeno->id)->assertNotFound();

        $this->assertDatabaseHas('clientes', ['id' => $ajeno->id]);
    }

    public function test_lector_no_edita(): void
    {
        $lector = User::factory()->create(['rol' => 'cliente']);
        $this->cuenta->usuarios()->attach($lector->id, ['rol' => 'lectura']);

        Livewire::actingAs($lector)->test(Productos::class)->assertDontSee('Nuevo producto')->call('nuevo')->assertForbidden();
    }

    public function test_productos_crear_desactivar_y_codigo_unico(): void
    {
        $lw = Livewire::actingAs($this->cuenta->owner)->test(Productos::class)
            ->call('nuevo')
            ->set('form.codigo', 'srv-01')->set('form.descripcion', 'Mantenimiento mensual')
            ->set('form.unidad', 'ZZ')->set('form.precio', '150')->set('form.afectacion', '10')
            ->call('guardar')->assertHasNoErrors()->assertSee('Mantenimiento mensual');

        $p = Producto::firstOrFail();
        $this->assertSame(['SRV-01', 150.0, true], [$p->codigo, $p->precio, $p->activo]);

        $lw->call('nuevo')->set('form.codigo', 'SRV-01')->set('form.descripcion', 'Otro')->set('form.precio', '1')
            ->call('guardar')->assertHasErrors(['form.codigo']);
        $lw->set('form.codigo', '')->set('form.precio', '0')->call('guardar')->assertHasErrors(['form.precio']);

        $lw->call('cerrar')->call('alternar', $p->id)->assertDontSee('Mantenimiento mensual')
            ->set('inactivos', true)->assertSee('Mantenimiento mensual');
        $this->assertFalse($p->fresh()->activo);
    }

    public function test_al_emitir_elegir_producto_llena_la_linea(): void
    {
        $this->empresa->update(['direccion' => 'AV. X 1', 'ubigeo' => '080101', 'departamento' => 'CUSCO', 'provincia' => 'CUSCO',
            'distrito' => 'CUSCO', 'sol_usuario' => 'MODDATOS', 'sol_clave' => 'moddatos']);
        $this->empresa->update(app(CertificadoService::class)->generarPrueba($this->empresa));
        $this->empresa->productos()->create(['codigo' => 'SRV-01', 'descripcion' => 'Mantenimiento mensual', 'unidad' => 'ZZ',
            'moneda' => 'PEN', 'precio' => 150, 'afectacion' => '20']);
        $this->empresa->productos()->create(['descripcion' => 'Producto inactivo', 'precio' => 5, 'activo' => false]);

        Livewire::actingAs($this->cuenta->owner)->test(Emitir::class, ['cuenta' => $this->cuenta])
            ->assertSee('SRV-01 · Mantenimiento mensual')
            ->assertDontSee('Producto inactivo')
            ->set('items.0.descripcion', 'SRV-01 · Mantenimiento mensual')
            ->assertSet('items.0.descripcion', 'Mantenimiento mensual')
            ->assertSet('items.0.codigo', 'SRV-01')
            ->assertSet('items.0.unidad', 'ZZ')
            ->assertSet('items.0.afectacion', '20')
            ->assertSet('items.0.precio_unitario', '150')
            // Cambiar la descripción deja de ser ese producto.
            ->set('items.0.descripcion', 'Mantenimiento especial')
            ->assertSet('items.0.codigo', '')
            // En dólares no se copia el precio en soles.
            ->set('moneda', 'USD')->set('items.0.precio_unitario', '')
            ->set('items.0.descripcion', 'mantenimiento mensual')
            ->assertSet('items.0.precio_unitario', '')
            ->assertSet('aviso', fn ($a) => str_contains((string) $a, 'soles'));
    }
}
