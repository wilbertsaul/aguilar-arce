<?php

namespace App\Http\Controllers;

use App\Models\Venta;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/** Ticket de 58 u 80 mm para imprimir desde el navegador. Reimprimir no vuelve a emitir. */
class PosTicketController extends Controller
{
    public function __invoke(Request $request, int $venta): View
    {
        $user = $request->user();
        $v = Venta::whereIn('empresa_id', $user->empresasAccesibles()->select('empresas.id'))
            ->with(['empresa', 'items', 'pagos', 'comprobante.items', 'user'])->findOrFail($venta);

        // El operador solo reimprime sus ventas.
        abort_unless($user->puede('administrar_pos', $v->empresa) || $v->user_id === $user->id
            || $user->puede('ver_config', $v->empresa), 404);

        $c = $v->comprobante;

        return view('pos.ticket', [
            'venta' => $v,
            'empresa' => $v->empresa,
            'comprobante' => $c,
            'qr' => $c && $c->hash ? $this->qr($v) : null,
            'ancho' => (int) $v->empresa->ticket_ancho === 58 ? 58 : 80,
        ]);
    }

    /** QR con la estructura de SUNAT: RUC|TIPO|SERIE|NÚMERO|IGV|TOTAL|FECHA|TIPO DOC|NÚM. DOC|HASH| */
    private function qr(Venta $v): ?string
    {
        $c = $v->comprobante;
        $contenido = implode('|', [
            $v->empresa->ruc, $c->tipo_doc, $c->serie, $c->numero,
            number_format((float) $c->igv, 2, '.', ''), number_format((float) $c->total, 2, '.', ''),
            $c->fecha_emision->format('Y-m-d'), $c->cli_tipo_doc, $c->cli_num_doc, $c->hash,
        ]).'|';

        try {
            return (new QRCode(new QROptions([
                'outputType' => QROutputInterface::GDIMAGE_PNG, 'eccLevel' => EccLevel::Q, 'scale' => 4,
                'addQuietzone' => false, 'outputBase64' => true,
            ])))->render($contenido);
        } catch (Throwable) {
            return null;
        }
    }
}
