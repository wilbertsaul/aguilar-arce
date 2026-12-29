<?php

namespace App\Livewire\Pos;

use App\Livewire\Pos\Concerns\EligeEmpresaPos;
use App\Models\CajaTurno;
use App\Models\Venta;
use App\Services\Pos\DevolucionService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Ventas del punto de venta. El operador ve solo las suyas; el administrador, todas,
 * y puede anularlas o registrar devoluciones.
 */
class Ventas extends Component
{
    use EligeEmpresaPos;
    use WithPagination;

    #[Url]
    public ?int $empresa = null;

    #[Url]
    public string $fecha = '';

    /** Venta abierta en el panel de anulación o devolución. */
    public ?int $devolverId = null;

    public string $tipoDev = 'devolucion';

    /** @var array<int|string, string|float> id de línea => cantidad */
    public array $cantidades = [];

    public string $motivoDev = '';

    public bool $reponer = true;

    public string $medioDev = 'efectivo';

    public ?string $mensaje = null;

    public bool $error = false;

    public function updating($campo): void
    {
        if (in_array($campo, ['fecha', 'empresa'], true)) {
            $this->resetPage();
            $this->cerrarDevolucion();
        }
    }

    private function ventaDevolver(): ?Venta
    {
        $empresa = $this->empresaElegida();

        return $this->devolverId && $empresa
            ? Venta::where('empresa_id', $empresa->id)->with(['items.devoluciones', 'comprobante', 'empresa'])->find($this->devolverId)
            : null;
    }

    public function abrirDevolucion(int $id, DevolucionService $servicio): void
    {
        $empresa = $this->exigirEmpresa();
        $venta = Venta::where('empresa_id', $empresa->id)->with(['items.devoluciones', 'comprobante', 'empresa'])->findOrFail($id);

        $this->mensaje = null;
        if ($razon = $servicio->motivoNoDevolvible($venta, auth()->user())) {
            $this->aviso($razon, true);

            return;
        }

        $this->devolverId = $venta->id;
        $this->tipoDev = 'devolucion';
        $this->motivoDev = '';
        $this->reponer = true;
        $this->medioDev = 'efectivo';
        $this->cantidades = $venta->items->mapWithKeys(fn ($i) => [$i->id => ''])->all();
        $this->resetValidation();
    }

    public function cerrarDevolucion(): void
    {
        $this->devolverId = null;
        $this->cantidades = [];
        $this->resetValidation();
    }

    /** Llena todas las cantidades pendientes (devolución completa). */
    public function devolverTodo(): void
    {
        $venta = $this->ventaDevolver();
        foreach ($venta?->items ?? [] as $i) {
            $this->cantidades[$i->id] = (string) max(0, round($i->cantidad - $i->devoluciones->sum('cantidad'), 4));
        }
    }

    public function confirmarDevolucion(DevolucionService $servicio): void
    {
        $venta = $this->ventaDevolver() ?? abort(404);
        $this->resetValidation();

        try {
            $d = $servicio->registrar($venta, auth()->user(), [
                'tipo' => $this->tipoDev, 'motivo' => $this->motivoDev, 'lineas' => $this->cantidades,
                'repone_stock' => $this->reponer, 'medio' => $this->medioDev,
            ]);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }

        $texto = ($d->tipo === 'anulacion' ? 'Venta anulada' : 'Devolución registrada').' por S/ '.number_format($d->monto, 2).'.';
        if ($d->reembolso > 0) {
            $texto .= ' Devuelve S/ '.number_format($d->reembolso, 2).' en '.mb_strtolower(CajaTurno::MEDIOS[$d->medio] ?? $d->medio).'.';
        }
        if ($d->a_saldo > 0) {
            $texto .= ' Se rebajó S/ '.number_format($d->a_saldo, 2).' del saldo por cobrar.';
        }
        if ($d->comprobante) {
            $texto .= ' Nota de crédito '.$d->comprobante->numeroCompleto().' enviada a SUNAT.';
        }

        $this->cerrarDevolucion();
        $this->aviso($texto);
    }

    private function aviso(string $texto, bool $error = false): void
    {
        $this->mensaje = $texto;
        $this->error = $error;
    }

    /** Vista previa de lo que se devolverá con las cantidades escritas. */
    private function previa(?Venta $venta): array
    {
        if (! $venta) {
            return [];
        }

        $monto = 0.0;
        foreach ($venta->items as $i) {
            $pendiente = round($i->cantidad - $i->devoluciones->sum('cantidad'), 4);
            $cant = $this->tipoDev === 'anulacion' ? $pendiente : min((float) ($this->cantidades[$i->id] ?? 0), $pendiente);
            if ($cant <= 0) {
                continue;
            }
            $monto += abs($cant - $pendiente) < 0.00001 ? $i->total - $i->devoluciones->sum('total') : $cant * $i->precio_unitario;
        }
        $monto = round(min($monto, $venta->porDevolver()), 2);
        $aSaldo = $venta->forma_pago === 'credito' ? round(min($venta->saldo, $monto), 2) : 0.0;

        return ['monto' => $monto, 'a_saldo' => $aSaldo, 'reembolso' => round($monto - $aSaldo, 2)];
    }

    public function render(DevolucionService $servicio)
    {
        $empresa = $this->empresaElegida();
        $user = auth()->user();
        $fecha = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->fecha) ? $this->fecha : today()->toDateString();
        $admin = $empresa && $user->puede('administrar_pos', $empresa);

        $q = Venta::where('empresa_id', $empresa?->id ?? 0)
            ->when($empresa && ! $admin, fn ($q) => $q->where('user_id', $user->id))
            ->whereDate('created_at', $fecha);

        $devolver = $admin ? $this->ventaDevolver() : null;

        return view('livewire.pos.ventas', [
            'empresas' => $this->empresas(),
            'empresaActual' => $empresa,
            'ventas' => (clone $q)->with(['comprobante', 'user', 'pagos', 'devoluciones.comprobante'])->latest('id')->paginate(30),
            'total' => round((float) (clone $q)->sum('total') - (float) (clone $q)->sum('devuelto'), 2),
            'fechaElegida' => $fecha,
            'admin' => $admin,
            'devolver' => $devolver,
            'previa' => $this->previa($devolver),
            'necesitaNota' => $devolver ? $servicio->necesitaNota($devolver) : false,
            'medios' => CajaTurno::MEDIOS,
        ]);
    }
}
