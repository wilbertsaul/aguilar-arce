<?php

namespace App\Http\Controllers;

use App\Models\Comprobante;
use App\Services\Facturacion\EnvioSunat;
use App\Services\Sunat\PdfComprobanteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Descarga del XML firmado, el CDR y el PDF de un comprobante de la cuenta. */
class VentaArchivoController extends Controller
{
    public function __invoke(Request $request, int $comprobante, string $tipo, PdfComprobanteService $pdf): Response
    {
        $cuenta = $request->attributes->get('cuenta');

        // Solo comprobantes de empresas de la cuenta del usuario.
        $c = Comprobante::whereIn('empresa_id', $cuenta->empresas()->withTrashed()->select('id'))
            ->findOrFail($comprobante);
        $disco = Storage::disk(EnvioSunat::DISK);
        $nombre = $c->nombre_xml ?: $c->empresa->ruc.'-'.$c->tipo_doc.'-'.$c->numeroCompleto();

        return match ($tipo) {
            'xml' => $c->xml_path && $disco->exists($c->xml_path)
                ? $disco->download($c->xml_path, $nombre.'.xml')
                : abort(404, 'El XML aún no se ha generado.'),
            'cdr' => $c->cdr_path && $disco->exists($c->cdr_path)
                ? $disco->download($c->cdr_path, 'R-'.$nombre.'.zip')
                : abort(404, 'SUNAT aún no ha devuelto la constancia (CDR).'),
            'pdf' => $c->xml_path && $disco->exists($c->xml_path)
                ? response($pdf->generar($disco->get($c->xml_path), null, $c->ambiente === 'beta'), 200, [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="'.$nombre.'.pdf"',
                ])
                : abort(404, 'El PDF estará disponible cuando el comprobante se envíe a SUNAT.'),
            default => abort(404),
        };
    }
}
