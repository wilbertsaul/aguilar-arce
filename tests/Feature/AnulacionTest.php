<?php

namespace Tests\Feature;

use App\Jobs\ConsultarTicketSunat;
use App\Livewire\Ventas\Lista;
use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Models\Empresa;
use App\Models\Plan;
use App\Models\SunatOperacion;
use App\Models\User;
use App\Services\Facturacion\AnulacionService;
use App\Services\Facturacion\EmpresaService;
use App\Services\Facturacion\SeeFactory;
use App\Services\SuscripcionService;
use Greenter\Factory\FeFactory;
use Greenter\Model\Response\CdrResponse;
use Greenter\Model\Response\Error;
use Greenter\Model\Response\StatusResult;
use Greenter\Model\Response\SummaryResult;
use Greenter\Model\Summary\Summary;
use Greenter\Model\Voided\Voided;
use Greenter\See;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/** Anulaciones (baja RA y resumen RC). Greenter simulado: nunca se llama a SUNAT. */
class AnulacionTest extends TestCase
{
    use RefreshDatabase;

    private Cuenta $cuenta;

    private Empresa $empresa;

    /** Documento que recibió See::send (Voided o Summary). */
    private mixed $enviado = null;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Bus::fake([ConsultarTicketSunat::class]);

        $user = User::factory()->create(['rol' => 'cliente']);
        $this->cuenta = Cuenta::create(['owner_user_id' => $user->id, 'nombre' => 'X', 'fact_tipo_doc' => '1', 'fact_num_doc' => '12345678', 'fact_nombre' => 'X']);
        $this->cuenta->usuarios()->attach($user->id, ['rol' => 'dueno']);
        $plan = Plan::create(['nombre' => 'P', 'slug' => 'f-p', 'tipo' => 'facturacion', 'periodicidad' => 'mensual', 'consultas' => 0,
            'precio' => 49, 'max_empresas' => 1, 'cupo_comprobantes' => 50, 'cupo_consultas_doc' => 5]);
        app(SuscripcionService::class)->activar($user->id, $plan->id, null, $this->cuenta->id);

        $this->empresa = app(EmpresaService::class)->crear($this->cuenta, ['ruc' => '20000000001', 'razon_social' => 'Empresa Demo SAC']);
        $this->empresa->update(['direccion' => 'AV. X 1', 'ubigeo' => '080101', 'departamento' => 'CUSCO', 'provincia' => 'CUSCO', 'distrito' => 'CUSCO']);
    }

    /** @param  StatusResult|null  $status  respuesta del ticket; null = la consulta falla por red */
    private function sunat(?SummaryResult $envio, ?StatusResult $status): void
    {
        $factory = Mockery::mock(FeFactory::class);
        $factory->shouldReceive('getLastXml')->andReturn('<VoidedDocuments/>');
        $see = Mockery::mock(See::class);
        $see->shouldReceive('getFactory')->andReturn($factory);
        $see->shouldReceive('send')->andReturnUsing(function ($doc) use ($envio) {
            $this->enviado = $doc;

            return $envio;
        });
        $status ? $see->shouldReceive('getStatus')->andReturn($status)
            : $see->shouldReceive('getStatus')->andThrow(new RuntimeException('timeout'));

        $this->mock(SeeFactory::class, function ($m) use ($see) {
            $m->shouldReceive('make')->withArgs(fn ($e, $secundario) => $secundario === true)->andReturn($see);
        });
    }

    private function ticket(): SummaryResult
    {
        return (new SummaryResult)->setSuccess(true)->setTicket('1702000000001');
    }

    private function resultado(string $codigo, bool $cdr = true): StatusResult
    {
        $r = (new StatusResult)->setCode($codigo)->setSuccess($cdr);

        return $cdr ? $r->setCdrZip('ZIP')->setCdrResponse((new CdrResponse)->setCode($codigo)->setDescription('La Comunicacion de baja ha sido aceptada')->setNotes([])) : $r;
    }

    private function comprobante(array $datos = []): Comprobante
    {
        return Comprobante::create($datos + [
            'empresa_id' => $this->empresa->id, 'tipo_doc' => '01', 'serie' => 'FP01', 'numero' => 1, 'ambiente' => 'beta',
            'fecha_emision' => today(), 'moneda' => 'PEN', 'forma_pago' => 'contado',
            'cli_tipo_doc' => '6', 'cli_num_doc' => '20100070970', 'cli_nombre' => 'CLIENTE SAC',
            'op_gravadas' => 100, 'op_exoneradas' => 0, 'op_inafectas' => 0, 'igv' => 18, 'total' => 118, 'estado' => 'aceptado',
        ]);
    }

    public function test_factura_se_anula_con_comunicacion_de_baja(): void
    {
        $this->sunat($this->ticket(), $this->resultado('0'));
        $c = $this->comprobante(['fecha_emision' => today()->subDays(2)]);

        $op = app(AnulacionService::class)->anular($c, 'Error en el monto', $this->cuenta->owner);

        $this->assertSame('aceptado', $op->estado);
        $this->assertSame('RA', $op->tipo);
        $this->assertSame('RA-'.today()->format('Ymd').'-1', $op->referencia);
        $this->assertSame('anulado', $c->fresh()->estado);
        Storage::disk('local')->assertExists($op->xml_path);
        Storage::disk('local')->assertExists($op->cdr_path);

        $this->assertInstanceOf(Voided::class, $this->enviado);
        $this->assertSame('20000000001-RA-'.today()->format('Ymd').'-1', $this->enviado->getName());
        // ReferenceDate = emisión del comprobante; IssueDate = hoy.
        $this->assertSame(today()->subDays(2)->toDateString(), $this->enviado->getFecGeneracion()->format('Y-m-d'));
        $detalle = $this->enviado->getDetails()[0];
        $this->assertSame(['01', 'FP01', '1', 'Error en el monto'],
            [$detalle->getTipoDoc(), $detalle->getSerie(), $detalle->getCorrelativo(), $detalle->getDesMotivoBaja()]);
    }

    public function test_boleta_se_anula_con_resumen_en_estado_3(): void
    {
        $this->sunat($this->ticket(), $this->resultado('0'));
        $c = $this->comprobante(['tipo_doc' => '03', 'serie' => 'BP01', 'cli_tipo_doc' => '0', 'cli_num_doc' => '-', 'cli_nombre' => 'CLIENTES VARIOS']);

        $op = app(AnulacionService::class)->anular($c, 'Venta no realizada');

        $this->assertSame('RC', $op->tipo);
        $this->assertSame('anulado', $c->fresh()->estado);
        $this->assertInstanceOf(Summary::class, $this->enviado);
        $detalle = $this->enviado->getDetails()[0];
        $this->assertSame(['03', 'BP01-1', '3', 118.0], [$detalle->getTipoDoc(), $detalle->getSerieNro(), $detalle->getEstado(), $detalle->getTotal()]);
    }

    public function test_nota_de_boleta_va_por_resumen_con_referencia(): void
    {
        $this->sunat($this->ticket(), $this->resultado('0'));
        $boleta = $this->comprobante(['tipo_doc' => '03', 'serie' => 'BP01']);
        $nota = $this->comprobante(['tipo_doc' => '07', 'serie' => 'BP01', 'numero' => 2, 'afectado_id' => $boleta->id]);

        app(AnulacionService::class)->anular($nota, 'Nota mal emitida');

        $ref = $this->enviado->getDetails()[0]->getDocReferencia();
        $this->assertSame(['03', 'BP01-1'], [$ref->getTipoDoc(), $ref->getNroDoc()]);
    }

    public function test_ticket_en_proceso_queda_enviado_y_se_encola(): void
    {
        $this->sunat($this->ticket(), (new StatusResult)->setCode('98')->setSuccess(false));
        $c = $this->comprobante();

        $op = app(AnulacionService::class)->anular($c, 'Duplicado');

        $this->assertSame('enviado', $op->estado);
        $this->assertSame('aceptado', $c->fresh()->estado);
        Bus::assertDispatched(ConsultarTicketSunat::class, fn ($j) => $j->operacionId === $op->id);

        // Otra anulación del mismo comprobante mientras tanto: no.
        $this->expectExceptionMessage('en proceso');
        app(AnulacionService::class)->anular($c, 'Otra vez');
    }

    public function test_consulta_posterior_acepta_y_error_de_red_no_resuelve(): void
    {
        $c = $this->comprobante();
        $op = SunatOperacion::create(['empresa_id' => $this->empresa->id, 'comprobante_id' => $c->id, 'tipo' => 'RA',
            'referencia' => 'RA-20261209-1', 'ambiente' => 'beta', 'fecha_referencia' => today(), 'fecha_envio' => today(),
            'motivo' => 'X', 'estado' => 'enviado', 'ticket' => '123']);

        $this->sunat(null, null);
        $this->assertSame('enviado', app(AnulacionService::class)->consultar($op)->estado);

        $this->sunat(null, $this->resultado('0'));
        $this->artisan('facturacion:tickets', ['--minutos' => 0])->assertSuccessful();
        $this->assertSame('aceptado', $op->fresh()->estado);
        $this->assertSame('anulado', $c->fresh()->estado);
    }

    public function test_rechazo_deja_el_comprobante_vigente_y_permite_reintentar(): void
    {
        $rechazo = (new StatusResult)->setCode('2105')->setSuccess(false)->setError((new Error)->setCode('2105')->setMessage('Factura a dar de baja no existe'));
        $this->sunat($this->ticket(), $rechazo);
        $c = $this->comprobante();

        $op = app(AnulacionService::class)->anular($c, 'X');

        $this->assertSame('rechazado', $op->estado);
        $this->assertSame('aceptado', $c->fresh()->estado);
        $this->assertNull(app(AnulacionService::class)->motivoNoAnulable($c->fresh()));
    }

    public function test_reglas_que_impiden_anular(): void
    {
        $servicio = app(AnulacionService::class);

        $this->assertStringContainsString('aceptados', $servicio->motivoNoAnulable($this->comprobante(['estado' => 'rechazado'])));
        $this->assertStringContainsString('plazo', $servicio->motivoNoAnulable($this->comprobante(['numero' => 2, 'fecha_emision' => today()->subDays(8)])));
        $this->assertNull($servicio->motivoNoAnulable($this->comprobante(['numero' => 3, 'fecha_emision' => today()->subDays(7)])));

        $factura = $this->comprobante(['numero' => 4]);
        $this->comprobante(['tipo_doc' => '07', 'serie' => 'FP01', 'numero' => 5, 'afectado_id' => $factura->id]);
        $this->assertStringContainsString('notas de crédito', $servicio->motivoNoAnulable($factura));

        $this->expectExceptionMessage('motivo');
        $servicio->anular($this->comprobante(['numero' => 6]), '   ');
    }

    public function test_correlativo_de_la_comunicacion_sube_en_el_dia(): void
    {
        $this->sunat($this->ticket(), $this->resultado('0'));
        $servicio = app(AnulacionService::class);

        $servicio->anular($this->comprobante(), 'A');
        $op = $servicio->anular($this->comprobante(['numero' => 2]), 'B');

        $this->assertSame('RA-'.today()->format('Ymd').'-2', $op->referencia);
    }

    public function test_anular_desde_ventas_y_no_de_otra_cuenta(): void
    {
        $this->sunat($this->ticket(), $this->resultado('0'));
        $c = $this->comprobante();

        $otro = User::factory()->create(['rol' => 'cliente']);
        $otraCuenta = Cuenta::create(['owner_user_id' => $otro->id, 'nombre' => 'Y', 'fact_tipo_doc' => '1', 'fact_num_doc' => '87654321', 'fact_nombre' => 'Y']);
        $otraCuenta->usuarios()->attach($otro->id, ['rol' => 'dueno']);
        Livewire::actingAs($otro)->test(Lista::class, ['cuenta' => $otraCuenta])
            ->set('anularId', $c->id)->set('anularMotivo', 'X')->call('anular');
        $this->assertSame('aceptado', $c->fresh()->estado);

        Livewire::actingAs($this->cuenta->owner)->test(Lista::class, ['cuenta' => $this->cuenta])
            ->assertSee('Anular')
            ->call('abrirAnular', $c->id)
            ->assertSee('comunicación de baja')
            ->set('anularMotivo', 'Error en el RUC del cliente')
            ->call('anular')
            ->assertSet('anularId', null)
            ->assertSet('mensaje', fn ($m) => str_contains((string) $m, 'anulado'));

        $this->assertSame('anulado', $c->fresh()->estado);
    }
}
