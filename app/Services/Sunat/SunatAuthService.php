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
        $cacheKey = 'sunat_token_'.$scope.'_'.md5($clientId.$solUser);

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
        Cache::forget('sunat_token_sire_'.md5($cred->client_id.$cred->sol_usuario));
        Cache::forget('sunat_token_cpe_'.md5($cred->client_id.$cred->sol_usuario));
    }
}