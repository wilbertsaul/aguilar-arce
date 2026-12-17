<?php

namespace App\Livewire\Pos;

use App\Livewire\Pos\Concerns\EligeEmpresaPos;
use App\Models\CajaTurno;
use App\Models\Venta;
use App\Services\Pos\AbonoService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Ventas al crédito (facturas con cuotas) y sus abonos. */
class Creditos extends Component
{
    use EligeEmpresaPos;
    use WithPagination;

    #[Url]
    public ?int $empresa = null;

    #[Url]
    public bool $pendientes = true;

    public ?int $abonando = null;

    public string $medio = 'efectivo';

    public string $monto = '';

    public string $operacion = '';

    public ?string $mensaje = null;

    public bool $error = false;

    public function updating($campo): void
    {
        $this->resetPage();
    }

    public function abrirAbono(int $id): void
    {
        $v = Venta::where('empresa_id', $this->exigirEmpresa()->id)->findOrFail($id);
        [$this->abonando, $this->monto, $this->medio, $this->operacion, $this->mensaje] = [$v->id, number_format($v->saldo, 2, '.', ''), 'efectivo', '', null];
    }

    public function abonar(AbonoService $abonos): void
    {
        $v = Venta::where('empresa_id', $this->exigirEmpresa()->id)->findOrFail((int) $this->abonando);
        try {
            $a = $abonos->registrar($v, auth()->user(), $this->medio, (float) $this->monto, $this->operacion);
            [$this->mensaje, $this->error, $this->abonando] = ['Abono de S/ '.number_format($a->monto, 2).' registrado en '.$v->numeroInterno().'.', false, null];
        } catch (ValidationException $e) {
            [$this->mensaje, $this->error] = [collect($e->errors())->flatten()->first(), true];
        }
    }

    public function render()
    {
        $empresa = $this->empresaElegida();
        $q = Venta::where('empresa_id', $empresa?->id ?? 0)->where('forma_pago', 'credito')->where('estado', '!=', 'anulada');

        return view('livewire.pos.creditos', [
            'empresas' => $this->empresas(),
            'empresaActual' => $empresa,
            'ventas' => (clone $q)->when($this->pendientes, fn ($w) => $w->where('saldo', '>', 0))
                ->with(['comprobante', 'abonos.user'])->latest('id')->paginate(30),
            'porCobrar' => (float) (clone $q)->sum('saldo'),
            'medios' => CajaTurno::MEDIOS,
        ]);
    }
}
