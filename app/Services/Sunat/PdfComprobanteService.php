<?php

namespace App\Services\Sunat;

use App\Support\NumeroALetras;
use Barryvdh\DomPDF\Facade\Pdf;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Throwable;

/**
 * Genera la representación impresa en PDF a partir del XML del comprobante,
 * con el mismo formato que la de SUNAT, sin consumir créditos de json.pe.
 */
class PdfComprobanteService
{
    public const TIPOS = [
        '01' => 'Factura electrónica',
        '03' => 'Boleta de venta electrónica',
        '07' => 'Nota de crédito electrónica',
        '08' => 'Nota de débito electrónica',
        '09' => 'Guía de remisión electrónica',
        '20' => 'Comprobante de retención electrónico',
        '40' => 'Comprobante de percepción electrónico',
    ];

    /** Catálogo 06: tipo de documento de identidad. */
    public const DOCUMENTOS = ['6' => 'RUC', '1' => 'DNI', '4' => 'CARNET DE EXTRANJERÍA', '7' => 'PASAPORTE', '0' => 'DOC.', 'A' => 'CÉDULA DIPLOMÁTICA'];

    /** Unidades de medida más usadas (catálogo 03). */
    public const UNIDADES = [
        'NIU' => 'UNIDAD', 'ZZ' => 'UNIDAD', 'C62' => 'UNIDAD', 'KGM' => 'KILOGRAMO', 'GRM' => 'GRAMO',
        'LTR' => 'LITRO', 'MLT' => 'MILILITRO', 'GLL' => 'GALÓN', 'MTR' => 'METRO', 'MTK' => 'METRO CUADRADO',
        'MTQ' => 'METRO CÚBICO', 'BX' => 'CAJA', 'PK' => 'PAQUETE', 'DZN' => 'DOCENA', 'SET' => 'JUEGO',
        'PR' => 'PAR', 'BG' => 'BOLSA', 'BO' => 'BOTELLA', 'TNE' => 'TONELADA', 'HUR' => 'HORA',
        'DAY' => 'DÍA', 'MON' => 'MES', 'KT' => 'KIT', 'RO' => 'ROLLO', 'CEN' => 'CIENTO', 'MIL' => 'MILLAR',
    ];

    public const SIMBOLOS = ['PEN' => 'S/', 'USD' => 'US$', 'EUR' => '€'];

    public function __construct(private readonly XmlComprobanteParser $parser) {}

    /**
     * $prueba: comprobante del ambiente beta de SUNAT; el PDF lleva una marca
     * de agua para que nadie lo tome por un comprobante válido.
     *
     * $logo: PNG del logo del emisor. Solo en ventas propias; en Compras el
     * emisor es el proveedor y no lleva logo.
     *
     * @throws Throwable si el XML no se puede interpretar
     */
    public function generar(string $xml, ?string $tipoEsperado = null, bool $prueba = false, ?string $logo = null): string
    {
        $c = $this->parser->detalle($xml, $tipoEsperado);
        $tipoNombre = self::TIPOS[$c['tipo'] ?? ''] ?? 'Comprobante electrónico';

        return Pdf::loadView('pdf.comprobante', [
            'c' => $c,
            'tipoNombre' => $tipoNombre,
            'simbolo' => self::SIMBOLOS[$c['moneda']] ?? $c['moneda'],
            'monedaNombre' => NumeroALetras::MONEDAS[$c['moneda']] ?? $c['moneda'],
            'son' => NumeroALetras::importe((float) $c['total'], $c['moneda']),
            'documento' => self::DOCUMENTOS[$c['receptor']['tipo_doc'] ?? ''] ?? 'DOC.',
            'unidades' => self::UNIDADES,
            'qr' => $this->qr($c),
            'prueba' => $prueba,
            'logo' => $logo !== null ? 'data:image/png;base64,'.base64_encode($logo) : null,
            'leyenda' => 'Esta es una representación impresa de la '.mb_strtolower($tipoNombre)
                .', generada a partir de su XML. Puede verificarla en SUNAT utilizando su clave SOL.',
        ])->setPaper('a4')
            ->setOption('isFontSubsettingEnabled', true)
            ->output();
    }

    /**
     * QR con la estructura de SUNAT:
     * RUC|TIPO|SERIE|NÚMERO|IGV|TOTAL|FECHA|TIPO DOC ADQ.|NÚM. DOC ADQ.|HASH|
     */
    private function qr(array $c): ?string
    {
        [$serie, $numero] = array_pad(explode('-', (string) $c['numero'], 2), 2, '');

        $contenido = implode('|', [
            $c['emisor']['ruc'], $c['tipo'], $serie, $numero,
            number_format((float) ($c['totales']['igv'] ?? 0), 2, '.', ''),
            number_format((float) $c['total'], 2, '.', ''),
            $c['fecha_emision'],
            $c['receptor']['tipo_doc'], $c['receptor']['numero_doc'],
            $c['hash'],
        ]).'|';

        try {
            return (new QRCode(new QROptions([
                'outputType' => QROutputInterface::GDIMAGE_PNG,
                'eccLevel' => EccLevel::Q,
                'scale' => 4,
                'addQuietzone' => false,
                'outputBase64' => true,
            ])))->render($contenido);
        } catch (Throwable) {
            return null;
        }
    }
}
