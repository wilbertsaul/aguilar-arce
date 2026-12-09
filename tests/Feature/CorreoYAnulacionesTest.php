<?php

namespace Tests\Feature;

use App\Jobs\EnviarComprobanteCorreo;
use App\Livewire\Ventas\Anulaciones;
use App\Livewire\Ventas\Lista;
use App\Mail\ComprobanteElectronico;
use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Models\Empresa;
use App\Models\Plan;
use App\Models\SunatOperacion;
use App\Models\User;
use App\Services\Facturacion\EmpresaService;
use App\Services\Facturacion\EnvioCorreo;
use App\Services\Sunat\PdfComprobanteService;
use App\Services\SuscripcionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Envío del comprobante por correo e historial de anulaciones. */
class CorreoYAnulacionesTest extends TestCase
{
    use RefreshDatabase;

    private Cuenta $cuenta;

    private Empresa $empresa;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        $this->mock(PdfComprobanteService::class, fn ($m) => $m->shouldReceive('generar')->andReturn('%PDF-prueba'));

        $user = User::factory()->create(['rol' => 'cliente']);
        $this->cuenta = Cuenta::create(['owner_user_id' => $user->id, 'nombre' => 'X', 'fact_tipo_doc' => '1', 'fact_num_doc' => '12345678', 'fact_nombre' => 'X']);
        $this->cuenta->usuarios()->attach($user->id, ['rol' => 'dueno']);
        $plan = Plan::create(['nombre' => 'P', 'slug' => 'f-p', 'tipo' => 'facturacion', 'periodicidad' => 'mensual', 'consultas' => 0,
            'precio' => 49, 'max_empresas' => 1, 'cupo_comprobantes' => 50, 'cupo_consultas_doc' => 5]);
        app(SuscripcionService::class)->activar($user->id, $plan->id, null, $this->cuenta->id);
        $this->empresa = app(EmpresaService::class)->crear($this->cuenta, ['ruc' => '20000000001', 'razon_social' => 'Empresa Demo SAC']);
        $this->empresa->update(['email' => 'ventas@demo.pe', 'nombre_comercial' => 'Demo']);
    }

    private function aceptado(array $datos = []): Comprobante
    {
        Storage::disk('local')->put('f/BP01-1.xml', '<Invoice/>');
        Storage::disk('local')->put('f/R-BP01-1.zip', 'ZIP');

        return Comprobante::create($datos + [
            'empresa_id' => $this->empresa->id, 'tipo_doc' => '03', 'serie' => 'BP01', 'numero' => 1, 'ambiente' => 'beta',
            'fecha_emision' => today(), 'cli_tipo_doc' => '1', 'cli_num_doc' => '44556677', 'cli_nombre' => 'JUAN', 'cli_email' => 'juan@cliente.pe',
            'op_gravadas' => 100, 'op_exoneradas' => 0, 'op_inafectas' => 0, 'igv' => 18, 'total' => 118, 'estado' => 'aceptado',
            'xml_path' => 'f/BP01-1.xml', 'cdr_path' => 'f/R-BP01-1.zip', 'nombre_xml' => '20000000001-03-BP01-1',
        ]);
    }

    public function test_correo_con_pdf_xml_y_cdr(): void
    {
        $c = $this->aceptado();

        $r = app(EnvioCorreo::class)->enviar($c);

        $this->assertTrue($r['ok']);
        Mail::assertSent(ComprobanteElectronico::class, function (ComprobanteElectronico $m) {
            $nombres = array_map(fn ($a) => $a->as, $m->attachments());
            $sobre = $m->envelope();

            return $m->hasTo('juan@cliente.pe')
                && $nombres === ['20000000001-03-BP01-1.pdf', '20000000001-03-BP01-1.xml', 'R-20000000001-03-BP01-1.zip']
                && str_starts_with($sobre->subject, '[PRUEBA] Boleta')
                && $sobre->from->name === 'Demo'
                && $sobre->replyTo[0]->address === 'ventas@demo.pe';
        });
        $this->assertSame(['enviado', 'juan@cliente.pe'], [$c->fresh()->correo_estado, $c->fresh()->correo_email]);
    }

    public function test_pdf_de_beta_lleva_marca_de_prueba_y_el_de_produccion_no(): void
    {
        $llamadas = [];
        $this->mock(PdfComprobanteService::class, function ($m) use (&$llamadas) {
            $m->shouldReceive('generar')->andReturnUsing(function ($xml, $tipo = null, $prueba = false) use (&$llamadas) {
                $llamadas[] = $prueba;

                return '%PDF-prueba';
            });
        });

        app(EnvioCorreo::class)->enviar($this->aceptado(['ambiente' => 'beta']));
        app(EnvioCorreo::class)->enviar($this->aceptado(['numero' => 2, 'ambiente' => 'produccion']));
        $this->actingAs($this->cuenta->owner)->get(route('app.ventas.archivo', [Comprobante::where('numero', 1)->value('id'), 'pdf']))->assertOk();

        $this->assertSame([true, false, true], $llamadas);
    }

    public function test_html_del_correo_se_renderiza(): void
    {
        $html = (new ComprobanteElectronico($this->aceptado(), ['pdf' => 'x', 'xml' => 'y', 'cdr' => null]))->render();

        $this->assertStringContainsString('BP01-1', $html);
        $this->assertStringContainsString('sin validez tributaria', $html);
    }

    public function test_no_envia_anulados_ni_sin_aceptar_ni_correo_invalido(): void
    {
        $envio = app(EnvioCorreo::class);

        $this->assertStringContainsString('anulado', $envio->enviar($this->aceptado(['estado' => 'anulado']))['mensaje']);
        $this->assertStringContainsString('aceptados', $envio->enviar($this->aceptado(['numero' => 2, 'estado' => 'pendiente']))['mensaje']);
        $this->assertStringContainsString('correo válido', $envio->enviar($this->aceptado(['numero' => 3]), 'no-es-correo')['mensaje']);
        Mail::assertNothingSent();
    }

    /** SUNAT acepta (Greenter simulado). */
    private function aceptarEnSunat(Comprobante $c): void
    {
        $see = \Mockery::mock(\Greenter\See::class);
        $factory = \Mockery::mock(\Greenter\Factory\FeFactory::class);
        $factory->shouldReceive('getLastXml')->andReturn('<Invoice/>');
        $see->shouldReceive('getFactory')->andReturn($factory);
        $see->shouldReceive('send')->andReturn((new \Greenter\Model\Response\BillResult)->setSuccess(true)->setCdrZip('ZIP')
            ->setCdrResponse((new \Greenter\Model\Response\CdrResponse)->setCode('0')->setDescription('ok')->setNotes([])));
        $this->mock(\App\Services\Facturacion\SeeFactory::class, fn ($m) => $m->shouldReceive('make')->andReturn($see));
        $this->mock(\App\Services\Facturacion\ComprobanteBuilder::class, fn ($m) => $m->shouldReceive('build')
            ->andReturn(\Mockery::mock(\Greenter\Model\Sale\Invoice::class, fn ($i) => $i->shouldReceive('getName')->andReturn('20000000001-03-BP01-1'))));

        app(\App\Services\Facturacion\EnvioSunat::class)->enviar($c);
    }

    public function test_envio_automatico_al_aceptar_solo_con_correo(): void
    {
        \Illuminate\Support\Facades\Bus::fake([EnviarComprobanteCorreo::class]);

        $this->aceptarEnSunat($con = $this->aceptado(['estado' => 'pendiente']));
        $this->aceptarEnSunat($this->aceptado(['estado' => 'pendiente', 'numero' => 2, 'cli_email' => null]));

        \Illuminate\Support\Facades\Bus::assertDispatchedTimes(EnviarComprobanteCorreo::class, 1);
        \Illuminate\Support\Facades\Bus::assertDispatched(EnviarComprobanteCorreo::class, fn ($j) => $j->comprobanteId === $con->id);

        (new EnviarComprobanteCorreo($con->id))->handle(app(EnvioCorreo::class));
        (new EnviarComprobanteCorreo($con->id))->handle(app(EnvioCorreo::class));
        Mail::assertSentCount(1); // ya enviado: no se repite
    }

    public function test_boton_correo_en_ventas(): void
    {
        $c = $this->aceptado(['cli_email' => null]);

        Livewire::actingAs($this->cuenta->owner)->test(Lista::class, ['cuenta' => $this->cuenta])
            ->assertSee('Correo')
            ->call('abrirCorreo', $c->id)
            ->set('correoEmail', 'Otro@Cliente.pe')
            ->call('enviarCorreo')
            ->assertSet('correoId', null)
            ->assertSee('otro@cliente.pe');

        Mail::assertSent(ComprobanteElectronico::class, fn ($m) => $m->hasTo('otro@cliente.pe'));
    }

    public function test_historial_de_anulaciones_y_descargas_solo_de_la_cuenta(): void
    {
        $c = $this->aceptado(['estado' => 'anulado']);
        Storage::disk('local')->put('f/RC.xml', '<SummaryDocuments/>');
        $op = SunatOperacion::create(['empresa_id' => $this->empresa->id, 'comprobante_id' => $c->id, 'user_id' => $this->cuenta->owner_user_id,
            'tipo' => 'RC', 'referencia' => 'RC-20261209-1', 'ambiente' => 'beta', 'fecha_referencia' => today(), 'fecha_envio' => today(),
            'motivo' => 'Venta no realizada', 'estado' => 'aceptado', 'ticket' => '123', 'xml_path' => 'f/RC.xml']);

        $dueno = $this->cuenta->owner;
        Livewire::actingAs($dueno)->test(Anulaciones::class)
            ->assertSee('RC-20261209-1')->assertSee('Venta no realizada')->assertSee('Aceptada');

        $this->actingAs($dueno)->get(route('app.ventas.anulaciones'))->assertOk();
        $this->actingAs($dueno)->get(route('app.ventas.anulaciones.archivo', [$op->id, 'xml']))
            ->assertOk()->assertDownload('20000000001-RC-20261209-1.xml');
        $this->actingAs($dueno)->get(route('app.ventas.anulaciones.archivo', [$op->id, 'cdr']))->assertNotFound();

        $otro = User::factory()->create(['rol' => 'cliente']);
        $otraCuenta = Cuenta::create(['owner_user_id' => $otro->id, 'nombre' => 'Y', 'fact_tipo_doc' => '1', 'fact_num_doc' => '87654321', 'fact_nombre' => 'Y']);
        $otraCuenta->usuarios()->attach($otro->id, ['rol' => 'dueno']);
        $this->actingAs($otro)->get(route('app.ventas.anulaciones.archivo', [$op->id, 'xml']))->assertNotFound();
        Livewire::actingAs($otro)->test(Anulaciones::class)->assertDontSee('RC-20261209-1');
    }
}
