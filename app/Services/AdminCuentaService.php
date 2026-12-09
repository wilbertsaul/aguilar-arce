<?php

namespace App\Services;

use App\Jobs\EmitirComprobanteByt;
use App\Models\Cuenta;
use App\Models\Pedido;
use App\Models\Plan;
use App\Models\Suscripcion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/** Acciones del admin sobre las cuentas de facturación. Todas quedan en el log. */
class AdminCuentaService
{
    public function __construct(private readonly SuscripcionService $suscripciones) {}

    /** Suspende: la cuenta queda en solo lectura (no emite, no descarga compras, no paga). */
    public function suspender(Cuenta $cuenta, User $admin, string $motivo): void
    {
        $cuenta->update(['estado' => 'suspendida']);
        $this->registrar('suspendió', $cuenta, $admin, ['motivo' => $motivo]);
    }

    public function reactivar(Cuenta $cuenta, User $admin): void
    {
        $cuenta->update(['estado' => $cuenta->suscripcionVigente() ? 'activa' : 'pendiente_pago']);
        $this->registrar('reactivó', $cuenta, $admin);
    }

    /**
     * Activa un plan de facturación sin pasar por Culqi (pago por transferencia,
     * cortesía, corrección). Queda un pedido "manual" pagado como constancia.
     */
    public function activarPlan(Cuenta $cuenta, Plan $plan, float $monto, string $notas, User $admin): Suscripcion
    {
        if (! $plan->esFacturacion()) {
            throw new RuntimeException('Elige un plan de facturación.');
        }

        if ($cuenta->estaSuspendida()) {
            throw new RuntimeException('Reactiva la cuenta antes de activarle un plan.');
        }

        if ($cuenta->interna || $plan->esInterno()) {
            throw new RuntimeException('La cuenta interna de BYT SOLUTION no lleva planes.');
        }

        if ($monto < 0) {
            throw new RuntimeException('El monto no puede ser negativo.');
        }

        $suscripcion = DB::transaction(function () use ($cuenta, $plan, $monto, $notas, $admin) {
            Cuenta::whereKey($cuenta->id)->lockForUpdate()->first();

            $suscripcion = $this->suscripciones->activar($cuenta->owner_user_id, $plan->id, $plan->periodicidad, $cuenta->id);

            Pedido::create([
                'user_id' => $cuenta->owner_user_id,
                'cuenta_id' => $cuenta->id,
                'suscripcion_id' => $suscripcion->id,
                'plan_id' => $plan->id,
                'monto' => round($monto, 2),
                'moneda' => 'PEN',
                'estado' => 'pagado',
                'metodo' => 'manual',
                'referencia' => 'manual-'.now()->format('YmdHis').'-'.$cuenta->id,
                // Con monto: se le emitirá el comprobante de BYT cuando esa función esté activa.
                'comprobante_estado' => $monto > 0 ? 'pendiente' : 'no_aplica',
                'notas' => mb_substr('Activado por '.$admin->email.': '.$notas, 0, 500),
            ]);

            return $suscripcion;
        });

        $this->registrar('activó el plan '.$plan->nombre.' a', $cuenta, $admin, ['monto' => $monto]);

        if ($monto > 0) {
            $pedido = Pedido::where('suscripcion_id', $suscripcion->id)->where('metodo', 'manual')->latest('id')->first();
            if ($pedido) {
                EmitirComprobanteByt::dispatch($pedido->id);
            }
        }

        return $suscripcion;
    }

    /**
     * Marca la cuenta como la cuenta interna de BYT SOLUTION (solo una): queda
     * activa, sin vencimiento ni límites, y fuera de las métricas de clientes.
     */
    public function marcarInterna(Cuenta $cuenta, User $admin): void
    {
        if (Cuenta::where('interna', true)->whereKeyNot($cuenta->id)->exists()) {
            throw new RuntimeException('Ya hay una cuenta interna de BYT SOLUTION.');
        }

        DB::transaction(function () use ($cuenta) {
            $plan = Plan::interno();

            Suscripcion::where('cuenta_id', $cuenta->id)->where('estado', 'activa')->update(['estado' => 'vencida']);
            $suscripcion = Suscripcion::create([
                'user_id' => $cuenta->owner_user_id, 'cuenta_id' => $cuenta->id, 'plan_id' => $plan->id,
                'periodo' => Plan::PERIODICIDAD_INTERNA, 'consultas_incluidas' => 0, 'consultas_usadas' => 0,
                'inicia_at' => now(), 'expira_at' => now()->setDate(2099, 12, 31), 'estado' => 'activa',
                'notas' => 'Cuenta interna de BYT SOLUTION',
            ]);
            app(CupoService::class)->sincronizarMes($suscripcion);

            $cuenta->update(['interna' => true, 'estado' => 'activa']);
        });

        $this->registrar('marcó como interna de BYT', $cuenta, $admin);
    }

    private function registrar(string $accion, Cuenta $cuenta, User $admin, array $extra = []): void
    {
        Log::info("Admin {$admin->email} {$accion} la cuenta #{$cuenta->id}", $extra);
    }
}
