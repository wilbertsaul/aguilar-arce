<?php

namespace Tests\Feature;

use App\Jobs\DescargarComprobanteLote;
use App\Jobs\EmpaquetarLote;
use App\Models\JsonpeConsumo;
use App\Models\Lote;
use App\Models\LoteItem;
use App\Models\SireCredencial;
use App\Models\User;
use App\Services\Sunat\PdfComprobanteService;
use App\Services\Sunat\XmlComprobanteParser;
use App\Support\NumeroALetras;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class DescargaLotePdfTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Bus::fake([EmpaquetarLote::class]);

        config([
            'services.jsonpe.key' => 'token-de-prueba',
            'services.jsonpe.base_url' => 'https://jsonpe.test/api',
        ]);
    }

    /** Factura con los campos que muestra la representación de SUNAT. */
    private static function xmlCompleto(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"
  xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"
  xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2"
  xmlns:ext="urn:oasis:names:specification:ubl:schema:xsd:CommonExtensionComponents-2"
  xmlns:ds="http://www.w3.org/2000/09/xmldsig#">
  <ext:UBLExtensions><ext:UBLExtension><ext:ExtensionContent>
    <ds:Signature><ds:SignedInfo><ds:Reference><ds:DigestValue>HASHDEPRUEBA=</ds:DigestValue></ds:Reference></ds:SignedInfo></ds:Signature>
  </ext:ExtensionContent></ext:UBLExtension>
  <ext:UBLExtension><ext:ExtensionContent><CustomText><Text name="Caja">004</Text><Text name="Cajero">ANA</Text></CustomText></ext:ExtensionContent></ext:UBLExtension></ext:UBLExtensions>
  <cbc:ID>F001-00000123</cbc:ID>
  <cbc:IssueDate>2026-07-10</cbc:IssueDate>
  <cbc:IssueTime>12:00:00</cbc:IssueTime>
  <cbc:DueDate>2026-07-10</cbc:DueDate>
  <cbc:InvoiceTypeCode listID="0101">01</cbc:InvoiceTypeCode>
  <cbc:Note languageLocaleID="1000">CIENTO DIECIOCHO Y 50/100 SOLES</cbc:Note>
  <cbc:DocumentCurrencyCode>PEN</cbc:DocumentCurrencyCode>
  <cac:AccountingSupplierParty><cac:Party>
    <cac:PartyIdentification><cbc:ID schemeID="6">20999999991</cbc:ID></cac:PartyIdentification>
    <cac:PartyLegalEntity><cbc:RegistrationName>PROVEEDOR S.A.C.</cbc:RegistrationName>
      <cac:RegistrationAddress><cbc:CityName>Cusco</cbc:CityName><cbc:CountrySubentity>Cusco</cbc:CountrySubentity><cbc:District>Wanchaq</cbc:District></cac:RegistrationAddress>
    </cac:PartyLegalEntity>
  </cac:Party></cac:AccountingSupplierParty>
  <cac:AccountingCustomerParty><cac:Party>
    <cac:PartyIdentification><cbc:ID schemeID="6">20100000001</cbc:ID></cac:PartyIdentification>
    <cac:PartyLegalEntity><cbc:RegistrationName>CLIENTE E.I.R.L.</cbc:RegistrationName></cac:PartyLegalEntity>
  </cac:Party></cac:AccountingCustomerParty>
  <cac:PaymentTerms><cbc:ID>FormaPago</cbc:ID><cbc:PaymentMeansID>Contado</cbc:PaymentMeansID></cac:PaymentTerms>
  <cac:TaxTotal>
    <cbc:TaxAmount currencyID="PEN">18.50</cbc:TaxAmount>
    <cac:TaxSubtotal><cbc:TaxableAmount currencyID="PEN">100.00</cbc:TaxableAmount><cbc:TaxAmount currencyID="PEN">18.00</cbc:TaxAmount>
      <cac:TaxCategory><cac:TaxScheme><cbc:ID>1000</cbc:ID></cac:TaxScheme></cac:TaxCategory></cac:TaxSubtotal>
    <cac:TaxSubtotal><cbc:TaxableAmount currencyID="PEN">5.00</cbc:TaxableAmount><cbc:TaxAmount currencyID="PEN">0.00</cbc:TaxAmount>
      <cac:TaxCategory><cac:TaxScheme><cbc:ID>9997</cbc:ID></cac:TaxScheme></cac:TaxCategory></cac:TaxSubtotal>
    <cac:TaxSubtotal><cbc:TaxAmount currencyID="PEN">0.50</cbc:TaxAmount>
      <cac:TaxCategory><cac:TaxScheme><cbc:ID>7152</cbc:ID></cac:TaxScheme></cac:TaxCategory></cac:TaxSubtotal>
  </cac:TaxTotal>
  <cac:LegalMonetaryTotal>
    <cbc:LineExtensionAmount currencyID="PEN">105.00</cbc:LineExtensionAmount>
    <cbc:PayableAmount currencyID="PEN">123.50</cbc:PayableAmount>
  </cac:LegalMonetaryTotal>
  <cac:InvoiceLine>
    <cbc:ID>1</cbc:ID>
    <cbc:InvoicedQuantity unitCode="NIU">1</cbc:InvoicedQuantity>
    <cbc:LineExtensionAmount currencyID="PEN">84.70</cbc:LineExtensionAmount>
    <cac:TaxTotal><cac:TaxSubtotal><cbc:TaxAmount currencyID="PEN">0.50</cbc:TaxAmount>
      <cac:TaxCategory><cac:TaxScheme><cbc:ID>7152</cbc:ID></cac:TaxScheme></cac:TaxCategory></cac:TaxSubtotal></cac:TaxTotal>
    <cac:Item><cbc:Description>Zapatilla   modelo  X</cbc:Description><cac:SellersItemIdentification><cbc:ID>COD-1</cbc:ID></cac:SellersItemIdentification></cac:Item>
    <cac:Price><cbc:PriceAmount currencyID="PEN">84.70339</cbc:PriceAmount></cac:Price>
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

    private function crearLote(): array
    {
        $user = User::factory()->create(['sin_limites' => true]);
        SireCredencial::create([
            'user_id' => $user->id, 'ruc' => '20100000001',
            'sol_usuario' => 'USUARIO', 'sol_clave' => 'clave-prueba',
            'client_id' => 'cid', 'client_secret' => 'csecret',
        ]);
        $lote = Lote::create(['user_id' => $user->id, 'ruc' => '20100000001', 'periodo' => '202607', 'estado' => 'procesando', 'total_items' => 1]);
        $item = LoteItem::create([
            'lote_id' => $lote->id, 'ruc_emisor' => '20999999991', 'tipo_comprobante' => '01',
            'serie' => 'F001', 'correlativo' => '123', 'estado' => 'pendiente',
        ]);

        return [$lote, $item];
    }

    public function test_lote_pide_solo_el_xml_y_genera_el_pdf_localmente(): void
    {
        Http::fake([
            'jsonpe.test/api/sunat/xml' => Http::response(['data' => ['xml_base64' => self::zipBase64([
                '20999999991-01-F001-123.xml' => self::xmlCompleto(),
                'R-20999999991-01-F001-123.xml' => '<ApplicationResponse/>',
            ])]]),
            'jsonpe.test/*' => Http::response(['message' => 'no esperado'], 500),
        ]);
        [$lote, $item] = $this->crearLote();

        app()->call([new DescargarComprobanteLote($lote->id, $item->id), 'handle']);

        $this->assertSame('ok', $item->fresh()->estado);
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), '/sunat/pdf'));
        $this->assertSame(10, (int) JsonpeConsumo::sum('creditos'));
        $this->assertSame(10, $lote->fresh()->creditos_jsonpe);

        $pdf = Storage::disk('local')->get("descargas/{$lote->id}/20999999991/F001-123/F001-123.pdf");
        $this->assertStringStartsWith('%PDF', $pdf);
    }

    public function test_lote_registra_el_costo_de_una_llamada_fallida_y_no_reintenta(): void
    {
        Http::fake(['jsonpe.test/*' => Http::response(['message' => "Timeout en paso 'formulario_login'"], 500)]);
        [$lote, $item] = $this->crearLote();

        app()->call([new DescargarComprobanteLote($lote->id, $item->id), 'handle']);

        $this->assertSame('error', $item->fresh()->estado);
        $consumo = JsonpeConsumo::sole();
        $this->assertSame(10, (int) $consumo->creditos);
        $this->assertTrue((bool) ($consumo->meta['fallido'] ?? false));
        $this->assertSame(1, (new DescargarComprobanteLote(1, 1))->tries);
    }

    public function test_parser_extrae_los_campos_de_la_representacion_sunat(): void
    {
        $d = app(XmlComprobanteParser::class)->detalle(self::xmlCompleto());

        $this->assertSame('2026-07-10', $d['fecha_vencimiento']);
        $this->assertSame('Contado', $d['forma_pago']);
        $this->assertSame('Cusco-Cusco-Wanchaq', $d['emisor']['ubicacion']);
        $this->assertSame('HASHDEPRUEBA=', $d['hash']);
        $this->assertSame([['nombre' => 'Caja', 'valor' => '004'], ['nombre' => 'Cajero', 'valor' => 'ANA']], $d['textos']);
        $this->assertSame(100.0, $d['totales']['gravado']);
        $this->assertSame(5.0, $d['totales']['exonerado']);
        $this->assertSame(18.0, $d['totales']['igv']);
        $this->assertSame(0.5, $d['totales']['icbper']);
        $this->assertSame('COD-1', $d['items'][0]['codigo']);
        $this->assertSame('Zapatilla modelo X', $d['items'][0]['descripcion']);
        $this->assertSame(0.5, $d['items'][0]['icbper']);
    }

    public function test_pdf_se_genera_desde_el_xml(): void
    {
        $pdf = app(PdfComprobanteService::class)->generar(self::xmlCompleto(), '01');

        $this->assertStringStartsWith('%PDF', $pdf);
    }

    public function test_importe_en_letras(): void
    {
        $this->assertSame('SESENTA Y 00/100 SOLES', NumeroALetras::importe(60));
        $this->assertSame('CIENTO VEINTITRÉS Y 50/100 SOLES', NumeroALetras::importe(123.5));
        $this->assertSame('CIEN Y 00/100 SOLES', NumeroALetras::importe(100));
        $this->assertSame('VEINTIÚN MIL Y 05/100 DÓLARES AMERICANOS', NumeroALetras::importe(21000.05, 'USD'));
        $this->assertSame('UN MILLÓN DOSCIENTOS MIL UNO Y 00/100 SOLES', NumeroALetras::importe(1200001));
    }
}
