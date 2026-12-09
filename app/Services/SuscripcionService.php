<?php

namespace App\Services;

use App\Models\Cuenta;
use App\Models\Plan;
use App\Models\Suscripcion;
use RuntimeException;

class SuscripcionService
{
    public function __construct(private readonly CupoService $cupos) {}

    /**
     * Activa una suscripción a partir de un plan.
     *
     * - Plan de DESCARGAS: ligado al usuario. Vence solo las suscripciones de
     *   descargas previas (no acumula saldos); nunca toca las de facturación.
     * - Plan de FACTURACIÓN: ligado a la cuenta ($cuentaId obligatorio).
     */
    public function activar(int $userId, int $planId, ?string $periodo = null, ?int $cuentaId = null): ?Suscripcion
    {
        $plan = Plan::find($planId);

        if (! $plan) {
            return null;
        }

        if ($plan->esFacturacion()) {
            $cuenta = $cuentaId ? Cuenta::find($cuentaId) : null;

            if (! $cuenta) {
                throw new RuntimeException('Un plan de facturación necesita una cuenta.');
            }

            return $this->activarFacturacion($cuenta, $plan);
        }

        $periodoFinal = $periodo === 'anual' ? 'anual' : (string) $plan->periodicidad;

        // Revocar suscripciones de descargas previas para no acumular saldos.
        Suscripcion::where('user_id', $userId)
            ->whereNull('cuenta_id')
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

    /**
     * Renovación manual: si la suscripción sigue vigente, el nuevo periodo se
     * suma desde su vencimiento (no se pierden días); si ya venció, desde hoy.
     * Cambiar de plan aplica el plan nuevo desde ya, conservando lo usado en el mes.
     */
    private function activarFacturacion(Cuenta $cuenta, Plan $plan): Suscripcion
    {
        $vigente = $cuenta->suscripcionVigente();

        if ($plan->esPrueba() && $vigente) {
            throw new RuntimeException('La prueba gratuita no se puede activar sobre un plan vigente.');
        }

        // Al pagar durante la prueba, el plan empieza hoy: los días de prueba no se suman.
        $desde = $vigente && $vigente->expira_at->isFuture() && ! $vigente->plan?->esPrueba() ? $vigente->expira_at : now();

        if ($vigente) {
            $vigente->update([
                'plan_id' => $plan->id,
                'periodo' => $plan->periodicidad,
                'expira_at' => $desde->copy()->addDays($plan->diasVigencia()),
            ]);
            $suscripcion = $vigente->refresh();
        } else {
            $suscripcion = Suscripcion::create([
                'user_id' => $cuenta->owner_user_id,
                'cuenta_id' => $cuenta->id,
                'plan_id' => $plan->id,
                'periodo' => $plan->periodicidad,
                'consultas_incluidas' => 0,
                'consultas_usadas' => 0,
                'inicia_at' => now(),
                'expira_at' => now()->addDays($plan->diasVigencia()),
                'estado' => 'activa',
            ]);
        }

        $this->cupos->sincronizarMes($suscripcion);

        if ($cuenta->estado !== 'suspendida') {
            $cuenta->update(['estado' => 'activa']);
        }

        return $suscripcion;
    }
}
