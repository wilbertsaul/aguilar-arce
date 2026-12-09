<?php

namespace App\Services\WhatsApp;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Cliente HTTP de WAHA (portado de IziPay). Cada método devuelve
 * ['ok' => bool, 'status' => int, 'body' => mixed, 'error' => ?string] y nunca lanza.
 */
class WahaClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiKey,
    ) {}

    public static function configurado(): bool
    {
        return filled(config('whatsapp.base_url')) && filled(config('whatsapp.api_key'));
    }

    public static function desdeConfig(): ?self
    {
        return self::configurado()
            ? new self(rtrim((string) config('whatsapp.base_url'), '/'), (string) config('whatsapp.api_key'))
            : null;
    }

    /** Crea la sesión y la inicia; si ya existe, solo la inicia. */
    public function iniciarSesion(string $sesion): array
    {
        $r = $this->peticion('post', '/api/sessions', ['name' => $sesion, 'start' => true]);

        if ($r['ok']) {
            return $r;
        }

        return $this->peticion('post', '/api/sessions/'.rawurlencode($sesion).'/start');
    }

    /** Estado de la sesión: body.status (STOPPED, STARTING, SCAN_QR_CODE, WORKING, FAILED) y body.me. */
    public function sesion(string $sesion): array
    {
        return $this->peticion('get', '/api/sessions/'.rawurlencode($sesion));
    }

    /** QR para vincular: body.mimetype y body.data (base64). */
    public function qr(string $sesion): array
    {
        return $this->peticion('get', '/api/'.rawurlencode($sesion).'/auth/qr');
    }

    /** Cierra la sesión de WhatsApp y la elimina del servidor. */
    public function eliminarSesion(string $sesion): array
    {
        $this->peticion('post', '/api/sessions/'.rawurlencode($sesion).'/logout');

        return $this->peticion('delete', '/api/sessions/'.rawurlencode($sesion));
    }

    public function enviarTexto(string $sesion, string $chatId, string $texto): array
    {
        return $this->peticion('post', '/api/sendText', ['session' => $sesion, 'chatId' => $chatId, 'text' => $texto]);
    }

    public function enviarArchivo(string $sesion, string $chatId, string $nombre, string $contenido, string $leyenda = '', string $mimetype = 'application/pdf'): array
    {
        return $this->peticion('post', '/api/sendFile', [
            'session' => $sesion,
            'chatId' => $chatId,
            'caption' => $leyenda,
            'file' => ['mimetype' => $mimetype, 'filename' => $nombre, 'data' => base64_encode($contenido)],
        ]);
    }

    private function peticion(string $metodo, string $ruta, array $datos = []): array
    {
        try {
            $http = Http::withHeaders(['X-Api-Key' => $this->apiKey])
                ->timeout(max(5, (int) config('whatsapp.timeout', 20)))
                ->acceptJson();

            $respuesta = match ($metodo) {
                'get' => $http->get($this->baseUrl.$ruta),
                'delete' => $http->delete($this->baseUrl.$ruta),
                default => $http->post($this->baseUrl.$ruta, $datos),
            };
        } catch (Throwable $e) {
            return ['ok' => false, 'status' => 0, 'body' => null, 'error' => 'No hubo respuesta del servidor de WhatsApp: '.$e->getMessage()];
        }

        return $this->resultado($respuesta);
    }

    private function resultado(Response $respuesta): array
    {
        $body = $respuesta->json();
        $error = null;

        if (! $respuesta->successful()) {
            $error = data_get($body, 'message') ?: data_get($body, 'error') ?: 'Error HTTP '.$respuesta->status();
            $error = is_string($error) ? mb_substr($error, 0, 300) : 'Error HTTP '.$respuesta->status();
        }

        return ['ok' => $respuesta->successful(), 'status' => $respuesta->status(), 'body' => $body, 'error' => $error];
    }
}
