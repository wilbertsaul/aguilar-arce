<?php

namespace App\Services\Culqi;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Cliente de pagos Culqi (tarjeta / Yape).
 *
 * Flujo (documentación de Culqi y SDK oficial culqi-php):
 *  1. En el navegador, Culqi Checkout Custom (https://js.culqi.com/checkout-js)
 *     genera un token: "tkn_..." (tarjeta) o "ype_..." (Yape).
 *  2. El servidor crea el cargo: POST https://api.culqi.com/v2/charges con la
 *     llave secreta (Authorization: Bearer sk_...).
 *  3. Si Culqi responde el cargo, el pago está hecho: se activa el plan en el
 *     mismo request. No depende del webhook.
 *
 * Yape tiene un tope de S/ 2,000 por pago; por encima solo se acepta tarjeta.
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

    public function publicKey(): string
    {
        return $this->publicKey;
    }

    /** Tope de Yape por transacción, en céntimos. */
    public function limiteYape(): int
    {
        return (int) round(((int) (config('culqi.monto_maximo') ?: 2000)) * 100);
    }

    public function permiteYape(int $montoCentimos): bool
    {
        return $montoCentimos > 0 && $montoCentimos <= $this->limiteYape();
    }

    public static function metodoDeToken(string $token): string
    {
        return str_starts_with($token, 'ype_') ? 'yape' : 'tarjeta';
    }

    /**
     * Crea el cargo. Devuelve ['id' => 'chr_...', 'metodo' => 'tarjeta'|'yape', 'respuesta' => array].
     *
     * @throws CulqiRechazo cuando Culqi rechaza el pago (mensaje apto para el cliente)
     * @throws RuntimeException cuando no se pudo hablar con Culqi
     */
    public function cobrar(int $montoCentimos, string $token, string $email, string $descripcion, array $metadata = []): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Culqi no está configurado.');
        }

        if (preg_match('/^(tkn|ype)_(test|live)_[A-Za-z0-9]+$/', $token) !== 1) {
            throw new CulqiRechazo('El medio de pago no es válido. Inténtalo nuevamente.');
        }

        $metodo = self::metodoDeToken($token);

        if ($metodo === 'yape' && ! $this->permiteYape($montoCentimos)) {
            throw new CulqiRechazo('Yape acepta pagos de hasta S/ 2,000. Paga este plan con tarjeta.');
        }

        try {
            $response = Http::withToken($this->secret)
                ->acceptJson()
                ->timeout($this->timeout)
                ->post($this->baseUrl.'/v2/charges', [
                    'amount' => $montoCentimos,
                    'currency_code' => 'PEN',
                    'email' => $email,
                    'source_id' => $token,
                    'description' => mb_substr($descripcion, 0, 80),
                    'metadata' => array_map('strval', $metadata),
                ]);
        } catch (Throwable $e) {
            throw new RuntimeException('No se pudo conectar con Culqi: '.$e->getMessage(), 0, $e);
        }

        $data = (array) $response->json();

        if (! $response->successful() || ($data['object'] ?? null) !== 'charge' || blank($data['id'] ?? null)) {
            // Culqi devuelve un mensaje para el cliente (user_message) y otro técnico (merchant_message).
            $mensaje = (string) ($data['user_message'] ?? 'Culqi no aprobó el pago. Verifica los datos o usa otro medio de pago.');

            throw new CulqiRechazo($mensaje, (string) ($data['merchant_message'] ?? $response->body()));
        }

        return [
            'id' => (string) $data['id'],
            'metodo' => $metodo,
            'respuesta' => array_intersect_key($data, array_flip([
                'id', 'amount', 'currency_code', 'reference_code', 'response_code', 'state', 'outcome',
            ])),
        ];
    }
}
