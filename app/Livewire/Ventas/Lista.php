<?php

namespace App\Livewire\Ventas;

use App\Jobs\EnviarComprobante;
use App\Livewire\Empresas\Concerns\ResuelveCuenta;
use App\Models\Comprobante;
use App\Models\Cuenta;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Comprobantes emitidos por las empresas de la cuenta. */
class Lista extends Component
{
    use ResuelveCuenta;
    use WithPagination;

    #[Url]
    public ?int $empresa = null;

    #[Url]
    public string $tipo = '';

    #[Url]
    public string $estado = '';

    #[Url]
    public string $buscar = '';

    public ?string $mensaje = null;

    public function mount(Cuenta $cuenta): void
    {
        abort_unless($cuenta->id === $this->cuenta()->id, 403);
    }

    public function updating($campo): void
    {
        if (in_array($campo, ['empresa', 'tipo', 'estado', 'buscar'], true)) {
            $this->resetPage();
        }
    }

    private function consulta()
    {
        $ids = $this->cuenta()->empresas()->withTrashed()->pluck('id');

        return Comprobante::query()
            ->whereIn('empresa_id', $ids)
            ->when($this->empresa && $ids->contains($this->empresa), fn ($q) => $q->where('empresa_id', $this->empresa))
            ->when(array_key_exists($this->tipo, Comprobante::TIPOS), fn ($q) => $q->where('tipo_doc', $this->tipo))
            ->when(array_key_exists($this->estado, Comprobante::ESTADOS), fn ($q) => $q->where('estado', $this->estado))
            ->when(trim($this->buscar) !== '', function ($q) {
                $b = trim($this->buscar);
                $q->where(function ($q) use ($b) {
                    if (preg_match('/^([A-Z0-9]{4})-?(\d+)$/i', $b, $m)) {
                        $q->orWhere(fn ($q) => $q->where('serie', strtoupper($m[1]))->where('numero', (int) $m[2]));
                    }
                    $q->orWhere('cli_num_doc', 'like', $b.'%')->orWhere('cli_nombre', 'like', '%'.$b.'%');
                });
            });
    }

    /** Reintento manual de un comprobante con error de envío. */
    public function reenviar(int $id): void
    {
        abort_unless(in_array(auth()->user()->rolEnCuenta(), ['dueno', 'emisor'], true), 403);

        $c = $this->consulta()->whereKey($id)->first();

        if (! $c || ! in_array($c->estado, ['error', 'pendiente'], true)) {
            $this->mensaje = 'Ese comprobante no se puede reenviar.';

            return;
        }

        EnviarComprobante::dispatch($c->id);
        $this->mensaje = $c->numeroCompleto().' se volvió a poner en cola de envío.';
    }

    public function render()
    {
        $comprobantes = $this->consulta()->with('empresa:id,ruc,razon_social')->latest('id')->paginate(25);

        return view('livewire.ventas.lista', [
            'comprobantes' => $comprobantes,
            'empresas' => $this->cuenta()->empresas()->orderBy('razon_social')->get(['id', 'razon_social']),
            'enCurso' => $comprobantes->contains(fn ($c) => in_array($c->estado, ['pendiente', 'enviado'], true)),
            'puedeEmitir' => in_array(auth()->user()->rolEnCuenta(), ['dueno', 'emisor'], true),
        ]);
    }
}
