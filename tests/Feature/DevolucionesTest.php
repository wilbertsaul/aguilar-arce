<?php

namespace Tests\Feature;

use App\Jobs\EnviarComprobante;
use App\Livewire\Catalogo\Productos;
use App\Livewire\Pos\Caja as CajaPantalla;
use App\Livewire\Pos\Reportes;
use App\Livewire\Pos\Vender;
use App\Livewire\Pos\Ventas as VentasPantalla;
use App\Models\Devolucion;
use App\Services\Pos\DevolucionService;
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

class DevolucionesTest extends TestCase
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
        // Cada usuario abre una caja libre (el dueño y el operador pueden tener la suya).
        $caja = app(CajaService::class)->cajas($this->empresa)->first(fn ($c) => ! \App\Models\CajaTurno::where('abierta_caja_id', $c->id)->exists())
            ?? $this->empresa->cajas()->create(['nombre' => 'Caja '.($this->empresa->cajas()->count() + 1)]);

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

    private const RUC_CLIENTE = ['tipo_doc' => '6', 'num_doc' => '20100070970', 'nombre' => 'CLIENTE SAC', 'direccion' => 'AV. SOL 1'];

    private function aceptar(Venta $v): Venta
    {
        $v->comprobante->forceFill(['estado' => 'aceptado'])->save();

        return $v->fresh(['comprobante']);
    }

    private function devolver(Venta $v, array $d, ?User $user = null): Devolucion
    {
        return app(DevolucionService::class)->registrar($v->fresh(), $user ?? $this->dueno, $d + ['motivo' => 'Prueba']);
    }

    public function test_anular_venta_con_boleta_aceptada_emite_nota_de_credito_repone_stock_y_devuelve_de_la_caja(): void
    {
        $this->abrirCaja();
        $turno = $this->abrirCaja($this->dueno);
        $v = $this->aceptar($this->vender());
        $cupo = app(CupoService::class)->disponible($this->cuenta, 'comprobantes');

        $d = $this->devolver($v, ['tipo' => 'anulacion']);

        $v->refresh();
        $this->assertSame('anulada', $v->estado);
        $this->assertSame(17.5, $v->devuelto);
        $this->assertSame(17.5, $d->monto);
        $this->assertSame(17.5, $d->reembolso);
        $this->assertSame($turno->id, $d->turno_id);
        $this->assertSame(10.0, $this->arroz->fresh()->stock);
        $this->assertSame(2.0, $this->aceite->fresh()->stock);

        $nc = $d->comprobante;
        $this->assertSame('07', $nc->tipo_doc);
        $this->assertSame('BC01', $nc->serie);
        $this->assertSame('01', $nc->motivo_codigo);
        $this->assertSame($v->comprobante_id, $nc->afectado_id);
        $this->assertSame(17.5, (float) $nc->total);
        $this->assertSame($cupo - 1, app(CupoService::class)->disponible($this->cuenta, 'comprobantes'));

        // El reembolso sale de la caja del dueño; la caja del operador conserva la venta.
        $this->assertSame(100 - 17.5, app(CajaService::class)->esperado($turno->fresh())['efectivo']);
        $this->assertSame(117.5, app(CajaService::class)->esperado($v->turno)['efectivo']);

        $this->fallaCon('ya está anulada', fn () => $this->devolver($v, ['tipo' => 'anulacion']));
    }

    public function test_devolucion_parcial_por_item_y_luego_el_resto(): void
    {
        $this->abrirCaja();
        $this->abrirCaja($this->dueno);
        $v = $this->aceptar($this->vender());
        $arroz = $v->items->firstWhere('producto_id', $this->arroz->id);
        $aceite = $v->items->firstWhere('producto_id', $this->aceite->id);

        $this->fallaCon('solo quedan 2', fn () => $this->devolver($v, ['tipo' => 'devolucion', 'lineas' => [$arroz->id => 3]]));
        $this->fallaCon('Indica qué productos', fn () => $this->devolver($v, ['tipo' => 'devolucion', 'lineas' => []]));

        $d = $this->devolver($v, ['tipo' => 'devolucion', 'lineas' => [$arroz->id => 1], 'medio' => 'yape']);
        $this->assertSame(4.5, $d->monto);
        $this->assertSame('07', $d->comprobante->motivo_codigo);
        $this->assertSame(4.5, (float) $d->comprobante->total);
        $this->assertSame(9.0, $this->arroz->fresh()->stock);
        $v->refresh();
        $this->assertSame('cobrada', $v->estado);
        $this->assertSame('Devolución parcial', $v->estadoNombre());
        $this->assertSame(13.0, $v->porDevolver());

        // El resto: ya hubo una devolución, así que la nota es por ítem (07) y la venta queda anulada.
        $d2 = $this->devolver($v, ['tipo' => 'anulacion']);
        $this->assertSame(13.0, $d2->monto);
        $this->assertSame('07', $d2->comprobante->motivo_codigo);
        $this->assertSame([1.0, 1.0], $d2->items->pluck('cantidad')->all());
        $this->assertSame('anulada', $v->fresh()->estado);
        $this->assertSame(10.0, $this->arroz->fresh()->stock);
        $this->assertSame(2.0, $this->aceite->fresh()->stock);
        $this->assertSame(17.5, (float) Devolucion::sum('monto'));
    }

    public function test_sin_reponer_stock_y_sin_caja_no_hay_reembolso(): void
    {
        $this->abrirCaja();
        $v = $this->aceptar($this->vender());
        $aceite = $v->items->firstWhere('producto_id', $this->aceite->id);

        $this->fallaCon('Abre tu caja', fn () => $this->devolver($v, ['tipo' => 'devolucion', 'lineas' => [$aceite->id => 1]]));
        $this->assertSame(0, Devolucion::count());
        $this->assertSame(0, Comprobante::where('tipo_doc', '07')->count());

        $this->abrirCaja($this->dueno, 5);
        $this->fallaCon('No hay tanto efectivo', fn () => $this->devolver($v, ['tipo' => 'devolucion', 'lineas' => [$aceite->id => 1]]));

        $this->devolver($v, ['tipo' => 'devolucion', 'lineas' => [$aceite->id => 1], 'medio' => 'tarjeta', 'repone_stock' => false]);
        $this->assertSame(1.0, $this->aceite->fresh()->stock);
    }

    public function test_comprobante_pendiente_bloquea_y_rechazado_se_anula_sin_nota(): void
    {
        $this->abrirCaja();
        $this->abrirCaja($this->dueno);
        $v = $this->vender();

        $this->fallaCon('SUNAT aún no acepta', fn () => $this->devolver($v, ['tipo' => 'anulacion']));

        $v->comprobante->forceFill(['estado' => 'rechazado'])->save();
        $d = $this->devolver($v, ['tipo' => 'anulacion']);
        $this->assertNull($d->comprobante_id);
        $this->assertSame('anulada', $v->fresh()->estado);
        $this->assertSame(0, Comprobante::where('tipo_doc', '07')->count());
    }

    public function test_solo_el_dueno_o_el_administrador_devuelven(): void
    {
        $this->abrirCaja();
        $v = $this->aceptar($this->vender());

        $this->fallaCon('Solo el dueño o el administrador', fn () => $this->devolver($v, ['tipo' => 'anulacion'], $this->operador));

        Livewire::actingAs($this->operador)->withQueryParams(['empresa' => $this->empresa->id])->test(VentasPantalla::class)
            ->assertDontSee('Anular o devolver')->assertDontSee('Reportes');
    }

    public function test_venta_al_credito_rebaja_primero_el_saldo(): void
    {
        $this->abrirCaja();
        $this->abrirCaja($this->dueno);
        $v = $this->aceptar($this->vender(['documento' => '01', 'forma_pago' => 'credito', 'cliente' => self::RUC_CLIENTE, 'pagos' => [],
            'cuotas' => [['monto' => 17.5, 'fecha_pago' => today()->addMonth()->toDateString()]]]));
        app(\App\Services\Pos\AbonoService::class)->registrar($v, $this->operador, 'efectivo', 10);

        $d = $this->devolver($v, ['tipo' => 'anulacion']);

        $this->assertSame(7.5, $d->a_saldo);
        $this->assertSame(10.0, $d->reembolso);
        $this->assertSame('FC01', $d->comprobante->serie);
        $this->assertSame(0.0, $v->fresh()->saldo);
    }

    public function test_pantalla_de_ventas_anula_y_reportes_muestran_lo_neto(): void
    {
        $this->abrirCaja();
        $this->abrirCaja($this->dueno);
        $v1 = $this->aceptar($this->vender());
        $v2 = $this->aceptar($this->vender(['items' => [['producto_id' => $this->arroz->id, 'cantidad' => 2]], 'pagos' => [['medio' => 'efectivo', 'monto' => 9]]]));

        $lw = Livewire::actingAs($this->dueno)->withQueryParams(['empresa' => $this->empresa->id])->test(VentasPantalla::class)
            ->assertSee('Anular o devolver')
            ->call('abrirDevolucion', $v2->id)->assertSee('Anular o devolver '.$v2->numeroInterno())
            ->set('tipoDev', 'anulacion')->assertSee('S/ 9.00')
            ->call('confirmarDevolucion')->assertHasErrors('motivo')
            ->set('motivoDev', 'Se cobró dos veces')->call('confirmarDevolucion')
            ->assertSet('devolverId', null)->assertSee('Venta anulada por S/ 9.00')->assertSee('Anulada');
        $this->assertSame('anulada', $v2->fresh()->estado);

        // Arroz: costo 3. Venta 1: 2 arroz (9) + 1 aceite (8.5, sin costo). La venta 2 se anuló.
        Livewire::actingAs($this->dueno)->withQueryParams(['empresa' => $this->empresa->id])->test(Reportes::class)
            ->assertSee('Reportes de ventas')
            ->assertSee('26.50')      // vendido
            ->assertSee('17.50')      // neto
            ->assertSee('11.50')      // ganancia: 17.5 − 6
            ->assertSee('ARROZ 1 KG')
            ->call('descargar', 'productos')->assertFileDownloaded();

        // El operador no administra ninguna empresa: no ve reportes.
        Livewire::actingAs($this->operador)->test(Reportes::class)->assertSee('son para el dueño o el administrador');
    }
}
