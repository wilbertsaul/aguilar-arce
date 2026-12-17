<?php

namespace App\Livewire\Compras;

use App\Livewire\Catalogo\Concerns\EligeEmpresa;
use App\Models\Lote;
use App\Models\LoteItem;
use App\Models\SscoSujeto;
use App\Services\CupoService;
use App\Services\Facturacion\ComprasService;
use App\Services\SscoService;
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

    #[Url]
    public bool $soloSsco = false;

    /** Ids elegidos con las casillas (se revisan contra el lote en el servidor). */
    public array $seleccion = [];

    /** Se eligieron todos los del filtro, no solo los marcados. */
    public bool $todoElFiltro = false;

    /** Resumen que se muestra antes de descargar lo elegido. */
    public ?array $resumen = null;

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
        if (in_array($campo, ['empresa', 'periodo', 'buscar', 'estado', 'soloSsco'], true)) {
            $this->resetPage();
            $this->mensaje = null;
            $this->resumen = null;
            $this->todoElFiltro = false;
        }
        if (in_array($campo, ['empresa', 'periodo'], true)) {
            $this->seleccion = [];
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

    /** Comprobantes del lote con los filtros de la pantalla. */
    private function filtrados(Lote $lote)
    {
        $buscar = trim($this->buscar);

        return $lote->items()
            ->when($buscar !== '', fn ($q) => $q->where(fn ($w) => $w->where('ruc_emisor', 'like', "%{$buscar}%")
                ->orWhere('razon_social_emisor', 'like', "%{$buscar}%")
                ->orWhere('serie', 'like', "%{$buscar}%")
                ->orWhere('correlativo', 'like', "%{$buscar}%")))
            ->when(array_key_exists($this->estado, self::ESTADOS), fn ($q) => $q->where('estado', $this->estado))
            ->when($this->soloSsco, fn ($q) => $q->whereIn('ruc_emisor', SscoSujeto::activos()->select('ruc')));
    }

    /** Ids elegidos que de verdad son del lote actual (el navegador puede mandar cualquier cosa). */
    private function elegidos(Lote $lote)
    {
        return $this->todoElFiltro
            ? $this->filtrados($lote)
            : $lote->items()->whereIn('id', array_map('intval', $this->seleccion));
    }

    /** Marca o desmarca los comprobantes de la página que se ve. */
    public function alternarPagina(): void
    {
        $lote = $this->loteActual();
        if (! $lote) {
            return;
        }

        $pagina = $this->filtrados($lote)->orderBy('fecha_emision')->orderBy('id')
            ->forPage($this->getPage(), 50)->pluck('id')->map(fn ($id) => (string) $id)->all();
        $marcados = array_intersect($pagina, $this->seleccion);

        $this->seleccion = count($marcados) === count($pagina)
            ? array_values(array_diff($this->seleccion, $pagina))
            : array_values(array_unique([...$this->seleccion, ...$pagina]));
        $this->todoElFiltro = false;
        $this->resumen = null;
    }

    public function elegirTodoElFiltro(): void
    {
        $this->todoElFiltro = true;
        $this->resumen = null;
    }

    public function limpiarSeleccion(): void
    {
        $this->reset(['seleccion', 'todoElFiltro', 'resumen']);
    }

    /** Antes de descargar: cuántos se pedirán, cuántos ya están y cuánto cupo queda. */
    public function prepararDescarga(CupoService $cupos): void
    {
        $this->exigirEditor();
        $lote = $this->loteActual();
        if (! $lote) {
            return;
        }

        $porEstado = $this->elegidos($lote)->selectRaw('estado, count(*) as n')->groupBy('estado')->pluck('n', 'estado');
        $pedir = (int) collect(LoteItem::DESCARGABLES)->sum(fn ($e) => $porEstado[$e] ?? 0);

        if ($pedir === 0) {
            $this->aviso('Los comprobantes elegidos ya están descargados o en cola.');

            return;
        }

        $this->resumen = [
            'pedir' => $pedir,
            'listos' => (int) ($porEstado['ok'] ?? 0) + (int) ($porEstado['pendiente'] ?? 0),
            'cupo' => $cupos->disponible($this->cuenta(), 'compras'),
        ];
    }

    public function confirmarDescarga(ComprasService $compras, ?int $limite = null): void
    {
        $this->exigirEditor();
        $lote = $this->loteActual();
        if (! $lote) {
            return;
        }

        try {
            $n = $compras->descargarSeleccion($lote, $this->elegidos($lote)->pluck('id')->all(), $limite);
            $this->aviso($n ? "Descargando {$n} comprobante".($n === 1 ? '' : 's').'. El avance se actualiza solo.' : 'No había comprobantes por descargar.');
            $this->limpiarSeleccion();
        } catch (\Throwable $e) {
            $this->resumen = null;
            $this->aviso($e->getMessage(), true);
        }
    }

    public function reintentarFallidos(ComprasService $compras): void
    {
        $this->exigirEditor();
        $lote = $this->loteActual();
        if (! $lote) {
            return;
        }

        try {
            $n = $compras->descargarSeleccion($lote, $lote->items()->whereIn('estado', ['error', 'sin_credito'])->pluck('id')->all());
            $this->aviso("Reintentando {$n} comprobante".($n === 1 ? '' : 's').'.');
        } catch (\Throwable $e) {
            $this->aviso($e->getMessage(), true);
        }
    }

    /** ZIP solo con los elegidos ya descargados. La lista viaja en la sesión, no en la URL. */
    public function zipSeleccion()
    {
        $lote = $this->loteActual();
        $ids = $lote ? $this->elegidos($lote)->where('estado', 'ok')->pluck('id')->all() : [];

        if ($ids === []) {
            $this->aviso('Entre los elegidos no hay comprobantes descargados.');

            return null;
        }

        session()->put('compras-zip.'.$lote->id, $ids);

        return $this->redirectRoute('app.compras.zip', ['lote' => $lote->id, 'seleccion' => 1]);
    }

    public function render(ComprasService $compras, CupoService $cupos)
    {
        $empresa = $this->empresaElegida();
        $lote = $empresa ? $compras->lote($empresa, $this->periodoSire()) : null;
        $items = null;
        $conteo = collect();

        if ($lote) {
            $conteo = $lote->items()->selectRaw('estado, count(*) as n')->groupBy('estado')->pluck('n', 'estado');
            $items = $this->filtrados($lote)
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
            // Ingreso a almacén: solo empresas con punto de venta y permiso de productos.
            'puedeIngresar' => $empresa && $empresa->tienePos() && $this->puede('productos', $empresa),
            'ingresadas' => $items && $empresa && $empresa->tienePos()
                ? \App\Models\Ingreso::where('empresa_id', $empresa->id)->whereIn('lote_item_id', $items->pluck('id'))->pluck('lote_item_id')->flip()
                : collect(),
            'fallidos' => (int) ($conteo['error'] ?? 0) + (int) ($conteo['sin_credito'] ?? 0),
            'elegidos' => $lote ? ($this->todoElFiltro ? $this->filtrados($lote)->count() : $this->elegidos($lote)->count()) : 0,
            'totalFiltro' => $lote ? $this->filtrados($lote)->count() : 0,
            'ssco' => $items ? SscoSujeto::activos()->whereIn('ruc', $items->pluck('ruc_emisor'))->get()->groupBy('ruc') : collect(),
            'sscoEnPeriodo' => $lote ? $lote->items()->whereIn('ruc_emisor', SscoSujeto::activos()->select('ruc'))->count() : 0,
            'sscoEstado' => app(SscoService::class)->estado(),
        ]);
    }
}
