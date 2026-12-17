<?php

namespace App\Http\Controllers;

use App\Livewire\Compras\Lista;
use App\Models\Lote;
use App\Models\LoteItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\Response;
use ZipArchive;

/** Archivos de Compras: XML/CDR/PDF de un comprobante, ZIP del periodo y Excel del listado. */
class CompraArchivoController extends Controller
{
    /** Lote de Compras de una empresa de la cuenta (o 404). */
    private function lote(Request $request, int $lote): Lote
    {
        return Lote::whereNotNull('empresa_id')
            ->whereIn('empresa_id', $request->user()->empresasAccesibles()->withTrashed()->select('empresas.id'))
            ->with('empresa')
            ->findOrFail($lote);
    }

    public function archivo(Request $request, int $item, string $tipo): Response
    {
        $item = LoteItem::whereHas('lote', fn ($q) => $q->whereNotNull('empresa_id')
            ->whereIn('empresa_id', $request->user()->empresasAccesibles()->withTrashed()->select('empresas.id')))
            ->where('estado', 'ok')
            ->findOrFail($item);

        $ruta = $item->archivo($tipo);
        $disco = Storage::disk('local');

        abort_unless($disco->exists($ruta), 404, $tipo === 'cdr' ? 'Este comprobante no trae constancia (CDR).' : 'Archivo no disponible.');

        $nombre = $item->ruc_emisor.'-'.$item->tipo_comprobante.'-'.$item->numero();

        if ($tipo === 'pdf') {
            return $disco->response($ruta, $nombre.'.pdf', ['Content-Type' => 'application/pdf']);
        }

        return $disco->download($ruta, ($tipo === 'cdr' ? 'R-' : '').$nombre.'.xml');
    }

    /** ZIP con lo descargado del periodo (se arma al pedirlo). */
    public function zip(Request $request, int $lote): Response
    {
        $lote = $this->lote($request, $lote);
        $disco = Storage::disk('local');
        $tmp = tempnam(sys_get_temp_dir(), 'compras');

        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $total = 0;

        // Solo los elegidos en la pantalla (guardados en la sesión), siempre dentro de este lote.
        $elegidos = $request->boolean('seleccion') ? (array) $request->session()->get('compras-zip.'.$lote->id, []) : null;

        foreach ($lote->items()->where('estado', 'ok')->when($elegidos !== null, fn ($q) => $q->whereIn('id', $elegidos))->cursor() as $item) {
            $carpeta = $item->ruc_emisor.'/'.$item->tipo_comprobante.'-'.$item->numero();

            foreach (['xml' => '', 'cdr' => 'R-', 'pdf' => ''] as $tipo => $prefijo) {
                $ruta = $item->archivo($tipo);

                if ($disco->exists($ruta)) {
                    $zip->addFile($disco->path($ruta), $carpeta.'/'.$prefijo.basename($ruta));
                    $total++;
                }
            }
        }

        $zip->close();

        abort_if($total === 0, 404, 'Aún no hay comprobantes descargados en este periodo.');

        return response()->download($tmp, "compras-{$lote->ruc}-{$lote->periodo}.zip", ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }

    /** Listado del periodo en Excel (lo que trae SIRE, descargado o no). */
    public function excel(Request $request, int $lote): Response
    {
        $lote = $this->lote($request, $lote);
        $tmp = tempnam(sys_get_temp_dir(), 'compras');

        $writer = new Writer;
        $writer->openToFile($tmp);
        $writer->getCurrentSheet()->setName('Compras '.$lote->periodo);
        $writer->addRow(Row::fromValues(['Fecha de emisión', 'RUC proveedor', 'Proveedor', 'Tipo', 'Serie', 'Número', 'Moneda', 'Total', 'Estado de descarga']));

        foreach ($lote->items()->orderBy('fecha_emision')->orderBy('id')->cursor() as $item) {
            $writer->addRow(Row::fromValues([
                $item->fecha_emision?->format('d/m/Y') ?? '',
                $item->ruc_emisor,
                (string) $item->razon_social_emisor,
                $item->tipoNombre(),
                $item->serie,
                $item->correlativo,
                $item->moneda ?: 'PEN',
                $item->total !== null ? (float) $item->total : '',
                Lista::ESTADOS[$item->estado] ?? $item->estado,
            ]));
        }

        $writer->close();

        return response()->download($tmp, "compras-{$lote->ruc}-{$lote->periodo}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }
}
