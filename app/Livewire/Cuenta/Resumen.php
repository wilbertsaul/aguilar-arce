<?php

namespace App\Livewire\Cuenta;

use App\Models\Cuenta;
use App\Services\CupoService;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Inicio de /app: estado del plan de facturación, cupos del mes y saldo de descargas. */
class Resumen extends Component
{
    #[Locked]
    public int $cuentaId;

    public function mount(Cuenta $cuenta): void
    {
        $this->cuentaId = $cuenta->id;
    }

    public function render(CupoService $cupos)
    {
        $user = auth()->user();
        $cuenta = $user->cuenta();
        abort_unless($cuenta && $cuenta->id === $this->cuentaId, 403);

        // Administrador de empresa u operador: sus empresas, sin datos del plan ni de la cuenta.
        if ($user->limitadoPorEmpresa()) {
            return view('livewire.cuenta.resumen-empresa', [
                'empresas' => $user->empresasAccesibles()->orderBy('razon_social')->get()
                    ->each(fn ($e) => $e->setAttribute('mi_rol', $user->rolEnEmpresa($e))),
            ]);
        }

        $vigente = $cuenta->suscripcionVigente();

        return view('livewire.cuenta.resumen', [
            'cuenta' => $cuenta,
            'vigente' => $vigente?->load('plan'),
            'ultima' => $vigente ? null : $cuenta->ultimaSuscripcion()?->load('plan'),
            'cupos' => $cupos->resumen($cuenta),
            'descargas' => $user->suscripcionActiva(),
            'esDueno' => $user->rolEnCuenta() === 'dueno',
        ]);
    }
}
