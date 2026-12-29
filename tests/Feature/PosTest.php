<?php

namespace Tests\Feature;

use App\Jobs\EnviarComprobante;
use App\Livewire\Catalogo\Productos;
use App\Livewire\Pos\Caja as CajaPantalla;
use App\Livewire\Pos\Vender;
use App\Models\CajaTurno;
use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Models\Empresa;
use App\Models\Plan;
use App\Models\Producto;
use App\Models\StockMovimiento;
use App\Models\User;
use App\Models\Venta;
use App\Services\CupoService;
use App\Services\Facturacion\CertificadoService;
use App\Services\Facturacion\EmpresaService;
use App\Services\Pos\CajaService;
use App\Services\Pos\StockService;
use App\Services\Pos\VentaService;
use App\Services\SuscripcionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Fase 3: punto de venta (market). Nunca se llama a SUNAT: el envío queda en la cola simulada. */
class PosTest extends TestCase
{
    use RefreshDatabase;

    private Cuenta $cuenta;

    private Empresa $empresa;

    private User $dueno;

    private User $operador;

    private Producto $arroz;

    private Producto $aceite;

    private Producto $papa;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Bus::fake([EnviarComprobante::class]);

        $this->dueno = User::factory()->create(['rol' => 'cliente']);
        $this->cuenta = Cuenta::create(['owner_user_id' => $this->dueno->id, 'nombre' => 'X', 'fact_tipo_doc' => '1', 'fact_num_doc' => '12345678', 'fact_nombre' => 'X']);
        $this->cuenta->usuarios()->attach($this->dueno->id, ['rol' => 'dueno']);
        $plan = Plan::create(['nombre' => 'B', 'slug' => 'f', 'tipo' => 'facturacion', 'periodicidad' => 'mensual', 'consultas' => 0,
            'precio' => 59, 'max_empresas' => 2, 'cupo_comprobantes' => 50, 'cupo_consultas_doc' => 5, 'max_usuarios' => 3]);
        app(SuscripcionService::class)->activar($this->dueno->id, $plan->id, null, $this->cuenta->id);

        $this->empresa = $this->empresaLista('20000000001', 'MARKET DEMO SAC');

        $this->operador = User::factory()->create(['rol' => 'cliente']);
        $this->cuenta->usuarios()->attach($this->operador->id, ['rol' => 'empresa']);
        $this->empresa->usuarios()->attach($this->operador->id, ['rol' => 'operador']);

        $stock = app(StockService::class);
        $this->arroz = $this->empresa->productos()->create(['descripcion' => 'ARROZ 1 KG', 'codigo_barras' => '7750001', 'unidad' => 'NIU',
            'moneda' => 'PEN', 'precio' => 4.50, 'afectacion' => '10', 'controla_stock' => true, 'costo' => 3]);
        $stock->mover($this->arroz, 'inicial', 10, 'producto:'.$this->arroz->id, null, null, 3.0);
        $this->aceite = $this->empresa->productos()->create(['descripcion' => 'ACEITE 1 L', 'codigo_barras' => '7750002', 'unidad' => 'NIU',
            'moneda' => 'PEN', 'precio' => 8.50, 'afectacion' => '10', 'controla_stock' => true]);
        $stock->mover($this->aceite, 'inicial', 2, 'producto:'.$this->aceite->id);
        $this->papa = $this->empresa->productos()->create(['descripcion' => 'PAPA AMARILLA', 'unidad' => 'KGM',
            'moneda' => 'PEN', 'precio' => 3.20, 'afectacion' => '10', 'boton_rapido' => true]);
    }

    private function empresaLista(string $ruc, string $nombre): Empresa
    {
        $e = app(EmpresaService::class)->crear($this->cuenta, ['ruc' => $ruc, 'razon_social' => $nombre]);
        $e->update([
            'direccion' => 'AV. DEMO 123', 'ubigeo' => '080101', 'departamento' => 'CUSCO', 'provincia' => 'CUSCO', 'distrito' => 'CUSCO',
            'sol_usuario' => 'MODDATOS', 'sol_clave' => 'moddatos', 'pos_tipo' => 'market',
        ]);
        $e->update(app(CertificadoService::class)->generarPrueba($e));

        return $e->fresh();
    }

    private function abrirCaja(?User $user = null, float $inicial = 100): CajaTurno
    {
        $user ??= $this->operador;
        $caja = app(CajaService::class)->cajas($this->empresa)->first();

        return app(CajaService::class)->abrir($this->empresa, $user, $caja->id, $inicial);
    }

    private function vender(array $cambios = [], ?User $user = null): Venta
    {
        return app(VentaService::class)->cobrar($this->empresa, $user ?? $this->operador, array_replace([
            'clave' => 'clave-'.uniqid(),
            'documento' => '03',
            'items' => [['producto_id' => $this->arroz->id, 'cantidad' => 2], ['producto_id' => $this->aceite->id, 'cantidad' => 1]],
            'pagos' => [['medio' => 'efectivo', 'monto' => 20]],
        ], $cambios));
    }

    private function fallaCon(string $texto, callable $fn): void
    {
        try {
            $fn();
            $this->fail("Debió fallar con «{$texto}».");
        } catch (ValidationException $e) {
            $this->assertStringContainsString($texto, collect($e->errors())->flatten()->join(' '));
        }
    }

    public function test_sin_caja_abierta_no_se_vende(): void
    {
        $this->fallaCon('Abre tu caja', fn () => $this->vender());
        $this->assertSame(0, Venta::count());
    }

    public function test_venta_con_boleta_descuenta_stock_registra_pago_y_encola_el_comprobante(): void
    {
        $this->abrirCaja();
        $cupo = app(CupoService::class)->disponible($this->cuenta, 'comprobantes');

        $v = $this->vender();

        $this->assertSame(17.5, $v->total);
        $this->assertSame(2.5, $v->vuelto);
        $this->assertSame(8.0, $this->arroz->fresh()->stock);
        $this->assertSame(1.0, $this->aceite->fresh()->stock);
        $this->assertSame(-2.0, StockMovimiento::where('producto_id', $this->arroz->id)->where('tipo', 'venta')->value('cantidad'));

        $c = $v->comprobante;
        $this->assertSame('03', $c->tipo_doc);
        $this->assertSame($v->id, $c->venta_id);
        $this->assertSame(17.5, (float) $c->total);
        $this->assertSame('CLIENTES VARIOS', $v->cli_nombre);
        $this->assertSame($cupo - 1, app(CupoService::class)->disponible($this->cuenta, 'comprobantes'));
        Bus::assertDispatched(EnviarComprobante::class, fn ($j) => true);

        // En caja queda lo cobrado, no lo recibido.
        $this->assertSame(17.5, (float) $v->pagos()->sum('monto'));
    }

    public function test_doble_clic_no_crea_dos_ventas(): void
    {
        $this->abrirCaja();
        $a = $this->vender(['clave' => 'misma-clave-123']);
        $b = $this->vender(['clave' => 'misma-clave-123']);

        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, Venta::count());
        $this->assertSame(1, Comprobante::count());
        $this->assertSame(8.0, $this->arroz->fresh()->stock);
    }

    public function test_sin_stock_no_se_crea_nada_ni_se_gasta_cupo(): void
    {
        $this->abrirCaja();
        $cupo = app(CupoService::class)->disponible($this->cuenta, 'comprobantes');

        $this->fallaCon('Stock insuficiente de ACEITE', fn () => $this->vender([
            'items' => [['producto_id' => $this->arroz->id, 'cantidad' => 1], ['producto_id' => $this->aceite->id, 'cantidad' => 3]],
        ]));

        $this->assertSame(0, Venta::count());
        $this->assertSame(0, Comprobante::count());
        $this->assertSame(10.0, $this->arroz->fresh()->stock);
        $this->assertSame($cupo, app(CupoService::class)->disponible($this->cuenta, 'comprobantes'));
    }

    public function test_la_empresa_puede_permitir_vender_sin_stock(): void
    {
        $this->empresa->update(['vende_sin_stock' => true]);
        $this->abrirCaja();
        $this->vender(['items' => [['producto_id' => $this->aceite->id, 'cantidad' => 3]], 'pagos' => [['medio' => 'efectivo', 'monto' => 25.5]]]);

        $this->assertSame(-1.0, $this->aceite->fresh()->stock);
    }

    public function test_el_precio_sale_de_la_base_y_el_descuento_se_reparte_hasta_cuadrar(): void
    {
        $this->abrirCaja($this->dueno);
        $v = $this->vender([
            'items' => [['producto_id' => $this->arroz->id, 'cantidad' => 3, 'precio' => 0.01], ['producto_id' => $this->aceite->id, 'cantidad' => 1, 'descuento' => 0.5]],
            'descuento' => 1.00,
            'pagos' => [['medio' => 'yape', 'monto' => 20.5, 'operacion' => '123456']],
        ], $this->dueno);

        // 3 × 4.50 + 8.50 = 22.00; menos 0.50 y 1.00 = 20.50.
        $this->assertSame(22.0, $v->subtotal);
        $this->assertSame(1.5, $v->descuento);
        $this->assertSame(20.5, $v->total);
        $this->assertSame(20.5, (float) $v->comprobante->total);
        $this->assertEqualsWithDelta(20.5, (float) $v->comprobante->items->sum('total'), 0.001);
        $this->assertSame('123456', $v->pagos->first()->operacion);
    }

    public function test_el_operador_tiene_tope_de_descuento(): void
    {
        $this->abrirCaja();
        // Tope por defecto: 10 % de 17.50 = 1.75.
        $this->fallaCon('Tu descuento máximo es 10%', fn () => $this->vender(['descuento' => 2]));
        $this->assertSame(17.5 - 1.5, $this->vender(['descuento' => 1.5])->total);
    }

    public function test_pagos_deben_cubrir_el_total_y_solo_el_efectivo_da_vuelto(): void
    {
        $this->abrirCaja();
        $this->fallaCon('Falta cobrar S/ 2.50', fn () => $this->vender(['pagos' => [['medio' => 'efectivo', 'monto' => 15]]]));
        $this->fallaCon('Solo el efectivo puede dar vuelto', fn () => $this->vender(['pagos' => [['medio' => 'tarjeta', 'monto' => 20]]]));

        $v = $this->vender(['pagos' => [['medio' => 'tarjeta', 'monto' => 10], ['medio' => 'efectivo', 'monto' => 10]]]);
        $this->assertSame(2.5, $v->vuelto);
        $this->assertSame(7.5, (float) $v->pagos()->where('medio', 'efectivo')->value('monto'));
    }

    public function test_cantidades_decimales_solo_en_productos_por_peso(): void
    {
        $this->abrirCaja();
        $this->fallaCon('Cantidad no válida para ARROZ', fn () => $this->vender(['items' => [['producto_id' => $this->arroz->id, 'cantidad' => 1.5]]]));

        $v = $this->vender(['items' => [['producto_id' => $this->papa->id, 'cantidad' => 1.25]], 'pagos' => [['medio' => 'efectivo', 'monto' => 4]]]);
        $this->assertSame(4.0, $v->total);
        $this->assertSame(1.25, $v->items->first()->cantidad);
    }

    public function test_factura_exige_ruc_y_nota_interna_solo_si_esta_activa(): void
    {
        $this->abrirCaja();
        $this->fallaCon('La factura necesita el RUC', fn () => $this->vender(['documento' => '01']));
        $this->fallaCon('nota de venta interna está desactivada', fn () => $this->vender(['documento' => 'NV']));

        $this->empresa->update(['nota_interna' => true]);
        $cupo = app(CupoService::class)->disponible($this->cuenta, 'comprobantes');
        $v = $this->vender(['documento' => 'NV']);
        $this->assertNull($v->comprobante_id);
        $this->assertSame($cupo, app(CupoService::class)->disponible($this->cuenta, 'comprobantes'));
    }

    public function test_producto_de_otra_empresa_no_se_puede_vender(): void
    {
        $otra = $this->empresaLista('20000000028', 'Otra SAC');
        $ajeno = $otra->productos()->create(['descripcion' => 'AJENO', 'unidad' => 'NIU', 'moneda' => 'PEN', 'precio' => 1, 'afectacion' => '10']);
        $this->abrirCaja();

        $this->fallaCon('ya no está disponible', fn () => $this->vender(['items' => [['producto_id' => $ajeno->id, 'cantidad' => 1]]]));
    }

    public function test_una_caja_no_se_abre_dos_veces_y_el_cierre_cuadra(): void
    {
        $turno = $this->abrirCaja($this->operador, 100);
        $this->fallaCon('ya está abierta por otro usuario', fn () => $this->abrirCaja($this->dueno));

        $this->vender(); // 17.50 en efectivo (recibe 20, vuelto 2.50)
        $this->vender(['pagos' => [['medio' => 'yape', 'monto' => 17.5]]]);
        $cajas = app(CajaService::class);
        $cajas->movimiento($turno, $this->operador, 'egreso', 10, 'Movilidad');
        $cajas->movimiento($turno, $this->operador, 'ingreso', 5, 'Sencillo');
        $this->fallaCon('No hay tanto efectivo', fn () => $cajas->movimiento($turno, $this->operador, 'egreso', 1000, 'Excesivo'));

        $esperado = $cajas->esperado($turno->fresh());
        $this->assertSame(112.5, $esperado['efectivo']); // 100 + 17.50 − 10 + 5
        $this->assertSame(17.5, $esperado['yape']);

        $this->fallaCon('Solo quien abrió la caja', fn () => $cajas->cerrar($turno, $this->dueno, []));
        $cerrado = $cajas->cerrar($turno, $this->operador, ['efectivo' => '110.50'], 'Faltó sencillo');

        $this->assertSame(-2.0, $cerrado->diferencia);
        $this->assertSame(17.5, (float) $cerrado->contado['yape']);
        $this->assertNull($cerrado->abierta_caja_id);
        $this->fallaCon('El turno ya está cerrado', fn () => $cajas->movimiento($cerrado, $this->operador, 'ingreso', 1, 'x'));
        $this->fallaCon('Abre tu caja', fn () => $this->vender());
    }

    public function test_empresa_sin_pos_no_vende(): void
    {
        $this->empresa->update(['pos_tipo' => 'ninguno']);
        $this->fallaCon('no tiene punto de venta', fn () => $this->vender());
    }

    public function test_pantalla_escanea_cobra_y_reimprime(): void
    {
        $this->abrirCaja();

        Livewire::actingAs($this->operador)->test(Vender::class)
            ->call('escanear', '7750001')
            ->call('escanear', '7750001')
            ->assertSet('carrito.0.cantidad', '2')
            ->call('agregar', $this->papa->id)
            ->set('carrito.1.cantidad', '0.5')
            ->assertSee('TOTAL')
            ->call('abrirCobro')->assertSet('cobrando', true)
            ->call('exacto', 'efectivo')
            ->call('cobrar')
            ->assertSet('carrito', [])
            ->assertDispatched('venta-cobrada');

        $v = Venta::sole();
        $this->assertSame(10.6, $v->total); // 2 × 4.50 + 0.5 × 3.20

        $this->actingAs($this->operador)->get(route('app.pos.ticket', $v))->assertOk()
            ->assertSee('BOLETA ELECTRÓNICA')->assertSee('SIN VALIDEZ')->assertSee('ARROZ 1 KG');
        $this->assertSame(1, Comprobante::count());
    }

    public function test_ventas_en_espera(): void
    {
        $this->abrirCaja();

        Livewire::actingAs($this->operador)->test(Vender::class)
            ->call('agregar', $this->arroz->id)
            ->call('ponerEnEspera')->assertSet('carrito', [])
            ->call('agregar', $this->aceite->id)
            ->call('retomar', 0)
            ->assertSet('carrito.0.producto_id', $this->arroz->id)
            ->assertSee('En espera (1)');
    }

    public function test_pantalla_de_caja_abre_y_cierra(): void
    {
        Livewire::actingAs($this->operador)->test(CajaPantalla::class)
            ->set('montoInicial', '50')->call('abrir')->assertSee('Caja abierta')
            ->set('contado.efectivo', '50')->call('cerrar')->assertSee('Caja cerrada');

        $this->assertSame(0.0, CajaTurno::sole()->diferencia);
    }

    public function test_aislamiento_entre_empresas_y_usuarios(): void
    {
        $this->abrirCaja();
        $v = $this->vender();

        // Operador de otra empresa de la misma cuenta.
        $otra = $this->empresaLista('20000000028', 'Otra SAC');
        $ajeno = User::factory()->create(['rol' => 'cliente']);
        $this->cuenta->usuarios()->attach($ajeno->id, ['rol' => 'empresa']);
        $otra->usuarios()->attach($ajeno->id, ['rol' => 'operador']);

        $this->actingAs($ajeno)->get(route('app.pos.ticket', $v))->assertNotFound();
        Livewire::actingAs($ajeno)->test(Vender::class, ['empresa' => $this->empresa->id])
            ->assertSet('empresa', $otra->id)
            ->call('agregar', $this->arroz->id)->assertNotFound();

        // Usuario de solo lectura: no vende.
        $lector = User::factory()->create(['rol' => 'cliente']);
        $this->cuenta->usuarios()->attach($lector->id, ['rol' => 'lectura']);
        $this->fallaCon('no puede vender', fn () => app(VentaService::class)->cobrar($this->empresa, $lector, ['clave' => 'lectura-1234', 'documento' => '03', 'items' => [], 'pagos' => []]));
        $this->actingAs($lector)->get(route('app.pos'))->assertOk()->assertSee('Ninguna de tus empresas tiene punto de venta');
    }

    public function test_productos_guardan_stock_inicial_y_ajustes_quedan_en_el_kardex(): void
    {
        Livewire::actingAs($this->dueno)->test(Productos::class)
            ->call('nuevo')
            ->set('form.descripcion', 'Leche')->set('form.precio', '4.20')->set('form.codigo_barras', '7750003')
            ->set('form.controla_stock', true)->set('form.stock_inicial', '24')->set('form.costo', '3.50')
            ->call('guardar')->assertHasNoErrors();

        $leche = Producto::where('codigo_barras', '7750003')->sole();
        $this->assertSame(24.0, $leche->stock);
        $this->assertSame(3.5, $leche->costo);

        Livewire::actingAs($this->dueno)->test(Productos::class)
            ->set('ajuste', ['contado' => '20', 'motivo' => 'Inventario'])->call('ajustar', $leche->id);
        $this->assertSame(20.0, $leche->fresh()->stock);
        $this->assertSame(-4.0, StockMovimiento::where('producto_id', $leche->id)->where('tipo', 'ajuste')->value('cantidad'));

        // Con ventas no se borra: se desactiva.
        $this->abrirCaja();
        $this->vender();
        Livewire::actingAs($this->dueno)->test(Productos::class)->call('eliminar', $this->arroz->id);
        $this->assertFalse($this->arroz->fresh()->activo);
    }

    public function test_con_varias_empresas_primero_se_elige_la_empresa_y_se_recuerda(): void
    {
        $otra = $this->empresaLista('20000000028', 'Otra SAC');

        $lw = Livewire::actingAs($this->dueno)->test(Vender::class)
            ->assertSet('elegirEmpresa', true)
            ->assertSee('Elige la empresa con la que vas a vender')
            ->assertSee('MARKET DEMO SAC')->assertSee('OTRA SAC')
            ->assertDontSee('Para vender abre tu caja');
        $this->assertNull(session('pos.empresa'));

        $lw->call('elegir', $otra->id)
            ->assertSet('elegirEmpresa', false)->assertSet('empresa', $otra->id)
            ->assertSee('RUC 20000000028')->assertSee('Cambiar de empresa')->assertSee('Para vender abre tu caja');
        $this->assertSame($otra->id, session('pos.empresa'));

        // La próxima vez entra directo a la empresa elegida, también en la caja.
        Livewire::actingAs($this->dueno)->test(Vender::class)->assertSet('elegirEmpresa', false)->assertSet('empresa', $otra->id);
        Livewire::actingAs($this->dueno)->test(CajaPantalla::class)->assertSet('empresa', $otra->id)->assertSee('RUC 20000000028');

        // «Cambiar de empresa» vuelve a mostrar la elección.
        $lw->call('cambiarEmpresa')->assertSet('elegirEmpresa', true)->assertSee('OTRA SAC')->assertSee('Seguir con OTRA SAC');
        $lw->call('elegir', $this->empresa->id)->assertSet('empresa', $this->empresa->id)->assertSee('RUC 20000000001');
    }

    public function test_con_una_sola_empresa_entra_directo_y_muestra_cual_es(): void
    {
        $otra = $this->empresaLista('20000000028', 'Otra SAC');
        $otra->update(['pos_tipo' => 'ninguno']);

        Livewire::actingAs($this->dueno)->test(Vender::class)
            ->assertSet('elegirEmpresa', false)->assertSet('empresa', $this->empresa->id)
            ->assertSee('MARKET DEMO SAC')->assertSee('RUC 20000000001')->assertSee('BETA · sin validez')
            ->assertDontSee('Cambiar de empresa')->assertDontSee('OTRA SAC');
    }

    public function test_no_se_puede_elegir_una_empresa_sin_acceso(): void
    {
        $otra = $this->empresaLista('20000000028', 'Otra SAC');

        // El operador solo vende en Market Demo: entra directo y no puede pasar a la otra.
        $lw = Livewire::actingAs($this->operador)->test(Vender::class)
            ->assertSet('elegirEmpresa', false)->assertSee('MARKET DEMO SAC')->assertDontSee('OTRA SAC');

        $lw->call('elegir', $otra->id)->assertStatus(404);
        $this->assertNotSame($otra->id, session('pos.empresa'));
    }
}
