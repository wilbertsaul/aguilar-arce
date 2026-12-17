<?php

namespace App\Livewire\Empresas\Concerns;

use App\Models\Cuenta;
use App\Models\Empresa;
use Illuminate\Database\Eloquent\Builder;

/**
 * Cada petición de Livewire vuelve a resolver la cuenta y la empresa desde el
 * usuario autenticado: nunca se confía en un id enviado por el navegador.
 */
trait ResuelveCuenta
{
    protected function cuenta(): Cuenta
    {
        $cuenta = auth()->user()?->cuenta();
        abort_unless($cuenta, 403);

        return $cuenta;
    }

    protected function esDueno(): bool
    {
        return auth()->user()?->rolEnCuenta() === 'dueno';
    }

    protected function exigirDueno(): void
    {
        abort_unless($this->esDueno(), 403, 'Solo el dueño de la cuenta puede cambiar la configuración.');
    }

    protected function empresaDeLaCuenta(int $id): Empresa
    {
        return $this->accesibles()->findOrFail($id);
    }

    /** Empresas que el usuario puede ver: todas las de su cuenta o solo las asignadas. */
    protected function accesibles(): Builder
    {
        $this->cuenta();

        return auth()->user()->empresasAccesibles();
    }

    protected function puede(string $permiso, ?Empresa $empresa): bool
    {
        return (bool) auth()->user()?->puede($permiso, $empresa);
    }

    protected function exigir(string $permiso, ?Empresa $empresa, string $mensaje = 'Tu usuario no tiene permiso para esta acción.'): void
    {
        abort_unless($this->puede($permiso, $empresa), 403, $mensaje);
    }
}
