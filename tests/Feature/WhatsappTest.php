<?php

namespace Tests\Feature;

use App\Jobs\EnviarComprobante;
use App\Jobs\EnviarComprobanteWhatsapp;
use App\Livewire\Empresas\Whatsapp;
use App\Livewire\Ventas\Lista;
use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Models\Empresa;
use App\Models\Plan;
use App\Models\User;
use App\Services\Facturacion\EmisionService;
use App\Services\Facturacion\EmpresaService;
use App\Services\Facturacion\EnvioSunat;
use App\Services\Facturacion\SeeFactory;
use App\Services\Sunat\PdfComprobanteService;
use App\Services\SuscripcionService;
use App\Services\WhatsApp\Telefono;
use Greenter\Factory\FeFactory;
use Greenter\Model\Response\BillResult;
use Greenter\Model\Response\CdrResponse;
use Greenter\See;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

/** Envío de comprobantes por WhatsApp. WAHA simulado con Http::fake: nunca hay red. */
class WhatsappTest extends TestCase
{
    use RefreshDatabase;

    private const WAHA = 'http://waha.test';

    private Cuenta $cuenta;

    private Empresa $empresa;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['whatsapp.base_url' => self::WAHA, 'whatsapp.api_key' => 'clave-prueba', 'whatsapp.por_minuto' => 20]);

        // Sin generar el PDF real: lo que importa es que llegue a WAHA.
        $this->mock(PdfComprobanteService::class, fn ($m) => $m->shouldReceive('generar')->andReturn('%PDF-prueba'));

        $user = User::factory()->create(['rol' => 'cliente']);
        $this->cuenta = Cuenta::create(['owner_user_id' => $user->id, 'nombre' => 'X', 'fact_tipo_doc' => '1', 'fact_num_doc' => '12345678', 'fact_nombre' => 'X']);
        $this->cuenta->usuarios()->attach($user->id, ['rol' => 'dueno']);
        $this->activarPlan(true);

        $this->empresa = app(EmpresaService::class)->crear($this->cuenta, ['ruc' => '20000000001', 'razon_social' => 'Empresa Demo SAC']);
    }

    private function activarPlan(bool $whatsapp): void
    {
        $plan = Plan::create(['nombre' => $whatsapp ? 'Con WA' : 'Sin WA', 'slug' => 'f-'.($whatsapp ? 'wa' : 'nowa'), 'tipo' => 'facturacion',
            'periodicidad' => 'mensual', 'consultas' => 0, 'precio' => 129, 'max_empresas' => 3, 'cupo_comprobantes' => 50,
            'cupo_consultas_doc' => 5, 'permite_whatsapp' => $whatsapp]);
        app(SuscripcionService::class)->activar($this->cuenta->owner_user_id, $plan->id, null, $this->cuenta->id);
    }

    private function vincular(): void
    {
        $this->empresa->forceFill(['whatsapp_session' => 'byt-e1-abc', 'whatsapp_numero' => '51911222333',
            'whatsapp_vinculado_at' => now(), 'whatsapp_enabled' => true])->save();
    }

    private function aceptado(array $datos = []): Comprobante
    {
        Storage::disk('local')->put('facturacion/x/BP01-1.xml', '<Invoice/>');

        return Comprobante::create($datos + [
            'empresa_id' => $this->empresa->id, 'tipo_doc' => '03', 'serie' => 'BP01', 'numero' => 1, 'ambiente' => 'beta',
            'fecha_emision' => today(), 'moneda' => 'PEN', 'forma_pago' => 'contado',
            'cli_tipo_doc' => '1', 'cli_num_doc' => '44556677', 'cli_nombre' => 'JUAN PEREZ', 'cli_telefono' => '51987654321',
            'op_gravadas' => 100, 'op_exoneradas' => 0, 'op_inafectas' => 0, 'igv' => 18, 'total' => 118,
            'estado' => 'aceptado', 'xml_path' => 'facturacion/x/BP01-1.xml', 'nombre_xml' => '20000000001-03-BP01-1',
        ]);
    }

    public function test_normaliza_celulares(): void
    {
        $this->assertSame('51987654321', Telefono::normalizar('987 654 321'));
        $this->assertSame('51987654321', Telefono::normalizar('+51 987-654-321'));
        $this->assertSame('51987654321', Telefono::normalizar('0051987654321'));
        $this->assertSame('51987654321', Telefono::normalizar('51987654321'));
        $this->assertSame('5491122334455', Telefono::normalizar('+54 9 11 2233 4455'));
        $this->assertNull(Telefono::normalizar('123'));
        $this->assertNull(Telefono::normalizar(''));
        $this->assertSame('+51 987 654 321', Telefono::mostrar('51987654321'));
    }

    public function test_vincular_muestra_el_qr_y_luego_el_numero(): void
    {
        $escaneado = false;
        Http::fake(function (Request $r) use (&$escaneado) {
            $this->assertSame('clave-prueba', $r->header('X-Api-Key')[0]);

            return match (true) {
                $r->method() === 'POST' && $r->url() === self::WAHA.'/api/sessions' => Http::response(['name' => $r['name']], 201),
                str_contains($r->url(), '/auth/qr') => Http::response(['mimetype' => 'image/png', 'data' => 'QUJD']),
                str_contains($r->url(), '/api/sessions/') => Http::response($escaneado
                    ? ['status' => 'WORKING', 'me' => ['id' => '51911222333@c.us']]
                    : ['status' => 'SCAN_QR_CODE']),
                default => Http::response([], 404),
            };
        });

        $componente = Livewire::actingAs($this->cuenta->owner)->test(Whatsapp::class, ['empresaId' => $this->empresa->id])
            ->call('vincular')
            ->assertSet('estado.estado', 'qr')
            ->assertSee('data:image/png;base64,QUJD', false);

        $this->assertStringStartsWith('byt-e'.$this->empresa->id.'-', $this->empresa->fresh()->whatsapp_session);
        $this->assertFalse($this->empresa->fresh()->whatsappVinculado());

        $escaneado = true;
        $componente->call('refrescar')->assertSet('estado.estado', 'vinculado')->assertSee('+51 911 222 333');

        $empresa = $this->empresa->fresh();
        $this->assertTrue($empresa->whatsappVinculado());
        $this->assertSame('51911222333', $empresa->whatsapp_numero);
        $this->assertTrue($empresa->whatsapp_enabled);
    }

    public function test_plan_sin_whatsapp_no_vincula(): void
    {
        $this->activarPlan(false);
        Http::fake();

        Livewire::actingAs($this->cuenta->owner)->test(Whatsapp::class, ['empresaId' => $this->empresa->id])
            ->assertSee('Tu plan no incluye')
            ->call('vincular')
            ->assertSet('error', fn ($e) => str_contains((string) $e, 'plan'));

        Http::assertNothingSent();
    }

    public function test_desvincular_cierra_la_sesion(): void
    {
        $this->vincular();
        Http::fake(['*' => Http::response([], 200)]);

        Livewire::actingAs($this->cuenta->owner)->test(Whatsapp::class, ['empresaId' => $this->empresa->id])->call('desvincular');

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/api/sessions/byt-e1-abc/logout'));
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/api/sessions/byt-e1-abc'));
        $empresa = $this->empresa->fresh();
        $this->assertFalse($empresa->whatsappVinculado());
        $this->assertNull($empresa->whatsapp_session);
    }

    public function test_envio_manual_desde_ventas(): void
    {
        $this->vincular();
        $c = $this->aceptado(['cli_telefono' => null]);
        Http::fake([self::WAHA.'/api/sendFile' => Http::response(['id' => 'msg1'], 201)]);

        Livewire::actingAs($this->cuenta->owner)->test(Lista::class, ['cuenta' => $this->cuenta])
            ->assertSee('WhatsApp')
            ->call('abrirWhatsapp', $c->id)
            ->set('whatsappTelefono', '987 654 321')
            ->call('enviarWhatsapp')
            ->assertSet('whatsappId', null)
            ->assertSet('mensaje', fn ($m) => str_contains((string) $m, '+51 987 654 321'));

        Http::assertSent(fn (Request $r) => $r['session'] === 'byt-e1-abc'
            && $r['chatId'] === '51987654321@c.us'
            && $r['file']['filename'] === '20000000001-03-BP01-1.pdf'
            && base64_decode($r['file']['data']) === '%PDF-prueba'
            && str_contains($r['caption'], 'sin validez tributaria'));

        $c->refresh();
        $this->assertSame('enviado', $c->whatsapp_estado);
        $this->assertSame('51987654321', $c->whatsapp_numero);
    }

    public function test_error_de_waha_se_registra(): void
    {
        $this->vincular();
        $c = $this->aceptado();
        Http::fake([self::WAHA.'/*' => Http::response(['message' => 'Session not working'], 422)]);

        $r = app(\App\Services\WhatsApp\EnvioWhatsApp::class)->enviar($c);

        $this->assertFalse($r['ok']);
        $this->assertFalse($r['reintentar']);
        $this->assertSame('error', $c->fresh()->whatsapp_estado);
        $this->assertSame('Session not working', $c->fresh()->whatsapp_error);
    }

    public function test_no_envia_comprobantes_de_otra_cuenta_ni_sin_aceptar(): void
    {
        $this->vincular();
        Http::fake();
        $pendiente = $this->aceptado(['estado' => 'pendiente']);

        $otro = User::factory()->create(['rol' => 'cliente']);
        $otraCuenta = Cuenta::create(['owner_user_id' => $otro->id, 'nombre' => 'Y', 'fact_tipo_doc' => '1', 'fact_num_doc' => '87654321', 'fact_nombre' => 'Y']);
        $otraCuenta->usuarios()->attach($otro->id, ['rol' => 'dueno']);
        $ajeno = $this->aceptado(['numero' => 2]);

        // El id viene del navegador: se manipula a mano.
        Livewire::actingAs($otro)->test(Lista::class, ['cuenta' => $otraCuenta])
            ->set('whatsappId', $ajeno->id)->set('whatsappTelefono', '987654321')->call('enviarWhatsapp');

        $r = app(\App\Services\WhatsApp\EnvioWhatsApp::class)->enviar($pendiente);
        $this->assertStringContainsString('aceptados', $r['mensaje']);
        Http::assertNothingSent();
    }

    public function test_tope_por_minuto(): void
    {
        config(['whatsapp.por_minuto' => 1]);
        $this->vincular();
        $c = $this->aceptado();
        Http::fake([self::WAHA.'/*' => Http::response(['id' => 'x'], 201)]);
        $envio = app(\App\Services\WhatsApp\EnvioWhatsApp::class);

        $this->assertTrue($envio->enviar($c)['ok']);
        $this->assertTrue($envio->enviar($c)['reintentar']);
        Http::assertSentCount(1);
    }

    /** SUNAT acepta (Greenter simulado) y se encola el WhatsApp solo si corresponde. */
    private function aceptarEnSunat(Comprobante $c): void
    {
        $see = Mockery::mock(See::class);
        $factory = Mockery::mock(FeFactory::class);
        $factory->shouldReceive('getLastXml')->andReturn('<Invoice><ds:DigestValue>H=</ds:DigestValue></Invoice>');
        $see->shouldReceive('getFactory')->andReturn($factory);
        $see->shouldReceive('send')->andReturn((new BillResult)->setSuccess(true)->setCdrZip('ZIP')
            ->setCdrResponse((new CdrResponse)->setCode('0')->setDescription('ok')->setNotes([])));
        $this->mock(SeeFactory::class, fn ($m) => $m->shouldReceive('make')->andReturn($see));
        $this->mock(\App\Services\Facturacion\ComprobanteBuilder::class, fn ($m) => $m->shouldReceive('build')
            ->andReturn(Mockery::mock(\Greenter\Model\Sale\Invoice::class, fn ($i) => $i->shouldReceive('getName')->andReturn('20000000001-03-BP01-1'))));

        app(EnvioSunat::class)->enviar($c);
    }

    public function test_envio_automatico_al_aceptar(): void
    {
        Bus::fake([EnviarComprobanteWhatsapp::class]);
        $this->vincular();

        $this->aceptarEnSunat($this->aceptado(['estado' => 'pendiente']));
        Bus::assertDispatched(EnviarComprobanteWhatsapp::class);
    }

    public function test_sin_envio_automatico_sin_celular_o_desactivado(): void
    {
        Bus::fake([EnviarComprobanteWhatsapp::class]);
        $this->vincular();

        $this->aceptarEnSunat($this->aceptado(['estado' => 'pendiente', 'cli_telefono' => null]));
        $this->empresa->forceFill(['whatsapp_enabled' => false])->save();
        $this->aceptarEnSunat($this->aceptado(['estado' => 'pendiente', 'numero' => 2]));

        Bus::assertNotDispatched(EnviarComprobanteWhatsapp::class);
    }

    public function test_la_emision_guarda_el_celular_normalizado(): void
    {
        Bus::fake([EnviarComprobante::class]);
        $this->empresa->update(['direccion' => 'AV. X 1', 'ubigeo' => '080101', 'departamento' => 'CUSCO', 'provincia' => 'CUSCO',
            'distrito' => 'CUSCO', 'sol_usuario' => 'MODDATOS', 'sol_clave' => 'moddatos']);
        $this->empresa->update(app(\App\Services\Facturacion\CertificadoService::class)->generarPrueba($this->empresa));
        $datos = ['tipo_doc' => '03', 'serie' => 'BP01', 'moneda' => 'PEN', 'forma_pago' => 'contado',
            'cliente' => ['tipo_doc' => '1', 'num_doc' => '44556677', 'nombre' => 'Juan', 'telefono' => '987 654 321'],
            'items' => [['descripcion' => 'X', 'unidad' => 'ZZ', 'cantidad' => 1, 'precio_unitario' => 10, 'afectacion' => '10']]];

        $c = app(EmisionService::class)->emitir($this->empresa->fresh(), $this->cuenta->owner, $datos);
        $this->assertSame('51987654321', $c->cli_telefono);
        $this->assertSame('51987654321', $c->cliente->telefono);

        try {
            $datos['cliente']['telefono'] = '12';
            app(EmisionService::class)->emitir($this->empresa->fresh(), $this->cuenta->owner, $datos);
            $this->fail('Debió rechazar el celular.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('cliente.telefono', $e->errors());
        }
    }
}
