<?php

namespace App\Livewire\Pos;

use App\Livewire\Pos\Concerns\EligeEmpresaPos;
use App\Models\Venta;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Ventas del punto de venta. El operador ve solo las suyas; el administrador, todas. */
class Ventas extends Component
{
    use EligeEmpresaPos;
    use WithPagination;

    #[Url]
    public ?int $empresa = null;

    #[Url]
    public string $fecha = '';

    public function updating($campo): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $empresa = $this->empresaElegida();
        $user = auth()->user();
        $fecha = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->fecha) ? $this->fecha : today()->toDateString();

        $q = Venta::where('empresa_id', $empresa?->id ?? 0)
            ->when($empresa && ! $user->puede('administrar_pos', $empresa), fn ($q) => $q->where('user_id', $user->id))
            ->whereDate('created_at', $fecha);

        return view('livewire.pos.ventas', [
            'empresas' => $this->empresas(),
            'empresaActual' => $empresa,
            'ventas' => (clone $q)->with(['comprobante', 'user', 'pagos'])->latest('id')->paginate(30),
            'total' => (float) (clone $q)->where('estado', '!=', 'anulada')->sum('total'),
            'fechaElegida' => $fecha,
        ]);
    }
}
