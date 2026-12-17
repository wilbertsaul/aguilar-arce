<?php

namespace App\Services\Pos;

use App\Models\Cotizacion;
use App\Services\WhatsApp\Telefono;
use App\Services\WhatsApp\WahaClient;
use App\Support\NumeroALetras;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/** PDF de la cotización y su envío por el WhatsApp vinculado de la empresa. */
class CotizacionPdf
{
    public function generar(Cotizacion $c): string
    {
        $c->loadMissing('items', 'empresa', 'user');
        $logo = $c->empresa->logo();

        return Pdf::loadView('pdf.cotizacion', [
            'c' => $c,
            'empresa' => $c->empresa,
            'logo' => $logo !== null ? 'data:image/png;base64,'.base64_encode($logo) : null,
            'son' => NumeroALetras::importe($c->total, 'PEN'),
        ])->setPaper('a4')->setOption('isFontSubsettingEnabled', true)->output();
    }

    public function nombre(Cotizacion $c): string
    {
        return 'Cotizacion-'.$c->numeroInterno().'.pdf';
    }

    public function motivoNoEnvio(Cotizacion $c): ?string
    {
        $empresa = $c->empresa;

        return match (true) {
            ! WahaClient::configurado() => 'El envío por WhatsApp no está disponible por ahora.',
            ! $empresa?->cuenta?->permiteWhatsapp() => 'Tu plan no incluye el envío por WhatsApp.',
            ! $empresa->whatsappVinculado() => 'Vincula el WhatsApp de la empresa en su configuración.',
            $c->estado === 'anulada' => 'La cotización está anulada.',
            default => null,
        };
    }

    /** @return array{ok: bool, mensaje: string} */
    public function enviarWhatsapp(Cotizacion $c, ?string $telefono): array
    {
        if ($motivo = $this->motivoNoEnvio($c)) {
            return ['ok' => false, 'mensaje' => $motivo];
        }
        $numero = Telefono::normalizar((string) $telefono);
        if ($numero === null) {
            return ['ok' => false, 'mensaje' => 'Indica un número de celular válido.'];
        }

        $clave = 'whatsapp-envio:empresa:'.$c->empresa_id;
        if (RateLimiter::tooManyAttempts($clave, max(1, (int) config('whatsapp.por_minuto', 20)))) {
            return ['ok' => false, 'mensaje' => 'Se enviaron muchos mensajes seguidos. Espera un minuto.'];
        }
        RateLimiter::hit($clave, 60);

        try {
            $pdf = $this->generar($c);
        } catch (Throwable) {
            return ['ok' => false, 'mensaje' => 'No se pudo generar el PDF de la cotización.'];
        }

        $empresa = $c->empresa;
        $texto = $empresa->nombreVisible().' te envía la cotización '.$c->numeroInterno().' por S/ '.number_format($c->total, 2)
            .', válida hasta el '.$c->vence->format('d/m/Y').'.';
        $r = WahaClient::desdeConfig()->enviarArchivo($empresa->whatsapp_session, Telefono::chatId($numero), $this->nombre($c), $pdf, $texto);

        if (! $r['ok']) {
            return ['ok' => false, 'mensaje' => 'No se pudo enviar por WhatsApp: '.$r['error']];
        }
        $c->update(['cli_telefono' => $numero]);

        return ['ok' => true, 'mensaje' => $c->numeroInterno().' enviada por WhatsApp a '.Telefono::mostrar($numero).'.'];
    }
}
