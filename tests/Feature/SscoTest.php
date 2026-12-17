<?php

namespace Tests\Feature;

use App\Livewire\Compras\Ssco;
use App\Models\Cuenta;
use App\Models\SscoImportacion;
use App\Models\SscoSujeto;
use App\Models\User;
use App\Services\SscoService;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

/** Listas SSCO de SUNAT: siempre con archivos simulados, nunca contra SUNAT. */
class SscoTest extends TestCase
{
    use RefreshDatabase;

    private const ENCABEZADO_SSCO = ['RUC', 'Razón social', 'Domicilio fiscal', 'Resolución de atribución como SSCO',
        'Fecha de emisión de la resolución de atribución', 'Fecha en la que la resolución de atribución quedó firme',
        'RUC o documento de identidad del representante legal (1)', 'Apellidos y nombres del representante legal', 'Fecha de publicación (2)'];

    private const ENCABEZADO_RELACION = ['Ítem', 'Número de RUC', 'Denominación o razón social', 'Cantidad de representantes legales',
        'Cantidad de supuestos de inclusión', 'Cantidad de SSCO que originan la inclusión', 'Fecha de publicación'];

    private function xlsx(array $filas): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xl').'.xlsx';
        $w = new Writer;
        $w->openToFile($tmp);
        foreach ($filas as $f) {
            $w->addRow(Row::fromValues($f));
        }
        $w->close();
        $c = file_get_contents($tmp);
        @unlink($tmp);

        return $c;
    }

    private function filaSsco(string $ruc, string $nombre, string $resolucion = 'RI 001', string $firme = '2026-11-06', string $dni = '12345678'): array
    {
        return [(int) $ruc, $nombre, 'AV. X 123 - LIMA', $resolucion, new DateTimeImmutable('2026-10-19'), new DateTimeImmutable($firme),
            $dni, 'REPRESENTANTE PERSONA', new DateTimeImmutable('2026-11-30')];
    }

    /** Lo que "publica SUNAT" en cada prueba: [contenido de ssco, contenido de relación, Last-Modified]. */
    private array $publicado = ['', '', ''];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(fn ($request) => Http::response(
            str_contains($request->url(), 'relacion-ssco') ? $this->publicado[1] : $this->publicado[0],
            200, ['Last-Modified' => $this->publicado[2]]));
    }

    private function falsear(string $ssco, ?string $relacion = null, string $fecha = 'Mon, 07 Dec 2026 21:51:08 GMT'): void
    {
        $relacion ??= $this->xlsx([self::ENCABEZADO_RELACION, [1, '20616712285', 'CORPORACION MELITA SAC', 1, 1, 1, new DateTimeImmutable('2026-11-30')]]);
        $this->publicado = [$ssco, $relacion, $fecha];
    }

    public function test_importa_agrupa_por_ruc_y_no_guarda_representantes(): void
    {
        $this->falsear($this->xlsx([
            self::ENCABEZADO_SSCO,
            $this->filaSsco('10002514503', 'ZARATE PARDO SANTOS'),
            $this->filaSsco('20100000001', 'EMPRESA UNO SAC', 'RI 010', '2026-10-01', '44444444'),
            $this->filaSsco('20100000001', 'EMPRESA UNO SAC', 'RI 020', '2026-11-20', '55555555'),
        ]));

        $r = app(SscoService::class)->sincronizarTodo();

        $this->assertSame('ok', $r['ssco']->resultado);
        $this->assertSame(3, $r['ssco']->filas);
        $this->assertSame(2, $r['ssco']->sujetos);
        $this->assertSame('ok', $r['relacion']->resultado);
        $uno = SscoSujeto::where('ruc', '20100000001')->sole();
        $this->assertSame('RI 020', $uno->resolucion);
        $this->assertSame('2026-11-20', $uno->fecha_firme->format('Y-m-d'));
        $this->assertSame('2026-11-30', $uno->fecha_publicacion->format('Y-m-d'));
        $this->assertSame(3, SscoSujeto::activos()->count());

        // Ni documentos ni nombres de representantes en la base.
        $guardado = json_encode(SscoSujeto::all()->toArray());
        $this->assertStringNotContainsString('44444444', $guardado);
        $this->assertStringNotContainsString('REPRESENTANTE', $guardado);
    }

    public function test_sin_cambios_no_vuelve_a_importar_y_quien_sale_queda_inactivo(): void
    {
        $this->falsear($this->xlsx([self::ENCABEZADO_SSCO, $this->filaSsco('20100000001', 'UNO SAC'), $this->filaSsco('20100000002', 'DOS SAC')]));
        app(SscoService::class)->sincronizar('ssco');

        $this->assertSame('sin_cambios', app(SscoService::class)->sincronizar('ssco')->resultado);

        $this->falsear($this->xlsx([self::ENCABEZADO_SSCO, $this->filaSsco('20100000001', 'UNO SAC'), $this->filaSsco('20100000003', 'TRES SAC')]),
            fecha: 'Tue, 15 Dec 2026 10:00:00 GMT');
        $r = app(SscoService::class)->sincronizar('ssco');

        $this->assertSame('ok', $r->resultado);
        $this->assertSame(1, $r->retirados);
        $dos = SscoSujeto::where('ruc', '20100000002')->sole();
        $this->assertFalse($dos->activo);
        $this->assertNotNull($dos->retirado_at);
        $this->assertTrue(SscoSujeto::where('ruc', '20100000003')->sole()->activo);
    }

    public function test_formato_cambiado_vacio_o_mucho_menor_conserva_la_lista_anterior(): void
    {
        $filas = [self::ENCABEZADO_SSCO];
        foreach (range(1, 10) as $i) {
            $filas[] = $this->filaSsco('201000000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), "EMPRESA {$i}");
        }
        $this->falsear($this->xlsx($filas));
        app(SscoService::class)->sincronizar('ssco');
        $this->assertSame(10, SscoSujeto::activos()->count());

        $casos = [
            'columnas' => $this->xlsx([['Código', 'Nombre'], ['20100000001', 'X']]),
            'vacio' => $this->xlsx([self::ENCABEZADO_SSCO]),
            'menos' => $this->xlsx([self::ENCABEZADO_SSCO, $this->filaSsco('20100000001', 'EMPRESA 1')]),
            'html' => '<html>Mantenimiento</html>',
        ];
        $dia = 10;
        foreach ($casos as $caso => $contenido) {
            $this->falsear($contenido, fecha: 'Thu, '.$dia++.' Dec 2026 10:00:00 GMT');
            $r = app(SscoService::class)->sincronizar('ssco');
            $this->assertSame('rechazado', $r->resultado, $caso);
            $this->assertSame(10, SscoSujeto::activos()->count(), $caso);
        }
    }

    public function test_sunat_caido_se_registra_y_el_comando_falla(): void
    {
        // Una fábrica nueva para que no se use la respuesta del setUp.
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('', 503)]);

        $this->artisan('sunat:ssco')->assertFailed();
        $this->assertSame(2, SscoImportacion::where('resultado', 'rechazado')->count());
        $this->assertTrue(app(SscoService::class)->estado()['desactualizada']);
    }

    public function test_solo_https(): void
    {
        config(['services.sunat_ssco.base_url' => 'http://www.sunat.gob.pe/padronesnotificaciones']);
        Http::swap(new Factory);
        Http::preventStrayRequests();

        $this->assertSame('rechazado', app(SscoService::class)->sincronizar('ssco')->resultado);
    }

    public function test_buscador_y_textos_prudentes(): void
    {
        SscoSujeto::create(['ruc' => '20100000001', 'lista' => 'ssco', 'razon_social' => 'COMERCIAL ANDINA SAC', 'resolucion' => 'RI 024-1']);
        SscoSujeto::create(['ruc' => '20100000002', 'lista' => 'ssco', 'razon_social' => 'RETIRADA SAC', 'activo' => false]);
        $user = User::factory()->create(['rol' => 'cliente']);
        $cuenta = Cuenta::create(['owner_user_id' => $user->id, 'nombre' => 'C', 'fact_tipo_doc' => '1', 'fact_num_doc' => '12345678', 'fact_nombre' => 'X']);
        $cuenta->usuarios()->attach($user->id, ['rol' => 'dueno']);

        $this->actingAs($user)->get(route('app.compras.ssco'))->assertOk()->assertSee('Lista SSCO de SUNAT')->assertDontSee('RUC limpio');

        Livewire::actingAs($user)->test(Ssco::class)
            ->set('buscar', 'andina')->assertSee('COMERCIAL ANDINA SAC')->assertSee('RI 024-1')
            ->set('buscar', '20100000002')->assertDontSee('RETIRADA SAC')->assertSee('No figura en la lista que tenemos');
    }
}
