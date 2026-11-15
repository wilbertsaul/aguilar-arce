<?php

namespace App\Services\Creditos;

use App\Models\JsonpeConsumo;
use Illuminate\Support\Facades\DB;

class JsonpeLedger
{
    /**
     * Presupuesto mensual por funcion (creditos json.pe).
     */
    public function presupuesto(string $funcion): int
    {
        $map = (array) config('jsonpe.presupuesto', []);
        return (int) ($map[$funcion] ?? 0);
    }

    /**
     * Creditos consumidos en el mes actual por funcion.
     */
    public function consumidoMes(string $funcion): int
    {
        return (int) JsonpeConsumo::where('funcion', $funcion)
            ->where('created_at', '>=', now()->startOfMonth())
            ->sum('creditos');
    }

    /**
     * Creditos restantes del presupuesto mensual para la funcion.
     */
    public function restanteMes(string $funcion): int
    {
        return max(0, $this->presupuesto($funcion) - $this->consumidoMes($funcion));
    }

    /**
     * Hay presupuesto suficiente para consumir $creditos en $funcion?
     */
    public function tienePresupuesto(string $funcion, int $creditos = 1): bool
    {
        return $this->restanteMes($funcion) >= $creditos;
    }

    /**
     * Registra un consumo real en json.pe.
     */
    public function registrar(string $funcion, int $creditos, ?int $userId = null, ?string $referencia = null, array $meta = []): JsonpeConsumo
    {
        return JsonpeConsumo::create([
            'funcion' => $funcion,
            'creditos' => $creditos,
            'user_id' => $userId,
            'referencia' => $referencia,
            'meta' => $meta ?: null,
        ]);
    }

    /**
     * Resumen por funcion para el mes actual (para el panel admin).
     */
    public function resumenMes(): array
    {
        $map = (array) config('jsonpe.presupuesto', []);
        $result = [];
        foreach ($map as $funcion => $presupuesto) {
            $consumido = $this->consumidoMes($funcion);
            $result[$funcion] = [
                'presupuesto' => (int) $presupuesto,
                'consumido' => $consumido,
                'restante' => max(0, (int) $presupuesto - $consumido),
                'porcentaje' => $presupuesto > 0 ? round($consumido / $presupuesto * 100, 1) : 0,
            ];
        }
        return $result;
    }

    public function totalConsumidoMes(): int
    {
        return (int) JsonpeConsumo::where('created_at', '>=', now()->startOfMonth())->sum('creditos');
    }
}
