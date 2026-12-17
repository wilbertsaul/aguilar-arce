<?php

namespace App\Livewire\Catalogo\Concerns;

use App\Livewire\Empresas\Concerns\ResuelveCuenta;
use App\Models\Empresa;
use Illuminate\Support\Collection;

/** Catálogos por empresa: la empresa elegida siempre se valida contra las accesibles. */
trait EligeEmpresa
{
    use ResuelveCuenta;

    protected function empresas(): Collection
    {
        return $this->accesibles()->orderBy('razon_social')->get(['id', 'razon_social', 'ruc']);
    }

    /** Empresa elegida (o la primera accesible); null si no tiene ninguna. */
    protected function empresaElegida(): ?Empresa
    {
        $empresa = $this->empresa ? $this->accesibles()->find($this->empresa) : null;
        $empresa ??= $this->accesibles()->orderBy('razon_social')->first();
        $this->empresa = $empresa?->id;

        return $empresa;
    }

    /** Permiso de Empresa::PERMISOS que habilita los cambios en esta pantalla. */
    abstract protected function permisoEditar(): string;

    protected function puedeEditar(): bool
    {
        return $this->puede($this->permisoEditar(), $this->empresaElegida());
    }

    protected function exigirEditor(): void
    {
        abort_unless($this->empresaElegida(), 404);
        abort_unless($this->puedeEditar(), 403);
    }
}
