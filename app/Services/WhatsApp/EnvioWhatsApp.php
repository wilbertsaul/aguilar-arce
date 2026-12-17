<?php

namespace App\Services\WhatsApp;

use App\Models\Comprobante;
use App\Services\Facturacion\EnvioSunat;
use App\Services\Sunat\PdfComprobanteService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Envía el PDF de un comprobante aceptado por SUNAT al WhatsApp del cliente,
 * desde el número vinculado de la empresa emisora.
 */
class EnvioWhatsApp
{
    public function __construct(private readonly PdfComprobanteService $pdf) {}

    /** Motivo por el que no se puede enviar, o null si se puede. */
    public function motivoNoEnvio(Comprobante $c): ?string
    {
        $empresa = $c->empresa;

        return match (true) {
            ! WahaClient::configurado() => 'El envío por WhatsApp no está disponible por ahora.',
            ! $empresa?->cuenta?->permiteWhatsapp() => 'Tu plan no incluye el envío por WhatsApp.',
            ! $empresa->whatsappVinculado() => 'Vincula el WhatsApp de la empresa en su configuración.',
            ! $c->esValido() => 'Solo se envían comprobantes aceptados por SUNAT.',
            blank($c->xml_path) || ! Storage::disk(EnvioSunat::DISK)->exists($c->xml_path) => 'El comprobante aún no tiene su XML firmado.',
            default => null,
        };
    }

    /**
     * @param  ?string  $telefono  número al que enviar; si es null, el celular del cliente del comprobante
     * @return array{ok: bool, mensaje: string, reintentar?: bool}
     */
    public function enviar(Comprobante $c, ?string $telefono = null): array
    {
        if ($motivo = $this->motivoNoEnvio($c)) {
            return ['ok' => false, 'mensaje' => $motivo];
        }

        $numero = Telefono::normalizar($telefono ?? $c->cli_telefono);

        if ($numero === null) {
            return ['ok' => false, 'mensaje' => 'Indica un número de celular válido.'];
        }

        // Pocos mensajes por minuto: WhatsApp bloquea los números que envían en ráfaga.
        $clave = 'whatsapp-envio:empresa:'.$c->empresa_id;
        if (RateLimiter::tooManyAttempts($clave, max(1, (int) config('whatsapp.por_minuto', 20)))) {
            return ['ok' => false, 'mensaje' => 'Se enviaron muchos mensajes seguidos. Espera un minuto.', 'reintentar' => true];
        }
        RateLimiter::hit($clave, 60);

        try {
            $pdf = $this->pdf->generar(Storage::disk(EnvioSunat::DISK)->get($c->xml_path), null, $c->ambiente === 'beta', $c->empresa?->logo());
        } catch (Throwable $e) {
            Log::warning('WhatsApp: no se pudo generar el PDF', ['comprobante' => $c->id, 'error' => $e->getMessage()]);

            return $this->registrarError($c, $numero, 'No se pudo generar el PDF del comprobante.');
        }

        $empresa = $c->empresa;
        $nombre = ($c->nombre_xml ?: $empresa->ruc.'-'.$c->tipo_doc.'-'.$c->numeroCompleto()).'.pdf';
        $r = WahaClient::desdeConfig()->enviarArchivo($empresa->whatsapp_session, Telefono::chatId($numero), $nombre, $pdf, $this->leyenda($c));

        if (! $r['ok']) {
            return $this->registrarError($c, $numero, (string) $r['error'], $r['status'] === 0 || $r['status'] >= 500);
        }

        $c->forceFill([
            'whatsapp_estado' => 'enviado', 'whatsapp_numero' => $numero,
            'whatsapp_enviado_at' => now(), 'whatsapp_error' => null,
        ])->save();

        // El número queda en la ficha del cliente para la próxima venta.
        if ($c->cliente && blank($c->cliente->telefono)) {
            $c->cliente->update(['telefono' => $numero]);
        }

        return ['ok' => true, 'mensaje' => $c->numeroCompleto().' enviado por WhatsApp a '.Telefono::mostrar($numero).'.'];
    }

    private function leyenda(Comprobante $c): string
    {
        $empresa = $c->empresa;
        $texto = ($empresa->nombre_comercial ?: $empresa->razon_social).' te envía tu '.mb_strtolower($c->tipoNombre()).' '
            .$c->numeroCompleto().' por '.$c->simboloMoneda().' '.number_format($c->total, 2).'.';

        if ($c->ambiente === 'beta') {
            $texto .= ' (Comprobante de prueba, sin validez tributaria.)';
        }

        return $texto;
    }

    private function registrarError(Comprobante $c, string $numero, string $error, bool $reintentar = false): array
    {
        $c->forceFill(['whatsapp_estado' => 'error', 'whatsapp_numero' => $numero, 'whatsapp_error' => mb_substr($error, 0, 500)])->save();

        return ['ok' => false, 'mensaje' => 'No se pudo enviar por WhatsApp: '.$error, 'reintentar' => $reintentar];
    }
}
