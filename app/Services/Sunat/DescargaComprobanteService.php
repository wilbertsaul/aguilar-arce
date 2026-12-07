<?php

namespace App\Services\Sunat;

use App\Services\Creditos\ComprobanteCacheService;
use App\Services\Creditos\JsonpeLedger;
use App\Services\JsonPe\JsonPeClientService;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Descarga de un comprobante para los flujos públicos con el mínimo consumo
 * de créditos json.pe:
 *  - caché de comprobantes  → 0 créditos
 *  - /sunat/xml (trae el CDR en el ZIP casi siempre) → `jsonpe.costo_xml`
 *  - el PDF se genera localmente desde el XML (nunca /sunat/pdf).
 */
class DescargaComprobanteService
{
    public function __construct(
        private readonly JsonPeClientService $jsonpe,
        private readonly ComprobanteCacheService $cache,
        private readonly JsonpeLedger $ledger,
        private readonly PdfComprobanteService $pdf,
    ) {}

    /**
     * @return array{zip: string, nombre: string, origen: string, creditos: int, cdr: bool, pdf: string}
     *   pdf: 'cache' (PDF guardado), 'generado' (desde el XML) o 'ninguno'
     */
    public function descargar(
        string $ruc,
        string $solUser,
        string $solPassword,
        string $rucEmisor,
        string $tipo,
        string $serie,
        string $correlativo,
        string $funcion = 'descarga_simulador',
        ?int $userId = null,
    ): array {
        $hash = $this->cache->hash($rucEmisor, $tipo, $serie, $correlativo);
        $datos = $this->cache->get($hash);
        $origen = 'cache';
        $creditos = 0;

        if ($datos === null) {
            if (! $this->jsonpe->isConfigured()) {
                throw new DescargaException('El servicio de descarga no está configurado.', 503);
            }

            $costo = (int) config('jsonpe.costo_xml', 10);

            if (! $this->ledger->tienePresupuesto($funcion, $costo)) {
                throw new DescargaException('Servicio temporalmente sin capacidad. Intente mañana.', 503);
            }

            try {
                $datos = $this->jsonpe->descargarXml($ruc, $solUser, $solPassword, $rucEmisor, $tipo, $serie, $correlativo);
            } catch (Throwable $e) {
                // json.pe cobra también los intentos fallidos (p. ej. timeout
                // en el login SOL): se registran para que el presupuesto
                // mensual refleje el gasto real.
                $this->ledger->registrar($funcion, $costo, $userId, "{$rucEmisor}-{$tipo}-{$serie}-{$correlativo}", [
                    'origen' => 'jsonpe',
                    'documentos' => 'xml',
                    'fallido' => true,
                    'error' => mb_substr($e->getMessage(), 0, 200),
                ]);

                throw new LlamadaJsonpeFallida($e);
            }

            $creditos = $costo;
            $origen = 'jsonpe';

            if (empty($datos['cdr'])) {
                try {
                    $cdr = $this->jsonpe->descargarCdr($rucEmisor, $tipo, $serie, $correlativo);
                    if ($cdr !== null) {
                        $datos['cdr'] = $cdr['cdr'];
                        $datos['cdr_nombre'] = $cdr['cdr_nombre'];
                    }
                } catch (Throwable) {
                    // Respaldo opcional: /sunat/cdr no está disponible hoy en json.pe.
                }
            }

            $datos['pdf'] = null;
            $this->cache->put($hash, $rucEmisor, $tipo, $serie, $correlativo, $datos, (int) config('jsonpe.cache_comprobantes_dias', 30));

            $this->ledger->registrar($funcion, $creditos, $userId, "{$rucEmisor}-{$tipo}-{$serie}-{$correlativo}", [
                'origen' => 'jsonpe',
                'documentos' => 'xml',
            ]);
        }

        return $this->empaquetar($datos, $rucEmisor, $tipo, $serie, $correlativo) + [
            'origen' => $origen,
            'creditos' => $creditos,
        ];
    }

    /**
     * @return array{zip: string, nombre: string, cdr: bool, pdf: string}
     */
    private function empaquetar(array $datos, string $rucEmisor, string $tipo, string $serie, string $correlativo): array
    {
        $base = "{$serie}-{$correlativo}";
        $leeme = [];

        $pdfModo = 'ninguno';
        $pdfBytes = null;
        $pdfNombre = "{$base}.pdf";

        if (! empty($datos['pdf'])) {
            // PDF oficial guardado en caché por descargas anteriores (sin costo).
            $pdfBytes = $datos['pdf'];
            $pdfModo = 'cache';
        } else {
            try {
                $pdfBytes = $this->pdf->generar($datos['xml'], $tipo);
                $pdfNombre = "{$base}-referencial.pdf";
                $pdfModo = 'generado';
                $leeme[] = "- {$pdfNombre}: representación referencial generada a partir del XML. No es la representación impresa oficial (no incluye QR ni hash de SUNAT). El documento con validez legal es el XML firmado.";
            } catch (Throwable $e) {
                report($e);
                $leeme[] = '- No se pudo generar el PDF porque el XML no se pudo interpretar. El XML incluido es el documento válido.';
            }
        }

        if (empty($datos['cdr'])) {
            $leeme[] = '- CDR: SUNAT no incluyó la Constancia de Recepción (CDR) para este comprobante. Esto es normal en algunos casos (por ejemplo, boletas informadas por resumen diario) y no es un error.';
        }

        $tmp = tempnam(sys_get_temp_dir(), 'descarga_');
        $zip = new ZipArchive;

        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el archivo ZIP.');
        }

        $zip->addFromString($datos['xml_nombre'] ?: "{$rucEmisor}-{$tipo}-{$base}.xml", $datos['xml']);

        if (! empty($datos['cdr'])) {
            $zip->addFromString($datos['cdr_nombre'] ?: "R-{$rucEmisor}-{$tipo}-{$base}.xml", $datos['cdr']);
        }

        if ($pdfBytes !== null) {
            $zip->addFromString($pdfNombre, $pdfBytes);
        }

        if ($leeme !== []) {
            $zip->addFromString('LEEME.txt', "Comprobante {$rucEmisor}-{$tipo}-{$base}\r\n\r\n".implode("\r\n", $leeme)."\r\n");
        }

        $zip->close();

        return [
            'zip' => $tmp,
            'nombre' => "{$rucEmisor}-{$tipo}-{$base}.zip",
            'cdr' => ! empty($datos['cdr']),
            'pdf' => $pdfModo,
        ];
    }
}
