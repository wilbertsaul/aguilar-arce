<?php

namespace App\Services\Sunat;

use Carbon\Carbon;
use RuntimeException;
use SimpleXMLElement;

class XmlComprobanteParser
{
    private const NS_CBC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2';
    private const NS_CAC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2';

    public function parse(string $contenido, ?string $tipoEsperado = null): array
    {
        $xml = $this->cargar($contenido);

        $fecha = $this->primerXpath($xml, '//cbc:IssueDate');

        if ($fecha === null) {
            throw new RuntimeException('El XML no contiene la fecha de emisión (cbc:IssueDate).');
        }

        $moneda = strtoupper((string) $this->primerXpath($xml, '//cbc:DocumentCurrencyCode')) ?: 'PEN';

        return [
            'fecha_emision' => $this->normalizarFecha($fecha),
            'moneda' => substr($moneda, 0, 3),
            'importe_total' => $this->importeTotal($xml),
            'razon_social_emisor' => $this->primerXpath($xml, '//cac:AccountingSupplierParty//cac:PartyLegalEntity/cbc:RegistrationName'),
            'numero' => $this->primerXpath($xml, '//cbc:ID'),
            'tipo_comprobante' => $this->tipoComprobante($xml) ?? $tipoEsperado,
        ];
    }

    /**
     * Datos completos para generar la representación impresa en PDF.
     *
     * @return array{
     *   tipo: ?string, numero: ?string, fecha_emision: string, hora_emision: ?string, moneda: string,
     *   emisor: array{ruc: ?string, razon_social: ?string, nombre_comercial: ?string, direccion: ?string},
     *   receptor: array{tipo_doc: ?string, numero_doc: ?string, nombre: ?string, direccion: ?string},
     *   items: list<array{cantidad: float, unidad: ?string, descripcion: string, valor_unitario: float, importe: float}>,
     *   subtotal: ?float, igv: ?float, total: float, documento_referencia: ?string, leyendas: list<string>
     * }
     */
    public function detalle(string $contenido, ?string $tipoEsperado = null): array
    {
        $xml = $this->cargar($contenido);
        $base = $this->parse($contenido, $tipoEsperado);

        $items = [];
        $lineas = $xml->xpath('/*/cac:InvoiceLine | /*/cac:CreditNoteLine | /*/cac:DebitNoteLine') ?: [];

        foreach ($lineas as $linea) {
            $this->registrarNs($linea);

            $cantidadNodo = ($linea->xpath('cbc:InvoicedQuantity | cbc:CreditedQuantity | cbc:DebitedQuantity') ?: [])[0] ?? null;

            $items[] = [
                'cantidad' => $cantidadNodo !== null ? (float) $cantidadNodo : 0.0,
                'unidad' => $cantidadNodo !== null ? ((string) $cantidadNodo['unitCode'] ?: null) : null,
                'codigo' => $this->primerXpath($linea, 'cac:Item/cac:SellersItemIdentification/cbc:ID'),
                'descripcion' => trim(preg_replace('/\s+/u', ' ', implode(' ', array_map('strval', $linea->xpath('cac:Item/cbc:Description') ?: [])))) ?: '—',
                'valor_unitario' => (float) $this->primerXpath($linea, 'cac:Price/cbc:PriceAmount'),
                'importe' => (float) $this->primerXpath($linea, 'cbc:LineExtensionAmount'),
                'icbper' => $this->sumaTributo($linea, 'cac:TaxTotal/cac:TaxSubtotal', '7152', 'cbc:TaxAmount'),
            ];
        }

        $total = $this->primerXpath($xml, '/*/cac:LegalMonetaryTotal/cbc:PayableAmount | /*/cac:RequestedMonetaryTotal/cbc:PayableAmount');
        $subtotal = $this->primerXpath($xml, '/*/cac:LegalMonetaryTotal/cbc:LineExtensionAmount | /*/cac:RequestedMonetaryTotal/cbc:LineExtensionAmount');
        $igv = $this->primerXpath($xml, '/*/cac:TaxTotal/cbc:TaxAmount');

        $leyendas = array_values(array_filter(array_map(
            fn ($n) => trim((string) $n),
            $xml->xpath('/*/cbc:Note') ?: []
        )));

        // Totales por tipo de afectación (catálogo 05) a nivel de cabecera.
        $sub = '/*/cac:TaxTotal/cac:TaxSubtotal';
        $monetario = '/*/cac:LegalMonetaryTotal | /*/cac:RequestedMonetaryTotal';
        $descuentoGlobal = 0.0;
        $cargosGlobales = 0.0;
        foreach ($xml->xpath('/*/cac:AllowanceCharge') ?: [] as $ac) {
            $this->registrarNs($ac);
            $monto = (float) $this->primerXpath($ac, 'cbc:Amount');
            if (strtolower((string) $this->primerXpath($ac, 'cbc:ChargeIndicator')) === 'true') {
                $cargosGlobales += $monto;
            } else {
                $descuentoGlobal += $monto;
            }
        }

        $direccionEmisor = $this->primerXpath($xml, '/*/cac:AccountingSupplierParty/cac:Party/cac:PartyLegalEntity/cac:RegistrationAddress/cac:AddressLine/cbc:Line');
        $ubicacionEmisor = implode('-', array_filter([
            $this->primerXpath($xml, '/*/cac:AccountingSupplierParty/cac:Party/cac:PartyLegalEntity/cac:RegistrationAddress/cbc:CityName'),
            $this->primerXpath($xml, '/*/cac:AccountingSupplierParty/cac:Party/cac:PartyLegalEntity/cac:RegistrationAddress/cbc:CountrySubentity'),
            $this->primerXpath($xml, '/*/cac:AccountingSupplierParty/cac:Party/cac:PartyLegalEntity/cac:RegistrationAddress/cbc:District'),
        ])) ?: null;

        $extra = [
            'fecha_vencimiento' => $this->primerXpath($xml, '/*/cbc:DueDate | /*/cac:PaymentTerms/cbc:PaymentDueDate'),
            'forma_pago' => $this->primerXpath($xml, "/*/cac:PaymentTerms[cbc:ID='FormaPago']/cbc:PaymentMeansID"),
            'hash' => $this->primerXpath($xml, '//*[local-name()="DigestValue"]'),
            'motivo' => $this->primerXpath($xml, '/*/cac:DiscrepancyResponse/cbc:Description'),
            // Textos libres del emisor (ext:ExtensionContent/CustomText/Text[@name]).
            'textos' => array_values(array_filter(array_map(
                fn ($n) => ['nombre' => trim((string) $n['name']), 'valor' => trim((string) $n)],
                $xml->xpath('//*[local-name()="CustomText"]/*[local-name()="Text"]') ?: []
            ), fn ($t) => $t['nombre'] !== '' || $t['valor'] !== '')),
            'totales' => [
                'descuento_global' => $descuentoGlobal,
                'gravado' => $this->sumaTributo($xml, $sub, '1000', 'cbc:TaxableAmount'),
                'inafecto' => $this->sumaTributo($xml, $sub, '9998', 'cbc:TaxableAmount'),
                'exonerado' => $this->sumaTributo($xml, $sub, '9997', 'cbc:TaxableAmount'),
                'gratuito' => $this->sumaTributo($xml, $sub, '9996', 'cbc:TaxableAmount'),
                'exportacion' => $this->sumaTributo($xml, $sub, '9995', 'cbc:TaxableAmount'),
                'descuentos' => (float) $this->primerXpath($xml, "({$monetario})/cbc:AllowanceTotalAmount"),
                'otros_tributos' => $this->sumaTributo($xml, $sub, '9999', 'cbc:TaxAmount'),
                'otros_cargos' => (float) ($this->primerXpath($xml, "({$monetario})/cbc:ChargeTotalAmount") ?? $cargosGlobales),
                'isc' => $this->sumaTributo($xml, $sub, '2000', 'cbc:TaxAmount'),
                'igv' => $this->sumaTributo($xml, $sub, '1000', 'cbc:TaxAmount') + $this->sumaTributo($xml, $sub, '1016', 'cbc:TaxAmount'),
                'icbper' => $this->sumaTributo($xml, $sub, '7152', 'cbc:TaxAmount'),
                'anticipos' => (float) $this->primerXpath($xml, "({$monetario})/cbc:PrepaidAmount"),
            ],
        ];

        return $extra + [
            'tipo' => $base['tipo_comprobante'],
            'numero' => $this->primerXpath($xml, '/*/cbc:ID'),
            'fecha_emision' => $base['fecha_emision'],
            'hora_emision' => $this->primerXpath($xml, '/*/cbc:IssueTime'),
            'moneda' => $base['moneda'],
            'emisor' => [
                'ruc' => $this->primerXpath($xml, '/*/cac:AccountingSupplierParty/cac:Party/cac:PartyIdentification/cbc:ID'),
                'razon_social' => $this->primerXpath($xml, '/*/cac:AccountingSupplierParty/cac:Party/cac:PartyLegalEntity/cbc:RegistrationName'),
                'nombre_comercial' => $this->primerXpath($xml, '/*/cac:AccountingSupplierParty/cac:Party/cac:PartyName/cbc:Name'),
                'direccion' => $direccionEmisor,
                'ubicacion' => $ubicacionEmisor,
            ],
            'receptor' => [
                'tipo_doc' => $this->primerXpath($xml, '/*/cac:AccountingCustomerParty/cac:Party/cac:PartyIdentification/cbc:ID/@schemeID'),
                'numero_doc' => $this->primerXpath($xml, '/*/cac:AccountingCustomerParty/cac:Party/cac:PartyIdentification/cbc:ID'),
                'nombre' => $this->primerXpath($xml, '/*/cac:AccountingCustomerParty/cac:Party/cac:PartyLegalEntity/cbc:RegistrationName'),
                'direccion' => $this->primerXpath($xml, '/*/cac:AccountingCustomerParty/cac:Party/cac:PartyLegalEntity/cac:RegistrationAddress/cac:AddressLine/cbc:Line'),
            ],
            'items' => $items,
            'subtotal' => $subtotal !== null ? (float) $subtotal : null,
            'igv' => $igv !== null ? (float) $igv : null,
            'total' => $total !== null ? (float) $total : $base['importe_total'],
            'documento_referencia' => $this->primerXpath($xml, '/*/cac:DiscrepancyResponse/cbc:ReferenceID | /*/cac:BillingReference/cac:InvoiceDocumentReference/cbc:ID'),
            'leyendas' => $leyendas,
        ];
    }

    /**
     * Suma $campo de los TaxSubtotal cuyo tributo (catálogo 05) es $codigo.
     */
    private function sumaTributo(SimpleXMLElement $nodo, string $rutaSubtotales, string $codigo, string $campo): float
    {
        $suma = 0.0;
        foreach ($nodo->xpath($rutaSubtotales) ?: [] as $subtotal) {
            $this->registrarNs($subtotal);
            if ($this->primerXpath($subtotal, 'cac:TaxCategory/cac:TaxScheme/cbc:ID') === $codigo) {
                $suma += (float) $this->primerXpath($subtotal, $campo);
            }
        }

        return round($suma, 2);
    }

    private function registrarNs(SimpleXMLElement $nodo): void
    {
        $nodo->registerXPathNamespace('cbc', self::NS_CBC);
        $nodo->registerXPathNamespace('cac', self::NS_CAC);
    }

    private function cargar(string $contenido): SimpleXMLElement
    {
        $contenido = trim($contenido);

        if ($contenido === '') {
            throw new RuntimeException('El XML llegó vacío.');
        }

        $anterior = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($contenido, SimpleXMLElement::class, LIBXML_NONET);
        $errores = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);

        if ($xml === false) {
            $detalle = isset($errores[0]) ? trim($errores[0]->message) : 'XML inválido';
            throw new RuntimeException("No se pudo interpretar el XML: {$detalle}");
        }

        $xml->registerXPathNamespace('cbc', self::NS_CBC);
        $xml->registerXPathNamespace('cac', self::NS_CAC);

        return $xml;
    }

    private function primerXpath(SimpleXMLElement $xml, string $expresion): ?string
    {
        $nodos = $xml->xpath($expresion);

        if ($nodos === false || $nodos === []) {
            return null;
        }

        $valor = trim((string) $nodos[0]);

        return $valor === '' ? null : $valor;
    }

    private function tipoComprobante(SimpleXMLElement $xml): ?string
    {
        foreach (['//cbc:InvoiceTypeCode', '//cbc:CreditNoteTypeCode', '//cbc:DebitNoteTypeCode'] as $expresion) {
            $tipo = $this->primerXpath($xml, $expresion);

            if ($tipo !== null) {
                return $tipo;
            }
        }

        return null;
    }

    private function importeTotal(SimpleXMLElement $xml): float
    {
        $candidatos = [
            '//cac:LegalMonetaryTotal/cbc:PayableAmount',
            '//cac:LegalMonetaryTotal/cbc:TaxInclusiveAmount',
            '//cac:LegalMonetaryTotal/cbc:LineExtensionAmount',
        ];

        foreach ($candidatos as $expresion) {
            $valor = $this->primerXpath($xml, $expresion);

            if ($valor !== null) {
                return (float) str_replace(',', '', $valor);
            }
        }

        return 0.0;
    }

    private function normalizarFecha(string $fecha): string
    {
        $fecha = trim($fecha);

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $partes) === 1) {
            if (checkdate((int) $partes[2], (int) $partes[3], (int) $partes[1])) {
                return $fecha;
            }
        }

        if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $fecha, $partes) === 1) {
            if (checkdate((int) $partes[2], (int) $partes[1], (int) $partes[3])) {
                return "{$partes[3]}-{$partes[2]}-{$partes[1]}";
            }
        }

        try {
            return Carbon::parse($fecha)->format('Y-m-d');
        } catch (\Throwable) {
            throw new RuntimeException("La fecha de emisión del XML no es válida: {$fecha}");
        }
    }
}