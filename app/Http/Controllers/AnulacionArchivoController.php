<?php

namespace App\Http\Controllers;

use App\Models\SunatOperacion;
use App\Services\Facturacion\EnvioSunat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Descarga del XML y la constancia (CDR) de una anulación de la cuenta. */
class AnulacionArchivoController extends Controller
{
    public function __invoke(Request $request, int $operacion, string $tipo): Response
    {
        $cuenta = $request->attributes->get('cuenta');

        $op = SunatOperacion::whereIn('empresa_id', $cuenta->empresas()->withTrashed()->select('id'))->findOrFail($operacion);
        $ruta = $tipo === 'xml' ? $op->xml_path : $op->cdr_path;
        $disco = Storage::disk(EnvioSunat::DISK);

        abort_unless($ruta && $disco->exists($ruta), 404, $tipo === 'xml' ? 'No hay XML de esta anulación.' : 'SUNAT aún no devolvió la constancia.');

        $nombre = $op->empresa->ruc.'-'.$op->referencia;

        return $disco->download($ruta, $tipo === 'xml' ? $nombre.'.xml' : 'R-'.$nombre.'.zip');
    }
}
