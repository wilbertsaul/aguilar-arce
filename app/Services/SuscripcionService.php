<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\Suscripcion;

class SuscripcionService
{
    /**
     * Activa una suscripción a partir de un plan (bolsa anual o mensual).
     * Al activar, revoca (marca vencidas) las suscripciones activas previas del usuario.
     */
    public function activar(int $userId, int $planId, ?string $periodo = null): ?Suscripcion
    {
        $plan = Plan::find($planId);

        if (! $plan) {
            return null;
        }

        $periodoFinal = $periodo === 'anual' ? 'anual' : (string) $plan->periodicidad;

        // Revocar suscripciones activas previas para no acumular saldos.
        Suscripcion::where('user_id', $userId)
            ->where('estado', 'activa')
            ->update(['estado' => 'vencida']);

        return Suscripcion::create([
            'user_id' => $userId,
            'plan_id' => $plan->id,
            'periodo' => $periodoFinal,
            'consultas_incluidas' => (int) $plan->consultas,
            'consultas_usadas' => 0,
            'inicia_at' => now(),
            'expira_at' => now()->addDays($periodoFinal === 'anual' ? 365 : 30),
            'estado' => 'activa',
        ]);
    }
}
