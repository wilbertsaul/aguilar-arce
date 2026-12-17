<?php

namespace App\Http\Controllers;

use App\Models\Cotizacion;
use App\Services\Pos\CotizacionPdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** PDF de una cotización de una empresa accesible donde el usuario puede vender. */
class CotizacionPdfController extends Controller
{
    public function __invoke(Request $request, int $cotizacion, CotizacionPdf $pdf): Response
    {
        $user = $request->user();
        $c = Cotizacion::whereIn('empresa_id', $user->idsConPermiso('vender'))->findOrFail($cotizacion);

        return response($pdf->generar($c), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$pdf->nombre($c).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
