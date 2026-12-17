<?php

namespace App\Livewire\Compras;

use App\Models\SscoSujeto;
use App\Services\SscoService;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Buscador de la lista pública de SUNAT de sujetos sin capacidad operativa (SSCO). */
class Ssco extends Component
{
    use WithPagination;

    #[Url]
    public string $buscar = '';

    #[Url]
    public string $lista = '';

    public function updated(string $campo): void
    {
        $this->resetPage();
    }

    public function render(SscoService $ssco)
    {
        $buscar = trim($this->buscar);
        $sujetos = mb_strlen($buscar) < 3 && $this->lista === '' ? null : SscoSujeto::activos()
            ->when($buscar !== '', fn ($q) => ctype_digit($buscar)
                ? $q->where('ruc', 'like', $buscar.'%')
                : $q->where('razon_social', 'like', '%'.$buscar.'%'))
            ->when(array_key_exists($this->lista, SscoSujeto::LISTAS), fn ($q) => $q->where('lista', $this->lista))
            ->orderBy('razon_social')
            ->paginate(25);

        return view('livewire.compras.ssco', [
            'sujetos' => $sujetos,
            'estado' => $ssco->estado(),
            'total' => SscoSujeto::activos()->count(),
            'listas' => SscoSujeto::LISTAS,
            'paginas' => collect(array_keys(SscoSujeto::LISTAS))->mapWithKeys(fn ($l) => [$l => SscoService::pagina($l)]),
        ]);
    }
}
