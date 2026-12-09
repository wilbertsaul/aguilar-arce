<?php

namespace App\Services\WhatsApp;

use App\Models\Empresa;
use Illuminate\Support\Str;

/**
 * Vinculación del WhatsApp de cada empresa: una sesión WAHA por empresa que el
 * dueño enlaza escaneando un QR con el WhatsApp de su negocio.
 */
class WhatsAppEmpresa
{
    /** Motivo por el que la empresa no puede usar WhatsApp, o null si puede. */
    public function motivoNoDisponible(Empresa $empresa): ?string
    {
        return match (true) {
            ! WahaClient::configurado() => 'El envío por WhatsApp no está disponible por ahora.',
            ! $empresa->cuenta?->permiteWhatsapp() => 'Tu plan no incluye el envío por WhatsApp. Está en los planes Intermedio y Avanzado.',
            default => null,
        };
    }

    /**
     * @return array{estado: string, numero: ?string, qr: ?string, mensaje: ?string}
     *   estado: sin_vincular | iniciando | qr | vinculado | detenido | error
     */
    public function estado(Empresa $empresa): array
    {
        $cliente = WahaClient::desdeConfig();

        if (! $cliente || blank($empresa->whatsapp_session)) {
            return $this->respuesta('sin_vincular');
        }

        $r = $cliente->sesion($empresa->whatsapp_session);

        if ($r['status'] === 404) {
            $this->olvidar($empresa);

            return $this->respuesta('sin_vincular');
        }

        if (! $r['ok']) {
            return $this->respuesta('error', mensaje: $r['error']);
        }

        return match (strtoupper((string) data_get($r['body'], 'status'))) {
            'WORKING' => $this->vinculado($empresa, (string) data_get($r['body'], 'me.id')),
            'SCAN_QR_CODE' => $this->conQr($cliente, $empresa),
            'STARTING' => $this->respuesta('iniciando'),
            'FAILED' => $this->fallida($empresa),
            default => $this->respuesta('detenido', $empresa->whatsapp_numero),
        };
    }

    public function vincular(Empresa $empresa): array
    {
        $cliente = WahaClient::desdeConfig();

        if (! $cliente) {
            return $this->respuesta('error', mensaje: 'El envío por WhatsApp no está disponible por ahora.');
        }

        if (blank($empresa->whatsapp_session)) {
            $empresa->forceFill(['whatsapp_session' => 'byt-e'.$empresa->id.'-'.Str::lower(Str::random(6))])->save();
        }

        $r = $cliente->iniciarSesion($empresa->whatsapp_session);

        return $r['ok'] ? $this->estado($empresa) : $this->respuesta('error', mensaje: $r['error']);
    }

    public function desvincular(Empresa $empresa): void
    {
        if (filled($empresa->whatsapp_session) && ($cliente = WahaClient::desdeConfig())) {
            $cliente->eliminarSesion($empresa->whatsapp_session);
        }

        $empresa->forceFill(['whatsapp_session' => null, 'whatsapp_enabled' => false])->save();
        $this->olvidar($empresa);
    }

    private function vinculado(Empresa $empresa, string $meId): array
    {
        $numero = preg_replace('/\D/', '', strstr($meId, '@', true) ?: $meId) ?: null;

        if ($empresa->whatsapp_vinculado_at === null || $empresa->whatsapp_numero !== $numero) {
            // Recién vinculada: el envío automático queda activado por defecto.
            $empresa->forceFill([
                'whatsapp_numero' => $numero,
                'whatsapp_vinculado_at' => now(),
                'whatsapp_enabled' => $empresa->whatsapp_vinculado_at === null ? true : $empresa->whatsapp_enabled,
            ])->save();
        }

        return $this->respuesta('vinculado', $numero);
    }

    private function conQr(WahaClient $cliente, Empresa $empresa): array
    {
        $this->olvidar($empresa);
        $qr = $cliente->qr($empresa->whatsapp_session);
        $data = data_get($qr['body'], 'data');

        if (! $qr['ok'] || ! is_string($data) || $data === '') {
            return $this->respuesta('iniciando');
        }

        $mime = (string) (data_get($qr['body'], 'mimetype') ?: 'image/png');

        return $this->respuesta('qr', qr: 'data:'.$mime.';base64,'.$data);
    }

    private function fallida(Empresa $empresa): array
    {
        $this->olvidar($empresa);

        return $this->respuesta('error', mensaje: 'La sesión de WhatsApp falló. Vuelve a vincular el número.');
    }

    private function olvidar(Empresa $empresa): void
    {
        if ($empresa->whatsapp_vinculado_at !== null || $empresa->whatsapp_numero !== null) {
            $empresa->forceFill(['whatsapp_numero' => null, 'whatsapp_vinculado_at' => null])->save();
        }
    }

    private function respuesta(string $estado, ?string $numero = null, ?string $qr = null, ?string $mensaje = null): array
    {
        return ['estado' => $estado, 'numero' => $numero, 'qr' => $qr, 'mensaje' => $mensaje];
    }
}
