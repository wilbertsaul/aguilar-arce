<?php

namespace App\Livewire\Cuenta;

use App\Models\Cuenta;
use App\Models\Plan;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Plan y pagos: elegir/renovar el plan de facturación e historial de pagos.
 * El pago lo hace resources/js/culqi-pago.js (botones data-pagar-plan).
 */
class PlanPagos extends Component
{
    #[Locked]
    public int $cuentaId;

    public string $periodicidad = 'mensual';

    public function mount(Cuenta $cuenta): void
    {
        $this->cuentaId = $cuenta->id;

        // Plan elegido en /planes antes de registrarse.
        $slug = session('plan_elegido');
        if ($slug && ($plan = Plan::facturacion()->where('slug', $slug)->first())) {
            $this->periodicidad = $plan->periodicidad;
        }
    }

    public function verPeriodicidad(string $periodicidad): void
    {
        $this->periodicidad = $periodicidad === 'anual' ? 'anual' : 'mensual';
    }

    public function render()
    {
        $user = auth()->user();
        $cuenta = $user->cuenta();
        abort_unless($cuenta && $cuenta->id === $this->cuentaId, 403);

        return view('livewire.cuenta.plan-pagos', [
            'cuenta' => $cuenta,
            'vigente' => $cuenta->suscripcionVigente(),
            'planes' => Plan::facturacion()->where('activo', true)
                ->where('periodicidad', $this->periodicidad)->orderBy('orden')->get(),
            'pedidos' => $cuenta->pedidos()->with('plan')->latest()->limit(20)->get(),
            'elegido' => session('plan_elegido'),
            'esDueno' => $user->rolEnCuenta() === 'dueno',
            'verificado' => $user->hasVerifiedEmail(),
        ]);
    }
}
