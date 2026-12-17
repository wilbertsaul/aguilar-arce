<?php

namespace App\Livewire\Compras;

use App\Livewire\Catalogo\Concerns\EligeEmpresa;
use App\Models\Lote;
use App\Models\LoteItem;
use App\Services\CupoService;
use App\Services\Facturacion\ComprasService;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Compras por empresa y periodo: propuesta RCE de SIRE y descarga de XML/CDR/PDF. */
class Lista extends Component
{
    use EligeEmpresa;
    use WithPagination;

    public const ESTADOS = [
        'listado' => 'Sin descargar', 'pendiente' => 'Descargando', 'ok' => 'Descargado',
        'error' => 'Error', 'sin_credito' => 'Sin cupo',
    ];

    #[Url]
    public ?int $empresa = null;

    /** Periodo en formato del input month (YYYY-MM). */
    #[Url]
    public string $periodo = '';

    #[Url]
    public string $buscar = '';

    #[Url]
    public string $estado = '';

    public ?string $mensaje = null;

    public bool $error = false;

    public function mount(): void
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $this->periodo)) {
            $this->periodo = now()->format('Y-m');
        }
    }

    protected function permisoEditar(): string
    {
        return 'compras';
    }

    public function updating($campo): void
    {
        if (in_array($campo, ['empresa', 'periodo', 'buscar', 'estado'], true)) {
            $this->resetPage();
            $this->mensaje = null;
        }
    }

    private function periodoSire(): string
    {
        return str_replace('-', '', $this->periodo);
    }

    private function loteActual(): ?Lote
    {
        $empresa = $this->empresaElegida();

        return $empresa ? app(ComprasService::class)->lote($empresa, $this->periodoSire()) : null;
    }

    private function aviso(string $texto, bool $error = false): void
    {
        $this->mensaje = $texto;
        $this->error = $error;
    }

    public function listar(ComprasService $compras): void
    {
        $this->exigirEditor();
        $empresa = $this->empresaElegida();

        if (! $empresa) {
            return;
        }

        try {
            $compras->listar($empresa, $this->periodoSire(), auth()->user());
            $this->aviso('Consultando la propuesta de SIRE. Suele tardar menos de un minuto.');
        } catch (\Throwable $e) {
            $this->aviso($e->getMessage(), true);
        }
    }

    public function descargar(int $itemId, ComprasService $compras): void
    {
        $this->exigirEditor();
        $item = $this->loteActual()?->items()->find($itemId);

        if (! $item) {
            return;
        }

        try {
            $compras->descargar($item);
            $this->aviso('Descargando '.$item->numero().'.');
        } catch (\Throwable $e) {
            $this->aviso($e->getMessage(), true);
        }
    }

    public function descargarTodo(ComprasService $compras): void
    {
        $this->exigirEditor();
        $lote = $this->loteActual();

        if (! $lote) {
            return;
        }

        try {
            $n = $compras->descargarTodo($lote);
            $this->aviso($n ? "Descargando {$n} comprobante".($n === 1 ? '' : 's').'. Cada uno que se traiga de SUNAT usa una descarga de tu plan.' : 'No hay comprobantes pendientes de descargar.');
        } catch (\Throwable $e) {
            $this->aviso($e->getMessage(), true);
        }
    }

    public function render(ComprasService $compras, CupoService $cupos)
    {
        $empresa = $this->empresaElegida();
        $lote = $empresa ? $compras->lote($empresa, $this->periodoSire()) : null;
        $items = null;
        $conteo = collect();

        if ($lote) {
            $conteo = $lote->items()->selectRaw('estado, count(*) as n')->groupBy('estado')->pluck('n', 'estado');
            $buscar = trim($this->buscar);
            $items = $lote->items()
                ->when($buscar !== '', fn ($q) => $q->where(fn ($w) => $w->where('ruc_emisor', 'like', "%{$buscar}%")
                    ->orWhere('razon_social_emisor', 'like', "%{$buscar}%")
                    ->orWhere('serie', 'like', "%{$buscar}%")
                    ->orWhere('correlativo', 'like', "%{$buscar}%")))
                ->when(array_key_exists($this->estado, self::ESTADOS), fn ($q) => $q->where('estado', $this->estado))
                ->orderBy('fecha_emision')->orderBy('id')
                ->paginate(50);
        }

        $cuenta = $this->cuenta();
        $plan = $cuenta->suscripcionVigente()?->plan;

        return view('livewire.compras.lista', [
            'empresas' => $this->empresas(),
            'empresaActual' => $empresa,
            'lote' => $lote,
            'items' => $items,
            'conteo' => $conteo,
            'listando' => $compras->listando($lote),
            'enCola' => (int) ($conteo['pendiente'] ?? 0),
            'noDisponible' => $empresa ? $compras->motivoNoDisponible($empresa) : null,
            'cupo' => $plan ? $cupos->disponible($cuenta, 'compras') : 0,
            'permiteLote' => (bool) $plan?->permite_lote,
            'puedeEditar' => $this->puedeEditar(),
            'puedeConfigurar' => $this->puede('configurar', $empresa),
            'nombrePeriodo' => $compras->periodoValido($this->periodoSire()) ? ComprasService::nombrePeriodo($this->periodoSire()) : null,
            'tipos' => LoteItem::TIPOS,
        ]);
    }
}
