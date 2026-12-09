<?php

namespace Tests\Feature;

use App\Jobs\EnviarComprobante;
use App\Livewire\Ventas\Emitir;
use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Models\Empresa;
use App\Models\Plan;
use App\Models\User;
use App\Services\CupoService;
use App\Services\Facturacion\CalculoVenta;
use App\Services\Facturacion\CertificadoService;
use App\Services\Facturacion\EmisionService;
use App\Services\Facturacion\EmpresaService;
use App\Services\Facturacion\EnvioSunat;
use App\Services\Facturacion\SeeFactory;
use App\Services\SuscripcionService;
use Greenter\Model\Response\BillResult;
use Greenter\Model\Response\CdrResponse;
use Greenter\Model\Response\Error;
use Greenter\See;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/** Fase 4: emisión de comprobantes. Greenter simulado: nunca se llama a SUNAT. */
class VentasTest extends TestCase
{
    use RefreshDatabase;

    private Cuenta $cuenta;

    private Empresa $empresa;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Bus::fake([EnviarComprobante::class]);

        $user = User::factory()->create(['rol' => 'cliente']);
        $this->cuenta = Cuenta::create(['owner_user_id' => $user->id, 'nombre' => 'X', 'fact_tipo_doc' => '1', 'fact_num_doc' => '12345678', 'fact_nombre' => 'X']);
        $this->cuenta->usuarios()->attach($user->id, ['rol' => 'dueno']);
        $plan = Plan::create(['nombre' => 'B', 'slug' => 'f', 'tipo' => 'facturacion', 'periodicidad' => 'mensual', 'consultas' => 0,
            'precio' => 59, 'max_empresas' => 1, 'cupo_comprobantes' => 5, 'cupo_consultas_doc' => 5]);
        app(SuscripcionService::class)->activar($user->id, $plan->id, null, $this->cuenta->id);

        $this->empresa = app(EmpresaService::class)->crear($this->cuenta, ['ruc' => '20000000001', 'razon_social' => 'Empresa Demo SAC']);
        $this->empresa->update([
            'direccion' => 'AV. DEMO 123', 'ubigeo' => '080101', 'departamento' => 'CUSCO', 'provincia' => 'CUSCO', 'distrito' => 'CUSCO',
            'sol_usuario' => 'MODDATOS', 'sol_clave' => 'moddatos',
        ]);
        $this->empresa->update(app(CertificadoService::class)->generarPrueba($this->empresa));
        $this->empresa->refresh();
    }

    private function dueno(): User
    {
        return $this->cuenta->owner;
    }

    private function datos(array $cambios = []): array
    {
        return array_replace_recursive([
            'tipo_doc' => '03', 'serie' => 'BP01', 'moneda' => 'PEN', 'forma_pago' => 'contado',
            'cliente' => ['tipo_doc' => '1', 'num_doc' => '12345678', 'nombre' => 'Juan Pérez'],
            'items' => [['descripcion' => 'Consulta', 'unidad' => 'ZZ', 'cantidad' => 2, 'precio_unitario' => 59, 'afectacion' => '10']],
        ], $cambios);
    }

    private function emitir(array $cambios = []): Comprobante
    {
        return app(EmisionService::class)->emitir($this->empresa, $this->dueno(), $this->datos($cambios));
    }

    private function disponibles(): int
    {
        return app(CupoService::class)->disponible($this->cuenta, 'comprobantes');
    }

    /** Simula la respuesta de SUNAT. $cdr: código del CDR; $error: [código, mensaje] o 'red'. */
    private function simularSunat(?string $cdr = '0', array|string|null $error = null): void
    {
        $see = Mockery::mock(See::class);
        $factory = Mockery::mock(\Greenter\Factory\FeFactory::class);
        $factory->shouldReceive('getLastXml')->andReturn('<Invoice><ds:DigestValue>HASH123=</ds:DigestValue></Invoice>');
        $see->shouldReceive('getFactory')->andReturn($factory);

        if ($error === 'red') {
            $see->shouldReceive('send')->andThrow(new RuntimeException('timeout'));
        } elseif ($error) {
            $see->shouldReceive('send')->andReturn((new BillResult)->setSuccess(false)->setError((new Error)->setCode($error[0])->setMessage($error[1])));
        } else {
            $see->shouldReceive('send')->andReturn((new BillResult)->setSuccess(true)->setCdrZip('ZIP')
                ->setCdrResponse((new CdrResponse)->setCode($cdr)->setDescription('Respuesta '.$cdr)->setNotes($cdr === '4252' ? ['4252 - observación'] : [])));
        }

        $this->mock(SeeFactory::class, fn ($m) => $m->shouldReceive('make')->andReturn($see));
    }

    private function enviar(Comprobante $c): Comprobante
    {
        return app(EnvioSunat::class)->enviar($c);
    }

    private function fallaCon(string $campo, callable $fn): void
    {
        try {
            $fn();
            $this->fail("Debió fallar en {$campo}.");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($campo, $e->errors(), json_encode($e->errors()));
        }
    }

    public function test_calculo_con_igv_exonerado_e_inafecto(): void
    {
        $t = CalculoVenta::totales([
            ['cantidad' => 2, 'precio_unitario' => 59, 'afectacion' => '10'],
            ['cantidad' => 1, 'precio_unitario' => 10, 'afectacion' => '20'],
            ['cantidad' => 3, 'precio_unitario' => 1.5, 'afectacion' => '30'],
        ]);

        $this->assertSame(100.0, $t['op_gravadas']);
        $this->assertSame(18.0, $t['igv']);
        $this->assertSame(10.0, $t['op_exoneradas']);
        $this->assertSame(4.5, $t['op_inafectas']);
        $this->assertSame(132.5, $t['total']);
    }

    public function test_emitir_consume_cupo_reserva_numero_y_encola_el_envio(): void
    {
        $c = $this->emitir();

        $this->assertSame('BP01-1', $c->numeroCompleto());
        $this->assertSame('pendiente', $c->estado);
        $this->assertSame(118.0, $c->total);
        $this->assertSame(4, $this->disponibles());
        $this->assertSame(2, $this->emitir()->numero);
        $this->assertDatabaseHas('clientes', ['empresa_id' => $this->empresa->id, 'num_doc' => '12345678', 'nombre' => 'JUAN PÉREZ']);
        Bus::assertDispatched(EnviarComprobante::class, 2);
    }

    public function test_aceptado_guarda_xml_cdr_y_habilita_produccion_por_beta(): void
    {
        $c = $this->emitir();
        $this->simularSunat('0');

        $c = $this->enviar($c);

        $this->assertSame('aceptado', $c->estado);
        $this->assertSame('HASH123=', $c->hash);
        $this->assertSame(1, $c->intentos);
        Storage::disk('local')->assertExists($c->xml_path);
        Storage::disk('local')->assertExists($c->cdr_path);
        $this->assertNotNull($this->empresa->fresh()->beta_aceptado_at);

        // Ya aceptado: no se vuelve a enviar.
        $this->assertSame(1, $this->enviar($c)->intentos);
    }

    public function test_observaciones_son_validas(): void
    {
        $c = $this->emitir();
        $this->simularSunat('4252');

        $c = $this->enviar($c);
        $this->assertSame('observado', $c->estado);
        $this->assertTrue($c->esValido());
        $this->assertStringContainsString('4252', $c->sunat_notas);
    }

    public function test_rechazo_no_devuelve_cupo_ni_se_reintenta(): void
    {
        $c = $this->emitir();
        $this->simularSunat(error: ['2017', 'El número de documento de identidad del receptor debe ser RUC']);

        $c = $this->enviar($c);

        $this->assertSame('rechazado', $c->estado);
        $this->assertSame(4, $this->disponibles());
        $this->artisan('facturacion:reintentar', ['--minutos' => 0])->assertSuccessful();
        $this->assertSame(1, $c->fresh()->intentos);
    }

    public function test_sin_respuesta_queda_en_error_y_el_reintento_lo_envia_con_el_mismo_numero(): void
    {
        $c = $this->emitir();
        $this->simularSunat(error: 'red');
        $c = $this->enviar($c);
        $this->assertSame('error', $c->estado);

        $this->simularSunat('0');
        $this->artisan('facturacion:reintentar', ['--minutos' => 0])->assertSuccessful();

        $c->refresh();
        $this->assertSame('aceptado', $c->estado);
        $this->assertSame('BP01-1', $c->numeroCompleto());
        $this->assertSame(2, $c->intentos);
    }

    public function test_error_de_clave_sol_es_reintentable(): void
    {
        $c = $this->emitir();
        $this->simularSunat(error: ['0102', 'Usuario o contraseña incorrectos']);

        $this->assertSame('error', $this->enviar($c)->estado);
    }

    public function test_factura_necesita_ruc_valido_del_cliente(): void
    {
        $this->fallaCon('cliente.num_doc', fn () => $this->emitir(['tipo_doc' => '01', 'serie' => 'FP01']));
        $this->fallaCon('cliente.num_doc', fn () => $this->emitir(['tipo_doc' => '01', 'serie' => 'FP01',
            'cliente' => ['tipo_doc' => '6', 'num_doc' => '20000000002', 'nombre' => 'X']]));

        $c = $this->emitir(['tipo_doc' => '01', 'serie' => 'FP01', 'cliente' => ['tipo_doc' => '6', 'num_doc' => '20100070970', 'nombre' => 'Cliente SA']]);
        $this->assertSame('FP01-1', $c->numeroCompleto());
    }

    public function test_boleta_anonima_hasta_700_y_sin_gastar_cupo_ni_numero_si_falla(): void
    {
        $anonimo = ['cliente' => ['tipo_doc' => '0', 'num_doc' => '00000000', 'nombre' => 'CLIENTES VARIOS']];

        $this->fallaCon('cliente.num_doc', fn () => $this->emitir($anonimo + ['items' => [['precio_unitario' => 400]]]));
        $this->assertSame(5, $this->disponibles());
        $this->assertSame(1, $this->empresa->series()->where('serie', 'BP01')->value('siguiente'));

        $c = $this->emitir($anonimo);
        $this->assertNull($c->cliente_id);
        $this->assertSame('BP01-1', $c->numeroCompleto());
    }

    public function test_serie_de_otro_tipo_o_ambiente_no_sirve(): void
    {
        $this->fallaCon('serie', fn () => $this->emitir(['serie' => 'FP01']));
        $this->fallaCon('serie', fn () => $this->emitir(['serie' => 'B001']));
    }

    public function test_sin_cupo_no_emite(): void
    {
        $this->cuenta->suscripcionVigente()->cupos()->where('recurso', 'comprobantes')->update(['usado' => 5]);

        $this->fallaCon('cupo', fn () => $this->emitir());
        $this->assertSame(0, Comprobante::count());
    }

    public function test_factura_al_credito_con_cuotas(): void
    {
        $base = ['tipo_doc' => '01', 'serie' => 'FP01', 'forma_pago' => 'credito',
            'cliente' => ['tipo_doc' => '6', 'num_doc' => '20100070970', 'nombre' => 'Cliente SA']];

        $this->fallaCon('cuotas', fn () => $this->emitir($base + ['cuotas' => [['monto' => 50, 'fecha_pago' => now()->addMonth()->toDateString()]]]));

        $c = $this->emitir($base + ['cuotas' => [
            ['monto' => 59, 'fecha_pago' => now()->addMonth()->toDateString()],
            ['monto' => 59, 'fecha_pago' => now()->addMonths(2)->toDateString()],
        ]]);
        $this->assertSame(2, $c->cuotas()->count());
    }

    public function test_nota_de_credito(): void
    {
        $boleta = $this->emitir();
        $nota = ['tipo_doc' => '07', 'serie' => 'BC01', 'afectado_id' => $boleta->id, 'motivo_codigo' => '01'];

        // Solo de comprobantes aceptados.
        $this->fallaCon('afectado_id', fn () => $this->emitir($nota));

        $this->simularSunat('0');
        $this->enviar($boleta);

        // La serie debe empezar con la letra del comprobante (B para boleta).
        $this->fallaCon('serie', fn () => $this->emitir(array_replace($nota, ['serie' => 'FC01'])));

        // Motivo total: repite los ítems aunque se envíen otros.
        $nc = $this->emitir($nota + ['items' => [['precio_unitario' => 1]]]);
        $this->assertSame(118.0, $nc->total);
        $this->assertSame('12345678', $nc->cli_num_doc);
        $this->assertSame('ANULACION DE LA OPERACION', mb_strtoupper(\Illuminate\Support\Str::ascii($nc->motivo_descripcion)));

        // No se puede acreditar más que el saldo.
        $this->fallaCon('items', fn () => $this->emitir(array_replace($nota, ['motivo_codigo' => '09',
            'items' => [['descripcion' => 'Descuento', 'unidad' => 'ZZ', 'cantidad' => 1, 'precio_unitario' => 5, 'afectacion' => '10']]])));
    }

    public function test_usuario_de_lectura_no_emite(): void
    {
        $lector = User::factory()->create(['rol' => 'cliente']);
        $this->cuenta->usuarios()->attach($lector->id, ['rol' => 'lectura']);

        $this->fallaCon('empresa', fn () => app(EmisionService::class)->emitir($this->empresa, $lector, $this->datos()));
    }

    public function test_archivos_solo_para_la_cuenta_duena(): void
    {
        $c = $this->emitir();
        $this->simularSunat('0');
        $this->enviar($c);

        $this->actingAs($this->dueno())->get(route('app.ventas.archivo', [$c->id, 'xml']))->assertOk();
        $this->actingAs($this->dueno())->get(route('app.ventas.archivo', [$c->id, 'cdr']))->assertOk();

        $otro = User::factory()->create(['rol' => 'cliente']);
        $otraCuenta = Cuenta::create(['owner_user_id' => $otro->id, 'nombre' => 'Y', 'fact_tipo_doc' => '1', 'fact_num_doc' => '87654321', 'fact_nombre' => 'Y']);
        $otraCuenta->usuarios()->attach($otro->id, ['rol' => 'dueno']);
        $this->actingAs($otro)->get(route('app.ventas.archivo', [$c->id, 'xml']))->assertNotFound();
    }

    public function test_emitir_desde_la_pantalla_y_listar(): void
    {
        Livewire::actingAs($this->dueno())->test(Emitir::class, ['cuenta' => $this->cuenta])
            ->assertSet('serie', 'BP01')
            ->set('cliente.num_doc', '12345678')->set('cliente.nombre', 'Ana')
            ->set('items.0.descripcion', 'Servicio')->set('items.0.precio_unitario', '50')
            ->call('emitir')
            ->assertHasNoErrors()
            ->assertRedirect(route('app.ventas', ['empresa' => $this->empresa->id]));

        $this->assertSame(50.0, Comprobante::first()->total);
        $this->actingAs($this->dueno())->get(route('app.ventas'))->assertOk()->assertSee('BP01-1');
        $this->actingAs($this->dueno())->get(route('app.ventas.nueva'))->assertOk()->assertSee('Emitir boleta');
    }
}
