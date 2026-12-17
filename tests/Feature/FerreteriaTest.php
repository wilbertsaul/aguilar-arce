<?php

namespace Tests\Feature;

use App\Jobs\EnviarComprobante;
use App\Livewire\Catalogo\Productos;
use App\Livewire\Pos\Almacen;
use App\Livewire\Pos\Vender;
use App\Models\Abono;
use App\Models\CajaTurno;
use App\Models\ComprobanteItem;
use App\Models\Cotizacion;
use App\Models\Cuenta;
use App\Models\Empresa;
use App\Models\Ingreso;
use App\Models\Lote;
use App\Models\LoteItem;
use App\Models\Plan;
use App\Models\Producto;
use App\Models\ProductoPresentacion;
use App\Models\ProveedorProducto;
use App\Models\SscoSujeto;
use App\Models\User;
use App\Services\Facturacion\CertificadoService;
use App\Services\Facturacion\EmpresaService;
use App\Services\Pos\AbonoService;
use App\Services\Pos\CajaService;
use App\Services\Pos\CotizacionService;
use App\Services\Pos\IngresoService;
use App\Services\Pos\StockService;
use App\Services\Pos\VentaService;
use App\Services\SuscripcionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Fase 4: ferretería (presentaciones, mayoreo, cotizaciones, crédito) y almacén. Nunca se llama a SUNAT. */
class FerreteriaTest extends TestCase
{
    use RefreshDatabase;

    private Cuenta $cuenta;

    private Empresa $empresa;

    private User $dueno;

    private User $operador;

    private Producto $clavo;

    private Producto $cable;

    private ProductoPresentacion $caja;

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

        $this->empresa = $this->empresaLista('20000000001', 'Ferretería Demo SAC');

        $this->operador = User::factory()->create(['rol' => 'cliente']);
        $this->cuenta->usuarios()->attach($this->operador->id, ['rol' => 'empresa']);
        $this->empresa->usuarios()->attach($this->operador->id, ['rol' => 'operador']);

        $stock = app(StockService::class);
        $this->clavo = $this->empresa->productos()->create(['descripcion' => 'CLAVO 2"', 'codigo_barras' => '7751001', 'unidad' => 'NIU', 'marca' => 'ACEROS',
            'medida' => '2"', 'ubicacion' => 'P3-B', 'moneda' => 'PEN', 'precio' => 0.10, 'afectacion' => '10', 'controla_stock' => true, 'costo' => 0.05]);
        $stock->mover($this->clavo, 'inicial', 500, 'producto:'.$this->clavo->id, null, null, 0.05);
        $this->caja = $this->clavo->presentaciones()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Caja x 100', 'unidad' => 'BX',
            'factor' => 100, 'codigo_barras' => '7751009', 'precio' => 8.00]);
        $this->clavo->preciosMayor()->create(['desde' => 200, 'precio' => 0.08]);

        $this->cable = $this->empresa->productos()->create(['descripcion' => 'CABLE THW 14', 'unidad' => 'MTR', 'moneda' => 'PEN', 'precio' => 2.00,
            'afectacion' => '10', 'controla_stock' => true]);
        $stock->mover($this->cable, 'inicial', 100, 'producto:'.$this->cable->id);
    }

    private function empresaLista(string $ruc, string $nombre): Empresa
    {
        $e = app(EmpresaService::class)->crear($this->cuenta, ['ruc' => $ruc, 'razon_social' => $nombre]);
        $e->update([
            'direccion' => 'AV. DEMO 123', 'ubigeo' => '080101', 'departamento' => 'CUSCO', 'provincia' => 'CUSCO', 'distrito' => 'CUSCO',
            'sol_usuario' => 'MODDATOS', 'sol_clave' => 'moddatos', 'pos_tipo' => 'ferreteria',
        ]);
        $e->update(app(CertificadoService::class)->generarPrueba($e));

        return $e->fresh();
    }

    private function abrirCaja(?User $user = null): CajaTurno
    {
        $user ??= $this->operador;

        return app(CajaService::class)->abrir($this->empresa, $user, app(CajaService::class)->cajas($this->empresa)->first()->id, 100);
    }

    private function vender(array $d, ?User $user = null)
    {
        return app(VentaService::class)->cobrar($this->empresa, $user ?? $this->operador, $d + ['clave' => 'c-'.uniqid(), 'documento' => '03']);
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

    private const RUC_CLIENTE = ['tipo_doc' => '6', 'num_doc' => '20100070970', 'nombre' => 'CONSTRUCTORA CLIENTE SAC', 'direccion' => 'AV. SOL 1'];

    public function test_las_unidades_de_ferreteria_existen_con_el_codigo_del_catalogo_03(): void
    {
        foreach (['GLL', 'MTR', 'KGM', 'BX', 'MTK', 'PK', 'DZN'] as $u) {
            $this->assertArrayHasKey($u, ComprobanteItem::UNIDADES);
        }
        $this->assertTrue((new Producto(['unidad' => 'GLL']))->admiteDecimales());
    }

    public function test_vender_por_caja_descuenta_en_la_unidad_base(): void
    {
        $this->abrirCaja();
        $v = $this->vender(['items' => [['producto_id' => $this->clavo->id, 'presentacion_id' => $this->caja->id, 'cantidad' => 2]],
            'pagos' => [['medio' => 'efectivo', 'monto' => 16]]]);

        $this->assertSame(16.0, $v->total);
        $this->assertSame(300.0, $this->clavo->fresh()->stock);
        $item = $v->items()->first();
        $this->assertSame(100.0, $item->factor);
        $this->assertSame('BX', $item->unidad);
        $this->assertStringContainsString('Caja x 100', $item->descripcion);
        $this->assertSame('BX', $v->comprobante->items()->first()->unidad);
    }

    public function test_el_precio_por_mayor_aplica_desde_la_cantidad_indicada(): void
    {
        $this->abrirCaja();
        $poco = $this->vender(['items' => [['producto_id' => $this->clavo->id, 'cantidad' => 199]], 'pagos' => [['medio' => 'efectivo', 'monto' => 19.9]]]);
        $mucho = $this->vender(['items' => [['producto_id' => $this->clavo->id, 'cantidad' => 200]], 'pagos' => [['medio' => 'efectivo', 'monto' => 16]]]);

        $this->assertSame(19.9, $poco->total);
        $this->assertSame(16.0, $mucho->total);
    }

    public function test_metros_con_decimales_si_unidades_enteras_no(): void
    {
        $this->abrirCaja();
        $v = $this->vender(['items' => [['producto_id' => $this->cable->id, 'cantidad' => 2.75]], 'pagos' => [['medio' => 'efectivo', 'monto' => 5.5]]]);
        $this->assertSame(97.25, $this->cable->fresh()->stock);
        $this->assertSame(5.5, $v->total);

        $this->fallaCon('Cantidad no válida', fn () => $this->vender(['items' => [['producto_id' => $this->clavo->id, 'cantidad' => 1.5]],
            'pagos' => [['medio' => 'efectivo', 'monto' => 1]]]));
    }

    public function test_el_codigo_de_barras_de_la_caja_agrega_la_presentacion(): void
    {
        Livewire::actingAs($this->operador)->test(Vender::class)
            ->call('escanear', '7751009')
            ->assertSet('carrito.0.presentacion_id', (string) $this->caja->id)
            ->call('escanear', '7751009')
            ->assertSet('carrito.0.cantidad', '2')
            ->call('escanear', '7751001')
            ->assertCount('carrito', 2);
    }

    public function test_la_busqueda_encuentra_por_marca_medida_y_ubicacion(): void
    {
        $this->abrirCaja();
        foreach (['ACEROS', 'P3-B'] as $texto) {
            Livewire::actingAs($this->operador)->test(Vender::class)->set('buscar', $texto)->assertSee('CLAVO 2"');
        }
    }

    public function test_la_cotizacion_no_toca_stock_y_se_numera_por_empresa(): void
    {
        $s = app(CotizacionService::class);
        $a = $s->crear($this->empresa, $this->operador, ['items' => [['producto_id' => $this->clavo->id, 'presentacion_id' => $this->caja->id, 'cantidad' => 10]]]);
        $b = $s->crear($this->empresa, $this->operador, ['items' => [['producto_id' => $this->cable->id, 'cantidad' => 500]], 'dias' => 3]);

        $this->assertSame([1, 2], [$a->numero, $b->numero]);
        $this->assertSame('COT-000002', $b->numeroInterno());
        $this->assertSame(80.0, $a->total);
        $this->assertSame(500.0, $this->clavo->fresh()->stock, 'Cotizar no reserva stock.');
        $this->assertSame(today()->addDays(3)->toDateString(), $b->vence->toDateString());
        $this->assertTrue($b->convertible(), 'Se cotiza aunque no haya stock.');
    }

    public function test_convertir_la_cotizacion_cobra_lo_cotizado_avisa_el_cambio_de_precio_y_revisa_stock(): void
    {
        $s = app(CotizacionService::class);
        $c = $s->crear($this->empresa, $this->operador, ['items' => [['producto_id' => $this->clavo->id, 'cantidad' => 100]]]);
        $this->clavo->update(['precio' => 0.12]);
        $this->assertCount(1, $s->preciosCambiados($c));

        $this->abrirCaja();
        $v = $this->vender(['cotizacion_id' => $c->id, 'items' => [['producto_id' => $this->cable->id, 'cantidad' => 1]], 'pagos' => [['medio' => 'efectivo', 'monto' => 10]]]);

        $this->assertSame(10.0, $v->total, 'Se cobra el precio cotizado y las líneas de la cotización, no las del navegador.');
        $this->assertSame($c->id, $v->cotizacion_id);
        $this->assertSame('convertida', $c->fresh()->estado);
        $this->assertSame(400.0, $this->clavo->fresh()->stock);

        $this->fallaCon('ya se vendió', fn () => $this->vender(['cotizacion_id' => $c->id, 'pagos' => [['medio' => 'efectivo', 'monto' => 10]]]));

        $sinStock = $s->crear($this->empresa, $this->operador, ['items' => [['producto_id' => $this->cable->id, 'cantidad' => 500]]]);
        $this->fallaCon('Stock insuficiente', fn () => $this->vender(['cotizacion_id' => $sinStock->id, 'pagos' => [['medio' => 'efectivo', 'monto' => 1000]]]));
        $this->assertSame('vigente', $sinStock->fresh()->estado);
    }

    public function test_una_cotizacion_vencida_o_de_otra_empresa_no_se_vende(): void
    {
        $c = app(CotizacionService::class)->crear($this->empresa, $this->operador, ['items' => [['producto_id' => $this->clavo->id, 'cantidad' => 1]]]);
        $c->update(['vence' => today()->subDay()]);
        $this->abrirCaja();
        $this->fallaCon('venció', fn () => $this->vender(['cotizacion_id' => $c->id, 'pagos' => [['medio' => 'efectivo', 'monto' => 1]]]));

        $otra = $this->empresaLista('20000000010', 'Otra SAC');
        $ajena = Cotizacion::create(['empresa_id' => $otra->id, 'user_id' => $this->dueno->id, 'numero' => 1, 'vence' => today()->addDay(), 'subtotal' => 1, 'total' => 1]);
        $this->fallaCon('no existe', fn () => $this->vender(['cotizacion_id' => $ajena->id, 'pagos' => [['medio' => 'efectivo', 'monto' => 1]]]));
    }

    public function test_cotizacion_desde_el_punto_de_venta_y_su_pdf_solo_para_su_empresa(): void
    {
        Livewire::actingAs($this->operador)->test(Vender::class)
            ->call('agregar', $this->clavo->id)->set('diasCotizacion', 5)->call('guardarCotizacion')
            ->assertSet('carrito', [])->assertSee('COT-000001');
        $c = Cotizacion::firstOrFail();
        $this->assertSame(1, $c->items()->count());

        $this->actingAs($this->operador)->get(route('app.pos.cotizacion.pdf', $c))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $intruso = User::factory()->create(['rol' => 'cliente']);
        $this->actingAs($intruso)->get(route('app.pos.cotizacion.pdf', $c))->assertStatus(302);
        $this->cuenta->usuarios()->attach($intruso->id, ['rol' => 'empresa']);
        $this->actingAs($intruso)->get(route('app.pos.cotizacion.pdf', $c))->assertNotFound();
    }

    public function test_boleta_al_credito_no_se_permite(): void
    {
        $this->abrirCaja();
        $this->fallaCon('solo se vende con factura', fn () => $this->vender(['forma_pago' => 'credito', 'cuotas' => [['monto' => 0.1, 'fecha_pago' => today()->addMonth()->toDateString()]],
            'items' => [['producto_id' => $this->clavo->id, 'cantidad' => 1]]]));
    }

    public function test_factura_al_credito_con_cuotas_y_abonos_que_entran_a_la_caja(): void
    {
        $turno = $this->abrirCaja();
        $base = ['documento' => '01', 'forma_pago' => 'credito', 'cliente' => self::RUC_CLIENTE,
            'items' => [['producto_id' => $this->clavo->id, 'presentacion_id' => $this->caja->id, 'cantidad' => 5]]];

        $this->fallaCon('deben sumar el total', fn () => $this->vender($base + ['cuotas' => [['monto' => 30, 'fecha_pago' => today()->addMonth()->toDateString()]]]));

        $v = $this->vender($base + ['cuotas' => [
            ['monto' => 20, 'fecha_pago' => today()->addMonth()->toDateString()],
            ['monto' => 20, 'fecha_pago' => today()->addMonths(2)->toDateString()],
        ]]);

        $this->assertSame('credito', $v->forma_pago);
        $this->assertSame(40.0, $v->saldo);
        $this->assertSame(0, $v->pagos()->count());
        $this->assertSame('credito', $v->comprobante->forma_pago);
        $this->assertSame(2, $v->comprobante->cuotas()->count());

        $abonos = app(AbonoService::class);
        $abonos->registrar($v, $this->operador, 'efectivo', 15);
        $this->assertSame(25.0, $v->fresh()->saldo);
        $this->fallaCon('no superar el saldo', fn () => $abonos->registrar($v, $this->operador, 'yape', 30));
        $abonos->registrar($v, $this->operador, 'yape', 25, '123');
        $this->assertSame(0.0, $v->fresh()->saldo);
        $this->assertSame(2, Abono::count());

        $esperado = app(CajaService::class)->esperado($turno->fresh());
        $this->assertSame(115.0, $esperado['efectivo']);
        $this->assertSame(25.0, $esperado['yape']);
    }

    public function test_ingreso_manual_suma_stock_en_unidad_base_y_promedia_el_costo(): void
    {
        $ingreso = app(IngresoService::class)->registrar($this->empresa, $this->dueno, [
            'proveedor' => ['ruc' => '20999999991', 'razon_social' => 'PROVEEDOR SAC'], 'documento' => 'GR 001-55',
            'lineas' => [['producto_id' => $this->clavo->id, 'presentacion_id' => $this->caja->id, 'cantidad' => 5, 'costo_unitario' => 7.5]],
        ]);

        $p = $this->clavo->fresh();
        $this->assertSame(1000.0, $p->stock);
        $this->assertEqualsWithDelta(0.0625, $p->costo, 0.0001);
        $this->assertSame(37.5, $ingreso->total);
        $this->assertSame('PROVEEDOR SAC', $ingreso->proveedor->razon_social);
    }

    public function test_el_operador_no_ingresa_mercaderia(): void
    {
        $this->fallaCon('no puede ingresar', fn () => app(IngresoService::class)->registrar($this->empresa, $this->operador,
            ['lineas' => [['producto_id' => $this->clavo->id, 'cantidad' => 1, 'costo_unitario' => 1]]]));
    }

    private function compraDescargada(string $ruc = '20999999991'): LoteItem
    {
        $lote = Lote::create(['user_id' => $this->dueno->id, 'empresa_id' => $this->empresa->id, 'ruc' => $this->empresa->ruc, 'periodo' => '202612', 'estado' => 'completado']);
        $item = LoteItem::create(['lote_id' => $lote->id, 'ruc_emisor' => $ruc, 'razon_social_emisor' => 'PROVEEDOR SAC', 'tipo_comprobante' => '01',
            'serie' => 'F001', 'correlativo' => '55', 'fecha_emision' => '2026-12-10', 'total' => 118, 'estado' => 'ok']);
        Storage::disk('local')->put($item->archivo('xml'), self::xml($ruc));

        return $item;
    }

    public function test_ingreso_desde_una_compra_recuerda_el_producto_del_proveedor_y_no_se_repite(): void
    {
        $s = app(IngresoService::class);
        $item = $this->compraDescargada();

        $propuesta = $s->propuesta($this->empresa, $item);
        $this->assertCount(2, $propuesta);
        $this->assertSame('CLV-2', $propuesta[0]['codigo']);
        $this->assertNull($propuesta[0]['producto_id']);
        $this->assertSame('CABLE MELLIZO 2X14', $propuesta[1]['codigo'], 'Sin código del proveedor se usa la descripción.');

        $s->registrar($this->empresa, $this->dueno, ['lote_item_id' => $item->id, 'lineas' => [
            ['producto_id' => $this->clavo->id, 'presentacion_id' => $this->caja->id, 'cantidad' => 3, 'costo_unitario' => 6, 'codigo_proveedor' => 'CLV-2'],
            ['producto_id' => '', 'cantidad' => 10, 'costo_unitario' => 1, 'codigo_proveedor' => 'CABLE MELLIZO 2X14'],
        ]]);

        $this->assertSame(800.0, $this->clavo->fresh()->stock);
        $this->assertSame(1, ProveedorProducto::count());
        $this->assertSame('F001-55', Ingreso::first()->documento);

        $this->fallaCon('ya se ingresó', fn () => $s->registrar($this->empresa, $this->dueno, ['lote_item_id' => $item->id,
            'lineas' => [['producto_id' => $this->clavo->id, 'cantidad' => 1, 'costo_unitario' => 1]]]));

        // La próxima compra del mismo proveedor ya viene relacionada.
        $otra = $this->compraDescargada();
        $this->assertSame($this->clavo->id, $s->propuesta($this->empresa, $otra)[0]['producto_id']);
        $this->assertSame($this->caja->id, $s->propuesta($this->empresa, $otra)[0]['presentacion_id']);
    }

    public function test_pantalla_de_almacen_desde_compras_con_aviso_ssco(): void
    {
        $item = $this->compraDescargada('20888888881');
        SscoSujeto::create(['lista' => 'ssco', 'ruc' => '20888888881', 'razon_social' => 'PROVEEDOR SAC', 'activo' => true]);

        Livewire::actingAs($this->dueno)->test(Almacen::class, ['compra' => $item->id])
            ->assertSet('formulario', true)->assertSee('lista SSCO')->assertSee('CABLE MELLIZO 2X14')
            ->call('crearProducto', 1)
            ->set('lineas.0.producto_id', (string) $this->clavo->id)
            ->set('lineas.0.presentacion_id', (string) $this->caja->id)
            ->call('guardar')->assertSet('formulario', false)->assertSee('Ingreso registrado');

        $nuevo = Producto::where('descripcion', 'Cable mellizo 2x14')->firstOrFail();
        $this->assertSame('MTR', $nuevo->unidad);
        $this->assertSame(50.0, $nuevo->stock);
        $this->assertSame(800.0, $this->clavo->fresh()->stock);

        Livewire::actingAs($this->dueno)->test(Almacen::class, ['compra' => $item->id])->assertSet('formulario', false)->assertSee('ya se ingresó');
    }

    public function test_la_compra_de_otra_empresa_no_se_ingresa(): void
    {
        $item = $this->compraDescargada();
        $otra = $this->empresaLista('20000000010', 'Otra SAC');
        $this->fallaCon('no existe', fn () => app(IngresoService::class)->propuesta($otra, app(IngresoService::class)->compra($otra, $item->id)));
    }

    public function test_productos_guarda_presentaciones_y_precios_por_mayor_sin_repetir_codigos(): void
    {
        Livewire::actingAs($this->dueno)->test(Productos::class)
            ->call('editar', $this->cable->id)
            ->call('agregarPresentacion')
            ->set('form.presentaciones.0.nombre', 'Rollo 100 m')->set('form.presentaciones.0.factor', '100')
            ->set('form.presentaciones.0.precio', '180')->set('form.presentaciones.0.codigo_barras', '7751001')
            ->call('guardar')->assertHasErrors('form.presentaciones.0.codigo_barras')
            ->set('form.presentaciones.0.codigo_barras', '7751111')
            ->call('agregarMayor')->set('form.mayor.0.desde', '50')->set('form.mayor.0.precio', '1.80')
            ->set('form.ubicacion', 'P1-A')
            ->call('guardar')->assertHasNoErrors();

        $c = $this->cable->fresh();
        $this->assertSame('P1-A', $c->ubicacion);
        $this->assertSame(100.0, $c->presentaciones()->first()->factor);
        $this->assertSame(1.8, $c->precioPara(60));
        $this->assertSame(2.0, $c->precioPara(10));
    }

    public function test_el_rubro_se_cambia_en_cuentas_de_prueba_y_queda_fijo_con_el_primer_comprobante_real(): void
    {
        $servicio = app(\App\Services\Facturacion\EmpresaService::class);

        // Sin POS en el plan ni marca de prueba: no puede pasar a otro rubro.
        try {
            $servicio->cambiarPos($this->empresa, 'market');
            $this->fail('Debió exigir un plan con punto de venta.');
        } catch (\RuntimeException) {
        }

        // Cuenta de prueba: cambia libremente mientras solo emita en beta.
        $this->cuenta->update(['prueba_pos' => true]);
        $this->abrirCaja();
        $this->vender(['items' => [['producto_id' => $this->clavo->id, 'cantidad' => 1]], 'pagos' => [['medio' => 'efectivo', 'monto' => 1]]]);
        $servicio->cambiarPos($this->empresa->fresh(), 'market');
        $this->assertSame('market', $this->empresa->fresh()->pos_tipo);

        // Primer comprobante real: el rubro queda fijo.
        \App\Models\Comprobante::query()->update(['ambiente' => 'produccion']);
        $this->assertNotNull($servicio->motivoRubroFijo($this->empresa->fresh()));
        try {
            $servicio->cambiarPos($this->empresa->fresh(), 'ferreteria');
            $this->fail('Debió quedar fijo.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('comprobantes reales', $e->getMessage());
        }
        $this->assertSame('market', $this->empresa->fresh()->pos_tipo);

        Livewire::actingAs($this->dueno)->test(\App\Livewire\Empresas\Configurar::class, ['empresa' => $this->empresa->fresh()])
            ->call('ir', 'venta')->assertSee('ya no se puede cambiar')
            ->set('pos_tipo', 'ninguno')->call('guardarPos')->assertHasErrors('pos_tipo');

        // Una empresa que solo facturaba («Ninguno») sí puede elegir su rubro aunque tenga comprobantes reales.
        $this->empresa->update(['pos_tipo' => 'ninguno']);
        $servicio->cambiarPos($this->empresa->fresh(), 'ferreteria');
        $this->assertSame('ferreteria', $this->empresa->fresh()->pos_tipo);

        // Quitar la marca de prueba devuelve la regla del plan.
        $this->cuenta->update(['prueba_pos' => false]);
        $this->assertFalse($this->cuenta->fresh()->permitePos());
    }

    private static function xml(string $ruc): string
    {
        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"
  xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"
  xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">
  <cbc:ID>F001-00000055</cbc:ID>
  <cbc:IssueDate>2026-12-10</cbc:IssueDate>
  <cbc:InvoiceTypeCode listID="0101">01</cbc:InvoiceTypeCode>
  <cbc:DocumentCurrencyCode>PEN</cbc:DocumentCurrencyCode>
  <cac:AccountingSupplierParty><cac:Party>
    <cac:PartyIdentification><cbc:ID schemeID="6">{$ruc}</cbc:ID></cac:PartyIdentification>
    <cac:PartyLegalEntity><cbc:RegistrationName>PROVEEDOR SAC</cbc:RegistrationName></cac:PartyLegalEntity>
  </cac:Party></cac:AccountingSupplierParty>
  <cac:AccountingCustomerParty><cac:Party>
    <cac:PartyIdentification><cbc:ID schemeID="6">20000000001</cbc:ID></cac:PartyIdentification>
    <cac:PartyLegalEntity><cbc:RegistrationName>FERRETERIA DEMO SAC</cbc:RegistrationName></cac:PartyLegalEntity>
  </cac:Party></cac:AccountingCustomerParty>
  <cac:TaxTotal><cbc:TaxAmount currencyID="PEN">18.00</cbc:TaxAmount></cac:TaxTotal>
  <cac:LegalMonetaryTotal><cbc:PayableAmount currencyID="PEN">118.00</cbc:PayableAmount></cac:LegalMonetaryTotal>
  <cac:InvoiceLine>
    <cbc:ID>1</cbc:ID>
    <cbc:InvoicedQuantity unitCode="BX">3</cbc:InvoicedQuantity>
    <cbc:LineExtensionAmount currencyID="PEN">18.00</cbc:LineExtensionAmount>
    <cac:Item><cbc:Description>CLAVO DE 2 PULGADAS CAJA</cbc:Description><cac:SellersItemIdentification><cbc:ID>CLV-2</cbc:ID></cac:SellersItemIdentification></cac:Item>
    <cac:Price><cbc:PriceAmount currencyID="PEN">6.00</cbc:PriceAmount></cac:Price>
  </cac:InvoiceLine>
  <cac:InvoiceLine>
    <cbc:ID>2</cbc:ID>
    <cbc:InvoicedQuantity unitCode="MTR">50</cbc:InvoicedQuantity>
    <cbc:LineExtensionAmount currencyID="PEN">82.00</cbc:LineExtensionAmount>
    <cac:Item><cbc:Description>Cable mellizo 2x14</cbc:Description></cac:Item>
    <cac:Price><cbc:PriceAmount currencyID="PEN">1.64</cbc:PriceAmount></cac:Price>
  </cac:InvoiceLine>
</Invoice>
XML;
    }
}
