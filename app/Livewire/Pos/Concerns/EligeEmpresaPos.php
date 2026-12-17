<?php

namespace App\Livewire\Pos\Concerns;

use App\Livewire\Empresas\Concerns\ResuelveCuenta;
use App\Models\Empresa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Pantallas del punto de venta: solo empresas accesibles que tienen POS y donde el usuario puede vender. */
trait EligeEmpresaPos
{
    use ResuelveCuenta;

    protected function conPos(): Builder
    {
        // El almacén pide «productos»; el resto de pantallas, «vender».
        $ids = auth()->user()->idsConPermiso(property_exists($this, 'permisoPos') ? $this->permisoPos : 'vender');

        return $this->accesibles()->whereNotIn('pos_tipo', ['ninguno'])->whereNotNull('pos_tipo')->whereIn('empresas.id', $ids);
    }

    protected function empresas(): Collection
    {
        return $this->conPos()->orderBy('razon_social')->get(['empresas.id', 'razon_social', 'ruc', 'pos_tipo']);
    }

    protected function empresaElegida(): ?Empresa
    {
        $empresa = $this->empresa ? $this->conPos()->find($this->empresa) : null;
        $empresa ??= $this->conPos()->orderBy('razon_social')->first();
        $this->empresa = $empresa?->id;

        return $empresa;
    }

    protected function exigirEmpresa(): Empresa
    {
        $empresa = $this->empresaElegida();
        abort_unless($empresa, 404);

        return $empresa;
    }
}
