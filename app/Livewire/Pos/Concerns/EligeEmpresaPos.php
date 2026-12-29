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
        return $this->conPos()->orderBy('razon_social')->get(['empresas.id', 'razon_social', 'nombre_comercial', 'ruc', 'pos_tipo', 'produccion']);
    }

    /** Empresas de la cuenta que el usuario ve pero que no tienen punto de venta (rubro «Ninguno»). */
    protected function sinPos(): int
    {
        return $this->accesibles()->where(fn ($q) => $q->whereNull('pos_tipo')->orWhere('pos_tipo', 'ninguno'))->count();
    }

    /** Última empresa elegida en esta sesión, si todavía tiene punto de venta para el usuario. */
    protected function empresaRecordada(): ?Empresa
    {
        $id = session('pos.empresa');

        return $id ? $this->conPos()->find($id) : null;
    }

    protected function empresaElegida(): ?Empresa
    {
        $empresa = $this->empresa ? $this->conPos()->find($this->empresa) : null;
        $empresa ??= $this->empresaRecordada();
        $empresa ??= $this->conPos()->orderBy('razon_social')->first();
        $this->empresa = $empresa?->id;

        if ($empresa && session('pos.empresa') !== $empresa->id) {
            session(['pos.empresa' => $empresa->id]);
        }

        return $empresa;
    }

    protected function exigirEmpresa(): Empresa
    {
        $empresa = $this->empresaElegida();
        abort_unless($empresa, 404);

        return $empresa;
    }
}
