<?php

namespace App\Services\Sunat;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Estado de un listado por mes del flujo público, guardado en caché CIFRADO
 * (Crypt / APP_KEY) y con TTL corto. Nada de esto va a la base de datos de la
 * aplicación ni al payload de la cola: el job solo recibe el identificador.
 *
 * Estructura:
 *  estado: listando | listo | vacio | error
 *  ip, ruc, periodo, mensaje
 *  credenciales: {sol_usuario, sol_clave, client_id, client_secret} | null
 *  comprobantes: list<array>, validos: list<int>, muestra: ?int
 */
class PreviewSunatStore
{
    public function ttl(): int
    {
        return (int) config('consultas.sunat_preview_ttl_minutos', 120) * 60;
    }

    public function crear(array $estado): string
    {
        $id = Str::random(40);
        $this->guardar($id, $estado);

        return $id;
    }

    public function obtener(string $id): ?array
    {
        $cifrado = Cache::get($this->clave($id));

        if (! is_string($cifrado)) {
            return null;
        }

        try {
            $estado = Crypt::decrypt($cifrado);
        } catch (\Throwable) {
            return null;
        }

        return is_array($estado) ? $estado : null;
    }

    public function guardar(string $id, array $estado): void
    {
        Cache::put($this->clave($id), Crypt::encrypt($estado), $this->ttl());
    }

    /**
     * Marca de forma atómica que se usó la descarga de muestra.
     */
    public function tomarMuestra(string $id): bool
    {
        return Cache::add($this->clave($id).':muestra', true, $this->ttl());
    }

    public function devolverMuestra(string $id): void
    {
        Cache::forget($this->clave($id).':muestra');
    }

    public function muestraUsada(string $id): bool
    {
        return Cache::has($this->clave($id).':muestra');
    }

    private function clave(string $id): string
    {
        return 'sunat_preview:'.$id;
    }
}
