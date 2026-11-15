<?php

namespace App\Services\Culqi;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Cliente de la API de pagos Culqi (Yape / tarjeta).
 *
 * Flujo de checkout:
 *  1. Se crea un checkout (orden de pago) contra api.culqi.com.
 *  2. Culqi devuelve la URL del checkout (hosted page) donde el cliente
 *     paga con Yape o tarjeta.
 *  3. Culqi notifica al webhook (o el cliente vuelve a `return_url`).
 *  4. Se consulta/confirmar el estado de la transaccion y se activa la suscripcion.
 */
class CulqiService
{
    private string $baseUrl;
    private string $publicKey;
    private string $secret;
    private int $timeout;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('culqi.base_url', 'https://api.culqi.com'), '/');
        $this->publicKey = (string) config('culqi.public_key', '');
        $this->secret = (string) config('culqi.secret', '');
        $this->timeout = (int) config('culqi.timeout', 30);
    }

    public function isConfigured(): bool
    {
        return filled($this->publicKey) && filled($this->secret);
    }

    /**
     * Tope maximo de pago por transaccion (culquis Yape). Centavos.
     */
    public function montoLimite(): int
    {
        // Tope maximo en PEN (culquis Yape): S/ 2.000.
        $max = (int) (config('culqi.monto_maximo') ?: 2000);

        return (int) round($max * 100); // centavos
    }

    public function crearCheckout(int $monto, string $descripcion, string $returnUrl, array $customer = []): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Culqi no está configurado.');
        }

        if ($monto <= 0 || $monto > $this->montoLimite()) {
            throw new RuntimeException('El monto de la transacción está fuera de rango (máximo S/ 2.000).');
        }

        $response = Http::withBasicAuth($this->secret, $this->secret)
            ->timeout($this->timeout)
            ->post($this->baseUrl.'/checkout', [
                'token' => $this->publicKey,
                'amount' => $monto,
                'currency' => 'PEN',
                'description' => $descripcion,
                'customer' => array_filter($customer, fn ($v) => $v !== null && $v !== ''),
                'order' => [
                    'amount' => $monto,
                    'currency' => 'PEN',
                    'description' => $descripcion,
                ],
                'return_url' => $returnUrl,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Culqi rechazó la creación del checkout: '.$response->body());
        }

        $data = $response->json();
        $checkout = $data['checkout'] ?? $data['data'] ?? $data;

        if (empty($checkout['id']) && empty($checkout['token'])) {
            throw new RuntimeException('Culqi no devolvió el checkout correctamente: '.json_encode($data));
        }

        return [
            'id' => (string) ($checkout['id'] ?? ''),
            'token' => (string) ($checkout['token'] ?? ''),
            'status' => (string) ($checkout['status'] ?? 'pending'),
            'url' => (string) ($checkout['url'] ?? $checkout['checkout_url'] ?? ''),
            'amount' => (int) ($checkout['amount'] ?? $monto),
            'currency' => (string) ($checkout['currency'] ?? 'PEN'),
        ];
    }

    /**
     * Consulta el estado de una transacción / checkout en Culqi.
     */
    public function obtenerCheckout(string $id): array
    {
        if (! $this->isConfigured() || blank($id)) {
            return ['id' => $id, 'status' => 'pending'];
        }

        $response = Http::withBasicAuth($this->secret, $this->secret)
            ->timeout($this->timeout)
            ->get($this->baseUrl.'/checkout/'.$id);

        if (! $response->successful()) {
            return ['id' => $id, 'status' => 'pending', 'error' => 'consulta_fallida'];
        }

        $data = $response->json();
        $checkout = $data['checkout'] ?? $data['data'] ?? $data;

        return [
            'id' => (string) ($checkout['id'] ?? $id),
            'token' => (string) ($checkout['token'] ?? ''),
            'status' => (string) ($checkout['status'] ?? 'pending'),
            'url' => (string) ($checkout['url'] ?? $checkout['checkout_url'] ?? ''),
            'amount' => (int) ($checkout['amount'] ?? 0),
            'currency' => (string) ($checkout['currency'] ?? 'PEN'),
        ];
    }

    /**
     * Confirma el estado de una transaccion de Culqi (usado por webhook y retorno).
     */
    public function estadoTransaccion(string $id): string
    {
        $checkout = $this->obtenerCheckout($id);

        $status = strtolower((string) ($checkout['status'] ?? 'pending'));

        // Algunos payloads reportan el estado en data.status / transaction.status
        if ($status === 'pending') {
            $raw = Http::withBasicAuth($this->secret, $this->secret)
                ->timeout($this->timeout)
                ->get($this->baseUrl.'/transactions/'.$id);

            if ($raw->successful()) {
                $payload = $raw->json();
                $status = strtolower((string) ($payload['status'] ?? $payload['data']['status'] ?? $payload['transaction']['status'] ?? 'pending'));
            }
        }

        return $status;
    }
}
