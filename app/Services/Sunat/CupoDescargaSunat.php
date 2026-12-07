<?php

namespace App\Services\Sunat;

use Illuminate\Support\Facades\Cache;

/**
 * Cupos diarios de la página pública /descarga-sunat.
 *
 *  - Global: `consultas.sunat_global_dia` (10) compartido entre la consulta
 *    individual y los listados por mes.
 *  - Listado: `consultas.sunat_preview_por_ip_ruc_dia` por combinación IP + RUC.
 *  - Consulta individual: `consultas.sunat_por_ip_dia` por IP (sin cambios).
 *
 * El listado se RESERVA al iniciarse (para evitar carreras entre peticiones
 * simultáneas) y se DEVUELVE si falla o no trae comprobantes: en la práctica
 * solo descuenta cupo un listado exitoso.
 */
class CupoDescargaSunat
{
    public function claveGlobal(): string
    {
        return 'descarga:sunat:global:'.now()->toDateString();
    }

    public function claveIp(string $ip): string
    {
        return 'descarga:sunat:ip:'.$ip.':'.now()->toDateString();
    }

    public function claveIpRuc(string $ip, string $ruc): string
    {
        return 'descarga:sunat:preview:'.hash('sha256', $ip.'|'.$ruc).':'.now()->toDateString();
    }

    public function limiteGlobal(): int
    {
        return (int) config('consultas.sunat_global_dia', 10);
    }

    public function globalAgotado(): bool
    {
        return (int) Cache::get($this->claveGlobal(), 0) >= $this->limiteGlobal();
    }

    public function ipAgotada(string $ip): bool
    {
        return (int) Cache::get($this->claveIp($ip), 0) >= (int) config('consultas.sunat_por_ip_dia', 1);
    }

    /**
     * Cuenta una consulta individual exitosa (IP + global).
     */
    public function consumirIndividual(string $ip): void
    {
        $this->sumar($this->claveIp($ip), 1);
        $this->sumar($this->claveGlobal(), 1);
    }

    /**
     * Reserva cupo para un listado. Devuelve null si se reservó o el mensaje
     * de error para el usuario si no hay cupo.
     */
    public function reservarListado(string $ip, string $ruc): ?string
    {
        return Cache::lock('descarga:sunat:cupo', 10)->block(5, function () use ($ip, $ruc) {
            $porIpRuc = (int) config('consultas.sunat_preview_por_ip_ruc_dia', 1);

            if ((int) Cache::get($this->claveIpRuc($ip, $ruc), 0) >= $porIpRuc) {
                return 'Ya usaste el listado de hoy para este RUC. Vuelve mañana o contáctanos para acceder sin límites.';
            }

            if ($this->globalAgotado()) {
                return 'Se alcanzó el límite diario de consultas de la página. Intenta mañana.';
            }

            $this->sumar($this->claveIpRuc($ip, $ruc), 1);
            $this->sumar($this->claveGlobal(), 1);

            return null;
        });
    }

    public function liberarListado(string $ip, string $ruc): void
    {
        Cache::lock('descarga:sunat:cupo', 10)->block(5, function () use ($ip, $ruc) {
            $this->restar($this->claveIpRuc($ip, $ruc));
            $this->restar($this->claveGlobal());
        });
    }

    private function sumar(string $clave, int $n): void
    {
        $ttl = max(60, (int) now()->diffInSeconds(now()->endOfDay()) + 1);
        Cache::add($clave, 0, $ttl);
        Cache::increment($clave, $n);
    }

    private function restar(string $clave): void
    {
        if ((int) Cache::get($clave, 0) > 0) {
            Cache::decrement($clave);
        }
    }
}
