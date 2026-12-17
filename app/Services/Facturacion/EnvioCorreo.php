<?php

namespace App\Services\Facturacion;

use App\Mail\ComprobanteElectronico;
use App\Models\Comprobante;
use App\Services\Sunat\PdfComprobanteService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Envía el PDF, el XML y el CDR de un comprobante aceptado al correo del cliente. */
class EnvioCorreo
{
    /** Tope por cuenta y hora: el correo sale desde el dominio de BYT. */
    public const POR_HORA = 200;

    public function __construct(private readonly PdfComprobanteService $pdf) {}

    public function motivoNoEnvio(Comprobante $c): ?string
    {
        return match (true) {
            $c->estado === 'anulado' => 'El comprobante está anulado.',
            ! $c->esValido() => 'Solo se envían comprobantes aceptados por SUNAT.',
            blank($c->xml_path) || ! Storage::disk(EnvioSunat::DISK)->exists($c->xml_path) => 'El comprobante aún no tiene su XML firmado.',
            default => null,
        };
    }

    /**
     * @param  ?string  $email  destino; si es null, el correo del cliente del comprobante
     * @return array{ok: bool, mensaje: string, reintentar?: bool}
     */
    public function enviar(Comprobante $c, ?string $email = null): array
    {
        if ($motivo = $this->motivoNoEnvio($c)) {
            return ['ok' => false, 'mensaje' => $motivo];
        }

        $email = mb_strtolower(trim((string) ($email ?? $c->cli_email)));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
            return ['ok' => false, 'mensaje' => 'Indica un correo válido.'];
        }

        $clave = 'correo-comprobante:cuenta:'.$c->empresa->cuenta_id;
        if (RateLimiter::tooManyAttempts($clave, self::POR_HORA)) {
            return ['ok' => false, 'mensaje' => 'Llegaste al máximo de correos por hora. Inténtalo más tarde.', 'reintentar' => true];
        }
        RateLimiter::hit($clave, 3600);

        $disco = Storage::disk(EnvioSunat::DISK);

        try {
            $xml = $disco->get($c->xml_path);
            $archivos = [
                'pdf' => $this->pdf->generar($xml, null, $c->ambiente === 'beta', $c->empresa?->logo()),
                'xml' => $xml,
                'cdr' => $c->cdr_path && $disco->exists($c->cdr_path) ? $disco->get($c->cdr_path) : null,
            ];
        } catch (Throwable $e) {
            Log::warning('Correo: no se pudo preparar el comprobante', ['comprobante' => $c->id, 'error' => $e->getMessage()]);

            return $this->error($c, $email, 'No se pudo generar el PDF del comprobante.');
        }

        try {
            Mail::to($email)->send(new ComprobanteElectronico($c, $archivos));
        } catch (Throwable $e) {
            Log::warning('Correo: fallo al enviar', ['comprobante' => $c->id, 'error' => $e->getMessage()]);

            return $this->error($c, $email, 'El servidor de correo no respondió.', true);
        }

        $c->forceFill(['correo_estado' => 'enviado', 'correo_email' => $email, 'correo_enviado_at' => now(), 'correo_error' => null])->save();

        // El correo queda en la ficha del cliente para la próxima venta.
        if ($c->cliente && blank($c->cliente->email)) {
            $c->cliente->update(['email' => $email]);
        }

        return ['ok' => true, 'mensaje' => $c->numeroCompleto().' enviado por correo a '.$email.'.'];
    }

    private function error(Comprobante $c, string $email, string $error, bool $reintentar = false): array
    {
        $c->forceFill(['correo_estado' => 'error', 'correo_email' => $email, 'correo_error' => $error])->save();

        return ['ok' => false, 'mensaje' => 'No se pudo enviar el correo: '.$error, 'reintentar' => $reintentar];
    }
}
