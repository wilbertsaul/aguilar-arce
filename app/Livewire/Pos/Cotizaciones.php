<?php

namespace App\Livewire\Pos;

use App\Livewire\Pos\Concerns\EligeEmpresaPos;
use App\Models\Cotizacion;
use App\Services\Pos\CotizacionPdf;
use App\Services\Pos\CotizacionService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Cotizaciones: ver, enviar por WhatsApp, anular y convertir en venta. */
class Cotizaciones extends Component
{
    use EligeEmpresaPos;
    use WithPagination;

    #[Url]
    public ?int $empresa = null;

    #[Url]
    public string $buscar = '';

    public ?int $enviando = null;

    public string $telefono = '';

    public ?string $mensaje = null;

    public bool $error = false;

    public function updating($campo): void
    {
        $this->resetPage();
    }

    private function cotizacion(int $id): Cotizacion
    {
        return Cotizacion::where('empresa_id', $this->exigirEmpresa()->id)->findOrFail($id);
    }

    public function abrirEnvio(int $id): void
    {
        $c = $this->cotizacion($id);
        $this->enviando = $c->id;
        $this->telefono = (string) $c->cli_telefono;
        $this->mensaje = null;
    }

    public function enviar(CotizacionPdf $pdf): void
    {
        $r = $pdf->enviarWhatsapp($this->cotizacion((int) $this->enviando), $this->telefono);
        $this->mensaje = $r['mensaje'];
        $this->error = ! $r['ok'];
        if ($r['ok']) {
            $this->enviando = null;
        }
    }

    public function anular(int $id, CotizacionService $servicio): void
    {
        try {
            $servicio->anular($this->cotizacion($id), auth()->user());
            [$this->mensaje, $this->error] = ['Cotización anulada.', false];
        } catch (ValidationException $e) {
            [$this->mensaje, $this->error] = [collect($e->errors())->flatten()->first(), true];
        }
    }

    public function render()
    {
        $empresa = $this->empresaElegida();
        $texto = trim($this->buscar);

        return view('livewire.pos.cotizaciones', [
            'empresas' => $this->empresas(),
            'empresaActual' => $empresa,
            'cotizaciones' => Cotizacion::where('empresa_id', $empresa?->id ?? 0)
                ->when($texto !== '', fn ($q) => $q->where(fn ($w) => $w->where('cli_nombre', 'like', '%'.$texto.'%')
                    ->orWhere('cli_num_doc', $texto)->orWhere('numero', (int) preg_replace('/\D/', '', $texto))))
                ->with(['user', 'items'])->latest('id')->paginate(30),
            'puedeWhatsapp' => $empresa && app(CotizacionPdf::class)->motivoNoEnvio((new Cotizacion(['estado' => 'vigente']))->setRelation('empresa', $empresa)) === null,
        ]);
    }
}
