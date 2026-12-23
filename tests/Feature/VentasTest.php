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
use App\Services\DocumentoLookupService;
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
use Illuminate\Support\Facades\Cache;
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

    public function test_error_http_de_sunat_no_se_marca_como_aceptado(): void
    {
        $c = $this->emitir();
        $this->simularSunat(error: ['HTTP', 'Service Unavailable']);

        $c = $this->enviar($c);
        $this->assertSame('error', $c->estado);
        $this->assertFalse($c->esValido());
    }

    public function test_solo_codigos_numericos_pueden_ser_aceptados(): void
    {
        $this->assertSame('aceptado', \App\Services\Facturacion\RespuestaSunat::estado('0'));
        $this->assertSame('aceptado', \App\Services\Facturacion\RespuestaSunat::estado('0000'));
        $this->assertSame('observado', \App\Services\Facturacion\RespuestaSunat::estado('4252'));
        $this->assertSame('rechazado', \App\Services\Facturacion\RespuestaSunat::estado('2017'));
        foreach (['HTTP', 'soap-env:Client', 'RED', '-1', ''] as $codigo) {
            $this->assertSame('error', \App\Services\Facturacion\RespuestaSunat::estado($codigo), $codigo);
        }
    }

    public function test_factura_necesita_ruc_valido_del_cliente(): void
    {
        $this->fallaCon('cliente.num_doc', fn () => $this->emitir(['tipo_doc' => '01', 'serie' => 'FP01']));
        $this->fallaCon('cliente.num_doc', fn () => $this->emitir(['tipo_doc' => '01', 'serie' => 'FP01',
            'cliente' => ['tipo_doc' => '6', 'num_doc' => '20000000002', 'nombre' => 'X']]));

        $c = $this->emitir(['tipo_doc' => '01', 'serie' => 'FP01', 'cliente' => ['tipo_doc' => '6', 'num_doc' => '20100070970', 'nombre' => 'Cliente SA']]);
        $this->assertSame('FP01-1', $c->numeroCompleto());
    }

    public function test_la_pantalla_ofrece_el_documento_del_cliente_segun_boleta_o_factura(): void
    {
        $lw = Livewire::actingAs($this->dueno())->test(Emitir::class, ['cuenta' => $this->cuenta])
            ->assertSeeHtml('<option value="1">DNI</option>')
            ->assertSeeHtml('<option value="6">RUC</option>');

        $lw->set('tipo_doc', '01')
            ->assertSet('cliente.tipo_doc', '6')
            ->assertSeeHtml('<option value="6">RUC</option>')
            ->assertDontSeeHtml('<option value="1">DNI</option>');

        $lw->set('tipo_doc', '03')
            ->assertSet('cliente.tipo_doc', '1')
            ->assertSeeHtml('<option value="1">DNI</option>')
            ->assertSeeHtml('<option value="0">Sin documento</option>');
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

    /**
     * Simula json.pe (nunca se llama de verdad). $respuestas se devuelven en orden;
     * $llamadas = cuántas veces se espera que se consulte.
     */
    private function simularJsonpe(int $llamadas, array ...$respuestas): void
    {
        $this->partialMock(DocumentoLookupService::class, function ($m) use ($llamadas, $respuestas) {
            $m->shouldReceive('isConfigured')->andReturn(true);
            $m->shouldReceive('consultarApi')->times($llamadas)->andReturn(...$respuestas);
        });
    }

    private function consultasDisponibles(): int
    {
        return app(CupoService::class)->disponible($this->cuenta, 'consultas_doc');
    }

    private function buscar(string $documento)
    {
        return Livewire::actingAs($this->dueno())->test(Emitir::class, ['cuenta' => $this->cuenta])
            ->set('cliente.num_doc', $documento)->call('buscarCliente');
    }

    public function test_consulta_dni_gasta_un_credito_y_la_segunda_vez_sale_de_la_cache(): void
    {
        $this->simularJsonpe(1, ['ok' => true, 'nombre' => 'PEREZ QUISPE JUAN', 'datos' => ['direccion' => 'JR. LIMA 1']]);

        $this->buscar('44556677')->assertHasNoErrors()->assertSet('cliente.nombre', 'PEREZ QUISPE JUAN');
        $this->assertSame(4, $this->consultasDisponibles());

        // Misma búsqueda: sale de la caché compartida, json.pe no se vuelve a llamar.
        $this->buscar('44556677')->assertSet('cliente.nombre', 'PEREZ QUISPE JUAN')->assertSet('cliente.direccion', 'JR. LIMA 1');
        $this->assertSame(4, $this->consultasDisponibles());
    }

    public function test_cliente_ya_usado_por_la_empresa_no_consulta(): void
    {
        $this->simularJsonpe(0);
        $this->emitir(['cliente' => ['tipo_doc' => '1', 'num_doc' => '12345678', 'nombre' => 'Juan Pérez', 'email' => 'juan@example.test']]);

        $this->buscar('12345678')->assertSet('cliente.nombre', 'JUAN PÉREZ')->assertSet('cliente.email', 'juan@example.test');
        $this->assertSame(5, $this->consultasDisponibles());
    }

    public function test_documento_inexistente_se_recuerda_y_no_vuelve_a_gastar(): void
    {
        $this->simularJsonpe(1, ['ok' => false, 'motivo' => 'no_encontrado']);

        $this->buscar('11112222')->assertHasErrors('cliente.num_doc');
        $this->assertSame(4, $this->consultasDisponibles());

        $this->buscar('11112222')->assertHasErrors('cliente.num_doc');
        $this->assertSame(4, $this->consultasDisponibles());

        // Pasado el plazo se puede volver a consultar (y volvería a cobrar).
        $this->assertTrue(Cache::has('doc-no-encontrado:'.hash('sha256', 'DNI:11112222')));
        $this->travel(config('consultas.ttl_no_encontrado_dias') + 1)->days();
        $this->assertFalse(Cache::has('doc-no-encontrado:'.hash('sha256', 'DNI:11112222')));
    }

    public function test_si_jsonpe_no_responde_se_devuelve_el_credito_y_no_se_recuerda(): void
    {
        $this->simularJsonpe(2, ['ok' => false, 'motivo' => 'error_red'], ['ok' => true, 'nombre' => 'ROJAS ANA', 'datos' => []]);

        $this->buscar('55667788')->assertHasErrors('cliente.num_doc');
        $this->assertSame(5, $this->consultasDisponibles());

        // El reintento sí consulta (el error de red no se guarda como "no encontrado").
        $this->buscar('55667788')->assertSet('cliente.nombre', 'ROJAS ANA');
        $this->assertSame(4, $this->consultasDisponibles());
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
