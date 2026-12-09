<?php

namespace App\Livewire\Ventas;

use App\Livewire\Empresas\Concerns\ResuelveCuenta;
use App\Models\Comprobante;
use App\Models\SunatOperacion;
use App\Services\Facturacion\AnulacionService;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Historial de anulaciones (comunicaciones de baja y resúmenes) y su ticket en SUNAT. */
class Anulaciones extends Component
{
    use ResuelveCuenta;
    use WithPagination;

    public const ESTADOS = [
        'enviado' => 'En proceso', 'aceptado' => 'Aceptada', 'observado' => 'Aceptada con observaciones',
        'rechazado' => 'Rechazada', 'error' => 'Error de envío', 'pendiente' => 'Pendiente',
    ];

    #[Url]
    public ?int $empresa = null;

    #[Url]
    public string $estado = '';

    public ?string $mensaje = null;

    public function updating($campo): void
    {
        if (in_array($campo, ['empresa', 'estado'], true)) {
            $this->resetPage();
        }
    }

    private function consulta()
    {
        $ids = $this->cuenta()->empresas()->withTrashed()->pluck('id');

        return SunatOperacion::query()
            ->whereIn('empresa_id', $ids)
            ->when($this->empresa && $ids->contains($this->empresa), fn ($q) => $q->where('empresa_id', $this->empresa))
            ->when(array_key_exists($this->estado, self::ESTADOS), fn ($q) => $q->where('estado', $this->estado));
    }

    public function consultar(int $id, AnulacionService $anulaciones): void
    {
        abort_unless(in_array(auth()->user()->rolEnCuenta(), ['dueno', 'emisor'], true), 403);

        $op = $this->consulta()->whereKey($id)->first();

        if (! $op) {
            return;
        }

        $op = $anulaciones->consultar($op);
        $this->mensaje = $op->estado === 'enviado'
            ? 'SUNAT aún está procesando '.$op->referencia.'. Vuelve a consultar en unos minutos.'
            : $op->referencia.': '.(self::ESTADOS[$op->estado] ?? $op->estado).'.';
    }

    public function render()
    {
        $ops = $this->consulta()->with(['empresa:id,razon_social', 'comprobante:id,tipo_doc,serie,numero,total,moneda,cli_nombre', 'usuario:id,name'])
            ->latest('id')->paginate(25);

        return view('livewire.ventas.anulaciones', [
            'operaciones' => $ops,
            'empresas' => $this->cuenta()->empresas()->orderBy('razon_social')->get(['id', 'razon_social']),
            'enCurso' => $ops->contains(fn ($o) => $o->enCurso()),
            'puedeEmitir' => in_array(auth()->user()->rolEnCuenta(), ['dueno', 'emisor'], true),
            'tipos' => Comprobante::TIPOS,
        ]);
    }
}
