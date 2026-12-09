<?php

namespace App\Livewire\Catalogo\Concerns;

use App\Livewire\Empresas\Concerns\ResuelveCuenta;
use App\Models\Empresa;
use Illuminate\Support\Collection;

/** Catálogos por empresa: la empresa elegida siempre se valida contra la cuenta. */
trait EligeEmpresa
{
    use ResuelveCuenta;

    protected function empresas(): Collection
    {
        return $this->cuenta()->empresas()->orderBy('razon_social')->get(['id', 'razon_social', 'ruc']);
    }

    /** Empresa elegida (o la primera de la cuenta); null si la cuenta no tiene empresas. */
    protected function empresaElegida(): ?Empresa
    {
        $empresa = $this->empresa ? $this->cuenta()->empresas()->find($this->empresa) : null;
        $empresa ??= $this->cuenta()->empresas()->orderBy('razon_social')->first();
        $this->empresa = $empresa?->id;

        return $empresa;
    }

    protected function puedeEditar(): bool
    {
        return in_array(auth()->user()?->rolEnCuenta(), ['dueno', 'emisor'], true);
    }

    protected function exigirEditor(): void
    {
        abort_unless($this->puedeEditar(), 403);
    }
}
