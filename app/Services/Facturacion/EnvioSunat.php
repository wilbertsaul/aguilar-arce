<?php

namespace App\Services\Facturacion;

use App\Jobs\EnviarComprobanteCorreo;
use App\Jobs\EnviarComprobanteWhatsapp;
use App\Models\Comprobante;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Firma y envía un comprobante a SUNAT y guarda la respuesta (portado de
 * IziPay: InvoiceSender). Nunca reenvía uno ya aceptado, rechazado o anulado.
 */
class EnvioSunat
{
    public const DISK = 'local';

    public function __construct(
        private readonly SeeFactory $sees,
        private readonly ComprobanteBuilder $builder,
    ) {}

    public function enviar(Comprobante $c): Comprobante
    {
        // Un mismo comprobante no se envía dos veces a la vez (cola y reintento programado).
        $lock = Cache::lock('comprobante-envio:'.$c->id, 180);

        if (! $lock->get()) {
            return $c;
        }

        try {
            $c->refresh();

            if (! in_array($c->estado, Comprobante::REINTENTABLES, true)) {
                return $c;
            }

            return $this->enviarSinBloqueo($c);
        } finally {
            $lock->release();
        }
    }

    private function enviarSinBloqueo(Comprobante $c): Comprobante
    {
        $empresa = $c->empresa;

        if ($c->ambiente !== $empresa->ambiente()) {
            // La empresa pasó a producción con este comprobante beta pendiente: ya no se puede enviar.
            return $this->guardar($c, 'rechazado', 'AMBIENTE', 'El comprobante es de beta y la empresa ya emite en producción.');
        }

        try {
            $see = $this->sees->make($empresa);
            $documento = $this->builder->build($c);
            $nombre = $documento->getName();
        } catch (Throwable $e) {
            $c->intentos++;

            return $this->guardar($c, 'error', 'CONFIG', $e->getMessage());
        }

        $c->forceFill(['estado' => 'enviado', 'nombre_xml' => $nombre, 'enviado_at' => now(), 'intentos' => $c->intentos + 1])->save();

        try {
            $resultado = $see->send($documento);
        } catch (Throwable $e) {
            $this->guardarXml($see, $c, $nombre);
            Log::warning('SUNAT: fallo de comunicación', ['comprobante' => $c->id, 'error' => $e->getMessage()]);

            return $this->guardar($c, 'error', 'RED', 'No hubo respuesta de SUNAT: '.$e->getMessage());
        }

        $this->guardarXml($see, $c, $nombre);

        if ($resultado === null || ! $resultado->isSuccess()) {
            $error = $resultado?->getError();
            $codigo = (string) ($error?->getCode() ?? '');

            return $this->guardar($c, RespuestaSunat::estado($codigo), $codigo ?: 'SUNAT',
                (string) ($error?->getMessage() ?? 'SUNAT no devolvió una respuesta válida.'));
        }

        $cdr = $resultado->getCdrResponse();
        $estado = RespuestaSunat::estado($cdr?->getCode());
        $notas = array_values(array_filter((array) ($cdr?->getNotes() ?? [])));

        if (filled($zip = $resultado->getCdrZip())) {
            $ruta = $this->directorio($c).'/R-'.$nombre.'.zip';
            Storage::disk(self::DISK)->put($ruta, $zip);
            $c->cdr_path = $ruta;
        }

        $this->guardar($c, $estado, (string) $cdr?->getCode(), (string) $cdr?->getDescription(), $notas);

        // La primera emisión aceptada en beta habilita el paso a producción.
        if ($c->ambiente === 'beta' && $c->esValido() && $empresa->beta_aceptado_at === null) {
            $empresa->forceFill(['beta_aceptado_at' => now()])->save();
        }

        // Envío automático por WhatsApp si se indicó el celular del cliente.
        if ($c->esValido() && filled($c->cli_telefono) && $c->whatsapp_estado === null
            && $empresa->whatsapp_enabled && $empresa->whatsappVinculado() && $empresa->cuenta?->permiteWhatsapp()) {
            EnviarComprobanteWhatsapp::dispatch($c->id);
        }

        // Envío automático por correo si se indicó el correo del cliente.
        if ($c->esValido() && filled($c->cli_email) && $c->correo_estado === null) {
            EnviarComprobanteCorreo::dispatch($c->id);
        }

        return $c;
    }

    private function guardar(Comprobante $c, string $estado, string $codigo, string $descripcion, array $notas = []): Comprobante
    {
        $c->forceFill([
            'estado' => $estado,
            'sunat_codigo' => mb_substr($codigo, 0, 10),
            'sunat_descripcion' => mb_substr($descripcion, 0, 2000),
            'sunat_notas' => $notas !== [] ? implode(' | ', $notas) : null,
        ])->save();

        return $c;
    }

    private function guardarXml($see, Comprobante $c, string $nombre): void
    {
        try {
            $xml = $see->getFactory()->getLastXml();

            if (blank($xml)) {
                return;
            }

            $ruta = $this->directorio($c).'/'.$nombre.'.xml';
            Storage::disk(self::DISK)->put($ruta, $xml);

            $hash = preg_match('/<ds:DigestValue>([^<]+)<\/ds:DigestValue>/', $xml, $m) === 1 ? $m[1] : null;
            $c->forceFill(['xml_path' => $ruta, 'hash' => $hash])->save();
        } catch (Throwable $e) {
            Log::warning('SUNAT: no se pudo guardar el XML firmado', ['comprobante' => $c->id, 'error' => $e->getMessage()]);
        }
    }

    private function directorio(Comprobante $c): string
    {
        return 'facturacion/'.$c->empresa_id.'/'.$c->ambiente.'/'.$c->fecha_emision->format('Y-m');
    }
}
