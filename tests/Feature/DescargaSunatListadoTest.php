<?php

namespace Tests\Feature;

use App\Models\JsonpeConsumo;
use App\Models\SireCredencial;
use App\Services\Sunat\XmlComprobanteParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class DescargaSunatListadoTest extends TestCase
{
    use RefreshDatabase;

    private const RUC = '20100000001';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        config([
            'services.jsonpe.key' => 'token-de-prueba',
            'services.jsonpe.base_url' => 'https://jsonpe.test/api',
            'services.sunat.oauth_url' => 'https://seguridad.test',
            'services.sunat.sire_base_url' => 'https://sire.test',
        ]);
    }

    // ---------------------------------------------------------------- fakes

    public static function xmlFactura(string $serie = 'F001', string $numero = '1'): string
    {
        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"
  xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"
  xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">
  <cbc:UBLVersionID>2.1</cbc:UBLVersionID>
  <cbc:ID>{$serie}-{$numero}</cbc:ID>
  <cbc:IssueDate>2026-10-05</cbc:IssueDate>
  <cbc:IssueTime>10:15:00</cbc:IssueTime>
  <cbc:InvoiceTypeCode listID="0101">01</cbc:InvoiceTypeCode>
  <cbc:Note languageLocaleID="1000">CIENTO DIECIOCHO CON 00/100 SOLES</cbc:Note>
  <cbc:DocumentCurrencyCode>PEN</cbc:DocumentCurrencyCode>
  <cac:AccountingSupplierParty><cac:Party>
    <cac:PartyIdentification><cbc:ID schemeID="6">20999999991</cbc:ID></cac:PartyIdentification>
    <cac:PartyName><cbc:Name>PROVEEDOR</cbc:Name></cac:PartyName>
    <cac:PartyLegalEntity><cbc:RegistrationName>PROVEEDOR S.A.C.</cbc:RegistrationName>
      <cac:RegistrationAddress><cac:AddressLine><cbc:Line>AV. SOL 123 - CUSCO</cbc:Line></cac:AddressLine></cac:RegistrationAddress>
    </cac:PartyLegalEntity>
  </cac:Party></cac:AccountingSupplierParty>
  <cac:AccountingCustomerParty><cac:Party>
    <cac:PartyIdentification><cbc:ID schemeID="6">20100000001</cbc:ID></cac:PartyIdentification>
    <cac:PartyLegalEntity><cbc:RegistrationName>CLIENTE E.I.R.L.</cbc:RegistrationName></cac:PartyLegalEntity>
  </cac:Party></cac:AccountingCustomerParty>
  <cac:TaxTotal><cbc:TaxAmount currencyID="PEN">18.00</cbc:TaxAmount></cac:TaxTotal>
  <cac:LegalMonetaryTotal>
    <cbc:LineExtensionAmount currencyID="PEN">100.00</cbc:LineExtensionAmount>
    <cbc:PayableAmount currencyID="PEN">118.00</cbc:PayableAmount>
  </cac:LegalMonetaryTotal>
  <cac:InvoiceLine>
    <cbc:ID>1</cbc:ID>
    <cbc:InvoicedQuantity unitCode="NIU">2</cbc:InvoicedQuantity>
    <cbc:LineExtensionAmount currencyID="PEN">100.00</cbc:LineExtensionAmount>
    <cac:Item><cbc:Description>Servicio de consultoría contable</cbc:Description></cac:Item>
    <cac:Price><cbc:PriceAmount currencyID="PEN">50.00</cbc:PriceAmount></cac:Price>
  </cac:InvoiceLine>
</Invoice>
XML;
    }

    private static function zipBase64(array $archivos): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'test_');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($archivos as $nombre => $contenido) {
            $zip->addFromString($nombre, $contenido);
        }
        $zip->close();
        $b = base64_encode(file_get_contents($tmp));
        @unlink($tmp);

        return $b;
    }

    /** TXT de propuesta RCE con $n comprobantes (el primero es una DUA, no descargable). */
    private static function propuestaTxt(int $n): string
    {
        $lineas = ['cabecera'];
        for ($i = 1; $i <= $n; $i++) {
            $tipo = $i === 1 ? '50' : '01';
            $campos = array_fill(0, 25, '');
            $campos[0] = self::RUC;
            $campos[4] = '05/10/2026';
            $campos[6] = $tipo;
            $campos[7] = $i === 1 ? '118' : 'F001';
            $campos[9] = (string) $i;
            $campos[12] = '20999999991';
            $campos[13] = 'PROVEEDOR S.A.C.';
            $campos[24] = '118.00';
            $lineas[] = implode('|', $campos);
        }

        return implode("\n", $lineas);
    }

    private function fakeSunat(int $comprobantes = 25, bool $credencialesOk = true, ?string $errorJsonpe = null): void
    {
        Http::fake([
            'seguridad.test/*' => $credencialesOk
                ? Http::response(['access_token' => 'tok'])
                : Http::response(['error' => 'invalid_grant', 'error_description' => 'Usuario o clave incorrectos'], 401),
            'sire.test/*/exportacioncomprobantepropuesta*' => Http::response(['numTicket' => '2026000001']),
            'sire.test/*/consultaestadotickets*' => Http::response(['registros' => [[
                'desEstadoProceso' => 'Terminado',
                'codProceso' => '10',
                'archivoReporte' => [['nomArchivoReporte' => 'propuesta.zip', 'codTipoAchivoReporte' => '01']],
            ]]]),
            'sire.test/*/archivoreporte*' => Http::response(self::propuestaTxt($comprobantes)),
            'jsonpe.test/api/sunat/xml' => $errorJsonpe !== null ? Http::response(['message' => $errorJsonpe], 500) : Http::response(['data' => ['xml_base64' => self::zipBase64([
                '20999999991-01-F001-2.xml' => self::xmlFactura('F001', '2'),
                'R-20999999991-01-F001-2.xml' => '<ApplicationResponse/>',
            ])]]),
            'jsonpe.test/*' => Http::response(['message' => 'no esperado'], 500),
        ]);
    }

    private function datosListado(array $extra = []): array
    {
        return array_merge([
            'ruc' => self::RUC,
            'sol_user' => 'USUARIO1',
            'sol_password' => 'clave-sol-secreta',
            'client_id' => 'client-id-123',
            'client_secret' => 'client-secret-xyz',
            'periodo' => '2026-10',
            'consentimiento' => '1',
        ], $extra);
    }

    private function iniciar(array $extra = []): string
    {
        $resp = $this->postJson('/descarga-sunat/listado', $this->datosListado($extra))->assertOk();

        return $resp->json('id');
    }

    // ---------------------------------------------------------------- tests

    public function test_lista_el_mes_paginado_de_10_con_2_validos(): void
    {
        $this->fakeSunat(25);
        $id = $this->iniciar();

        $p1 = $this->getJson("/descarga-sunat/listado/{$id}")->assertOk();
        $p1->assertJson(['estado' => 'listo', 'total' => 25, 'paginas' => 3, 'validos' => 2]);
        $this->assertCount(10, $p1->json('items'));

        $habilitados = collect($p1->json('items'))->where('habilitado', true);
        $this->assertCount(2, $habilitados);
        // La DUA (tipo 50) no puede ser muestra.
        $this->assertFalse($p1->json('items.0.habilitado'));

        $p3 = $this->getJson("/descarga-sunat/listado/{$id}?pagina=3")->assertOk();
        $this->assertCount(5, $p3->json('items'));

        // El listado se pagina desde lo guardado: SUNAT se consultó una sola vez.
        Http::assertSentCount(4);
    }

    public function test_descarga_solo_una_muestra_con_xml_cdr_y_pdf_generado_sin_llamar_a_sunat_pdf(): void
    {
        $this->fakeSunat(5);
        $id = $this->iniciar();
        $validos = collect($this->getJson("/descarga-sunat/listado/{$id}")->json('items'))->where('habilitado', true)->pluck('indice')->values();

        $resp = $this->post("/descarga-sunat/listado/{$id}/muestra", ['indice' => $validos[0]]);
        $resp->assertOk();
        $resp->assertHeader('X-Comprobante-Pdf', 'generado');

        $archivos = $this->archivosDelZip($resp->streamedContent());
        $this->assertContains('20999999991-01-F001-2.xml', $archivos);
        $this->assertContains('R-20999999991-01-F001-2.xml', $archivos);
        $this->assertContains('F001-2-referencial.pdf', $archivos);

        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), '/sunat/pdf'));
        $this->assertSame(10, (int) JsonpeConsumo::sum('creditos'));

        // Segunda descarga (incluso del otro válido): rechazada.
        $this->post("/descarga-sunat/listado/{$id}/muestra", ['indice' => $validos[1]])->assertStatus(409);
    }

    public function test_rechaza_comprobantes_bloqueados_o_inventados(): void
    {
        $this->fakeSunat(25);
        $id = $this->iniciar();
        $bloqueado = collect($this->getJson("/descarga-sunat/listado/{$id}")->json('items'))->where('habilitado', false)->first()['indice'];

        $this->postJson("/descarga-sunat/listado/{$id}/muestra", ['indice' => $bloqueado])->assertStatus(403);
        $this->postJson("/descarga-sunat/listado/{$id}/muestra", ['indice' => 999])->assertStatus(403);
        // No acepta datos del comprobante enviados por el navegador.
        $this->postJson("/descarga-sunat/listado/{$id}/muestra", ['ruc_emisor' => '20999999991', 'serie' => 'F001', 'correlativo' => '7'])->assertStatus(422);

        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'jsonpe.test'));
    }

    public function test_el_listado_no_es_accesible_desde_otra_sesion(): void
    {
        $this->fakeSunat(5);
        $id = $this->iniciar();

        $this->flushSession();
        $this->getJson("/descarga-sunat/listado/{$id}")->assertStatus(404);
        $this->postJson("/descarga-sunat/listado/{$id}/muestra", ['indice' => 1])->assertStatus(404);
    }

    public function test_cupo_ip_ruc_y_global(): void
    {
        $this->fakeSunat(3);
        $this->iniciar();

        // Mismo RUC y misma IP: rechazado.
        $this->postJson('/descarga-sunat/listado', $this->datosListado())->assertStatus(429);

        // Otro RUC desde la misma IP: permitido (cupo por IP + RUC).
        $this->iniciar(['ruc' => '20100000002']);

        // Global: 10 por día compartido.
        Cache::put('descarga:sunat:global:'.now()->toDateString(), 10, 600);
        $this->postJson('/descarga-sunat/listado', $this->datosListado(['ruc' => '20100000003']))
            ->assertStatus(429)
            ->assertJsonFragment(['mensaje' => 'Se alcanzó el límite diario de consultas de la página. Intenta mañana.']);
    }

    public function test_credenciales_invalidas_no_consumen_cupo(): void
    {
        $this->fakeSunat(3, credencialesOk: false);
        $id = $this->iniciar();

        $this->getJson("/descarga-sunat/listado/{$id}")
            ->assertOk()
            ->assertJson(['estado' => 'error'])
            ->assertJsonFragment(['mensaje' => 'SUNAT rechazó las credenciales. Revisa el usuario y la clave SOL, y que el Client ID y el Client Secret sean correctos y estén vigentes.']);

        $this->assertSame(0, (int) Cache::get('descarga:sunat:global:'.now()->toDateString(), 0));

        // Puede reintentar el mismo día con las credenciales corregidas.
        $this->fakeSunat(3);
        $this->iniciar();
    }

    public function test_periodo_sin_comprobantes_no_consume_cupo(): void
    {
        $this->fakeSunat(0);
        $id = $this->iniciar();

        $this->getJson("/descarga-sunat/listado/{$id}")->assertJson(['estado' => 'vacio']);
        $this->assertSame(0, (int) Cache::get('descarga:sunat:global:'.now()->toDateString(), 0));
    }

    public function test_sin_worker_de_cola_informa_el_error_y_devuelve_el_cupo(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        $this->fakeSunat(3);
        $id = $this->iniciar();

        $this->getJson("/descarga-sunat/listado/{$id}")->assertJson(['estado' => 'listando']);
        $this->assertSame(1, (int) Cache::get('descarga:sunat:global:'.now()->toDateString()));

        $this->travel(91)->seconds();

        $this->getJson("/descarga-sunat/listado/{$id}")
            ->assertJson(['estado' => 'error'])
            ->assertJsonFragment(['mensaje' => 'El servicio de procesamiento no está activo en este momento. Intenta nuevamente en unos minutos; no se descontó tu cupo.']);
        $this->assertSame(0, (int) Cache::get('descarga:sunat:global:'.now()->toDateString()));

        // Si el worker arranca después, el job ya no hace nada.
        (new \App\Jobs\ListarPreviewSunat($id))->handle(
            app(\App\Services\Sunat\SireRceService::class),
            app(\App\Services\Sunat\PreviewSunatStore::class),
            app(\App\Services\Sunat\CupoDescargaSunat::class),
        );
        Http::assertNothingSent();
    }

    public function test_fallos_de_jsonpe_se_registran_y_tienen_tope_de_intentos(): void
    {
        $this->fakeSunat(5, errorJsonpe: "Timeout en paso 'formulario_login':");
        $id = $this->iniciar();
        $validos = collect($this->getJson("/descarga-sunat/listado/{$id}")->json('items'))->where('habilitado', true)->pluck('indice')->values();

        // 1er fallo: se registra el posible cobro y queda 1 intento.
        $this->postJson("/descarga-sunat/listado/{$id}/muestra", ['indice' => $validos[0]])
            ->assertStatus(422)
            ->assertJsonFragment(['mensaje' => 'El servicio de descarga no logró conectarse a SUNAT a tiempo. Intenta nuevamente en unos minutos. Te queda 1 intento; espera unos minutos antes de reintentar.']);
        $this->assertSame(10, (int) JsonpeConsumo::sum('creditos'));
        $this->assertTrue($this->getJson("/descarga-sunat/listado/{$id}")->json('items.'.$validos[0].'.habilitado'));

        // 2º fallo: sin intentos, la muestra queda bloqueada.
        $this->postJson("/descarga-sunat/listado/{$id}/muestra", ['indice' => $validos[1]])
            ->assertStatus(422)
            ->assertJsonFragment(['mensaje' => 'El servicio de descarga no logró conectarse a SUNAT a tiempo. Intenta nuevamente en unos minutos. Ya no quedan intentos para la muestra de este listado. Contáctanos y te ayudamos con la descarga.']);
        $this->assertSame(20, (int) JsonpeConsumo::sum('creditos'));

        // 3er intento: rechazado sin llamar a json.pe.
        $this->postJson("/descarga-sunat/listado/{$id}/muestra", ['indice' => $validos[0]])->assertStatus(409);
        $this->assertSame(2, count(Http::recorded(fn (HttpRequest $r) => str_contains($r->url(), '/sunat/xml'))));
        $this->assertSame(20, (int) JsonpeConsumo::sum('creditos'));
    }

    public function test_consulta_individual_fallida_en_jsonpe_consume_el_cupo(): void
    {
        $this->fakeSunat(errorJsonpe: 'Timeout');

        $datos = [
            'ruc' => self::RUC, 'sol_user' => 'U', 'sol_password' => 'c', 'ruc_emisor' => '20999999991',
            'tipo_comprobante' => '01', 'serie' => 'F001', 'correlativo' => '2', 'consentimiento' => '1',
        ];

        $this->postJson('/descarga-sunat/consultar', $datos)->assertStatus(422);
        $this->postJson('/descarga-sunat/consultar', $datos)->assertStatus(429);

        $this->assertSame(10, (int) JsonpeConsumo::sum('creditos'));
    }

    public function test_valida_periodo(): void
    {
        $this->postJson('/descarga-sunat/listado', $this->datosListado(['periodo' => '2026-13']))->assertStatus(422);
        $this->postJson('/descarga-sunat/listado', $this->datosListado(['periodo' => now()->addMonths(2)->format('Y-m')]))->assertStatus(422);
    }

    public function test_usa_la_cache_sin_gastar_creditos(): void
    {
        $this->fakeSunat(5);
        $id = $this->iniciar();
        $valido = collect($this->getJson("/descarga-sunat/listado/{$id}")->json('items'))->where('habilitado', true)->first()['indice'];

        $this->post("/descarga-sunat/listado/{$id}/muestra", ['indice' => $valido])->assertOk();

        // Otro listado (otro RUC) que incluye el mismo comprobante: sale de la caché.
        $id2 = $this->iniciar(['ruc' => '20100000002']);
        $resp = $this->post("/descarga-sunat/listado/{$id2}/muestra", ['indice' => $valido])->assertOk();
        $resp->assertHeader('X-Comprobante-Origen', 'cache');

        $this->assertSame(10, (int) JsonpeConsumo::sum('creditos'));
    }

    public function test_las_credenciales_no_quedan_en_la_base_de_datos(): void
    {
        $this->fakeSunat(5);
        $id = $this->iniciar();
        $valido = collect($this->getJson("/descarga-sunat/listado/{$id}")->json('items'))->where('habilitado', true)->first()['indice'];
        $this->post("/descarga-sunat/listado/{$id}/muestra", ['indice' => $valido])->assertOk();

        $this->assertSame(0, SireCredencial::count());

        $volcado = '';
        foreach (DB::select("select name from sqlite_master where type = 'table'") as $tabla) {
            $volcado .= json_encode(DB::table($tabla->name)->get());
        }
        foreach (['clave-sol-secreta', 'client-secret-xyz'] as $secreto) {
            $this->assertStringNotContainsString($secreto, $volcado);
        }
    }

    public function test_consulta_individual_no_llama_a_sunat_pdf(): void
    {
        $this->fakeSunat();

        $resp = $this->post('/descarga-sunat/consultar', [
            'ruc' => self::RUC,
            'sol_user' => 'USUARIO1',
            'sol_password' => 'clave',
            'ruc_emisor' => '20999999991',
            'tipo_comprobante' => '01',
            'serie' => 'F001',
            'correlativo' => '2',
            'consentimiento' => '1',
        ]);

        $resp->assertOk();
        $this->assertContains('F001-2-referencial.pdf', $this->archivosDelZip($resp->streamedContent()));
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), '/sunat/pdf'));
        $this->assertSame(1, (int) Cache::get('descarga:sunat:global:'.now()->toDateString()));
    }

    public function test_token_sunat_no_se_reutiliza_con_otra_clave(): void
    {
        config(['consultas.sunat_preview_por_ip_ruc_dia' => 5]);
        $this->fakeSunat(3);
        $this->iniciar();
        // Mismo Client ID y usuario, otra clave: debe pedir un token nuevo a SUNAT.
        $this->iniciar(['ruc' => self::RUC, 'sol_password' => 'otra-clave', 'periodo' => '2026-09']);

        Http::assertSentCount(8);
        $this->assertCount(2, Http::recorded(fn (HttpRequest $r) => str_contains($r->url(), 'seguridad.test')));
    }

    public function test_parser_extrae_el_detalle_para_el_pdf(): void
    {
        $d = app(XmlComprobanteParser::class)->detalle(self::xmlFactura());

        $this->assertSame('F001-1', $d['numero']);
        $this->assertSame('20999999991', $d['emisor']['ruc']);
        $this->assertSame('CLIENTE E.I.R.L.', $d['receptor']['nombre']);
        $this->assertSame('6', $d['receptor']['tipo_doc']);
        $this->assertSame(118.0, $d['total']);
        $this->assertSame(18.0, $d['igv']);
        $this->assertCount(1, $d['items']);
        $this->assertSame('NIU', $d['items'][0]['unidad']);
    }

    private function archivosDelZip(string $bytes): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'zip_');
        file_put_contents($tmp, $bytes);
        $zip = new ZipArchive;
        $zip->open($tmp);
        $nombres = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nombres[] = $zip->getNameIndex($i);
        }
        $zip->close();
        @unlink($tmp);

        return $nombres;
    }
}
