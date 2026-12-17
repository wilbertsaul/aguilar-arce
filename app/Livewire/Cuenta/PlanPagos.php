<?php

namespace App\Livewire\Cuenta;

use App\Models\Cuenta;
use App\Models\Plan;
use App\Services\PruebaGratisService;
use Livewire\Attributes\Locked;
use Livewire\Component;
use RuntimeException;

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
        abort_if(auth()->user()->limitadoPorEmpresa(), 403);
        $this->cuentaId = $cuenta->id;

        // Plan elegido en /planes antes de registrarse.
        $slug = session('plan_elegido');
        if ($slug && ($plan = Plan::facturacion()->where('slug', $slug)->first()) && ! $plan->esPrueba()) {
            $this->periodicidad = $plan->periodicidad;
        }
    }

    public function verPeriodicidad(string $periodicidad): void
    {
        $this->periodicidad = $periodicidad === 'anual' ? 'anual' : 'mensual';
    }

    public ?string $errorPrueba = null;

    /** Cuenta sin plan todavía: empieza la prueba gratuita sin pagar. */
    public function empezarPrueba(PruebaGratisService $pruebas)
    {
        $user = auth()->user();
        $cuenta = $user->cuenta();
        abort_unless($cuenta && $cuenta->id === $this->cuentaId && $user->rolEnCuenta() === 'dueno' && $user->hasVerifiedEmail(), 403);

        try {
            $pruebas->iniciar($cuenta);
        } catch (RuntimeException $e) {
            $this->errorPrueba = $e->getMessage();

            return null;
        }

        session()->flash('ok', 'Tu prueba gratuita de '.Plan::DIAS_PRUEBA.' días ya está activa.');

        return $this->redirectRoute('app.inicio');
    }

    public function render(PruebaGratisService $pruebas)
    {
        $user = auth()->user();
        $cuenta = $user->cuenta();
        abort_unless($cuenta && $cuenta->id === $this->cuentaId && ! $user->limitadoPorEmpresa(), 403);
        $vigente = $cuenta->suscripcionVigente();

        return view('livewire.cuenta.plan-pagos', [
            'cuenta' => $cuenta,
            'vigente' => $vigente,
            'enPrueba' => (bool) $vigente?->plan?->esPrueba(),
            'planPrueba' => $pruebas->plan(),
            'pruebaDisponible' => $vigente === null && $pruebas->motivoNoDisponible($cuenta) === null,
            'planes' => Plan::facturacion()->where('activo', true)
                ->where('periodicidad', $this->periodicidad)->orderBy('orden')->get(),
            'pedidos' => $cuenta->pedidos()->with('plan')->latest()->limit(20)->get(),
            'elegido' => session('plan_elegido'),
            'esDueno' => $user->rolEnCuenta() === 'dueno',
            'verificado' => $user->hasVerifiedEmail(),
        ]);
    }
}
