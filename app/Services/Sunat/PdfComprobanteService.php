<?php

namespace App\Services\Sunat;

use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Genera una representación REFERENCIAL en PDF a partir del XML del comprobante,
 * sin consumir créditos de json.pe. No es la representación impresa oficial
 * (no lleva QR ni código hash de SUNAT).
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

    public function __construct(private readonly XmlComprobanteParser $parser) {}

    /**
     * @throws \Throwable si el XML no se puede interpretar
     */
    public function generar(string $xml, ?string $tipoEsperado = null): string
    {
        $datos = $this->parser->detalle($xml, $tipoEsperado);

        return Pdf::loadView('pdf.comprobante', [
            'c' => $datos,
            'tipoNombre' => self::TIPOS[$datos['tipo'] ?? ''] ?? 'Comprobante electrónico',
        ])->setPaper('a4')
            ->setOption('isFontSubsettingEnabled', true)
            ->output();
    }
}
