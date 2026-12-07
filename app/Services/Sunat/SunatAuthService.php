<?php

namespace App\Services\Sunat;

use App\Models\SireCredencial;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class SunatAuthService
{
    private string $oauthUrl;
    private string $scopeSire;
    private string $scopeCpe;

    public function __construct()
    {
        $this->oauthUrl = rtrim(config('services.sunat.oauth_url', 'https://api-seguridad.sunat.gob.pe'), '/');
        $this->scopeSire = config('services.sunat.scope_sire', 'https://api-sire.sunat.gob.pe');
        $this->scopeCpe = config('services.sunat.scope_cpe', 'https://api-cpe.sunat.gob.pe');
    }

    public function getToken(SireCredencial $cred, string $scope = 'sire'): string
    {
        $clientId = $cred->client_id;
        $clientSecret = $cred->client_secret;
        $ruc = $cred->ruc;
        $solUser = $cred->sol_usuario;
        $solPassword = $cred->sol_clave;

        if (empty($clientId) || empty($clientSecret)) {
            throw new \RuntimeException('Credenciales de API SUNAT no configuradas. Genéralas en SOL → Gestión Credenciales de API SUNAT.');
        }
        if (empty($solUser) || empty($solPassword) || empty($ruc)) {
            throw new \RuntimeException('RUC o credenciales SOL no configuradas.');
        }

        $scopeUrl = $scope === 'cpe' ? $this->scopeCpe : $this->scopeSire;
        $cacheKey = $this->cacheKey($cred, $scope);

        return Cache::remember($cacheKey, 3300, function () use ($scopeUrl, $clientId, $clientSecret, $ruc, $solUser, $solPassword) {
            $response = Http::withHeaders([
                'Accept' => 'application/json',
                'Content-Type' => 'application/x-www-form-urlencoded',
            ])->timeout(30)->asForm()->post(
                "{$this->oauthUrl}/v1/clientessol/{$clientId}/oauth2/token/",
                [
                    'grant_type' => 'password',
                    'scope' => $scopeUrl,
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                    'username' => $ruc.$solUser,
                    'password' => $solPassword,
                ]
            );

            if ($response->failed()) {
                $body = $response->json();
                $errorMsg = $body['error_description'] ?? $body['error'] ?? 'HTTP '.$response->status();
                throw new \RuntimeException("Autenticación SUNAT falló: {$errorMsg}");
            }

            $token = $response->json('access_token');

            if (empty($token)) {
                throw new \RuntimeException('SUNAT no devolvió access_token.');
            }

            return $token;
        });
    }

    public function getTokenSire(SireCredencial $cred): string
    {
        return $this->getToken($cred, 'sire');
    }

    public function clearCache(SireCredencial $cred): void
    {
        Cache::forget($this->cacheKey($cred, 'sire'));
        Cache::forget($this->cacheKey($cred, 'cpe'));
    }

    /**
     * La clave incluye TODAS las credenciales: un token cacheado solo se
     * reutiliza si se presentan exactamente las mismas (incluida la clave SOL
     * y el client secret). Así nadie obtiene el token de otra persona
     * conociendo solo su Client ID y usuario SOL.
     */
    private function cacheKey(SireCredencial $cred, string $scope): string
    {
        return 'sunat_token_'.$scope.'_'.hash('sha256', implode('|', [
            $cred->ruc, $cred->sol_usuario, $cred->sol_clave, $cred->client_id, $cred->client_secret,
        ]));
    }
}