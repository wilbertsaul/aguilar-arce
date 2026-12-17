<?php

namespace App\Livewire\Pos;

use App\Livewire\Pos\Concerns\EligeEmpresaPos;
use App\Models\Ingreso;
use App\Models\Producto;
use App\Services\Pos\IngresoService;
use App\Services\Pos\StockService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Ingresos al almacén: manual o desde una compra descargada de SUNAT. Las
 * líneas del XML se relacionan con productos propios (o se crean) y el
 * sistema recuerda esa relación por proveedor y código.
 */
class Almacen extends Component
{
    use EligeEmpresaPos;
    use WithPagination;

    protected string $permisoPos = 'productos';

    #[Url]
    public ?int $empresa = null;

    /** Compra descargada (lote_items.id) que se está ingresando. */
    #[Url]
    public ?int $compra = null;

    public bool $formulario = false;

    public array $proveedor = ['ruc' => '', 'razon_social' => ''];

    public string $documento = '';

    public string $fecha = '';

    public string $observacion = '';

    public array $lineas = [];

    public ?string $mensaje = null;

    public bool $error = false;

    public function mount(IngresoService $servicio): void
    {
        $this->fecha = today()->toDateString();
        if ($this->compra) {
            $this->cargarCompra($servicio);
        }
    }

    private function cargarCompra(IngresoService $servicio): void
    {
        $empresa = $this->exigirEmpresa();
        try {
            $item = $servicio->compra($empresa, (int) $this->compra);
            if ($ya = $servicio->yaIngresada($item)) {
                throw ValidationException::withMessages(['compra' => 'La compra '.$item->numero().' ya se ingresó al almacén el '.$ya->created_at->format('d/m/Y').'.']);
            }
            $this->lineas = array_map(fn ($l) => [
                'codigo_proveedor' => $l['codigo'], 'descripcion_proveedor' => $l['descripcion'], 'unidad_proveedor' => $l['unidad'],
                'producto_id' => (string) $l['producto_id'], 'presentacion_id' => (string) $l['presentacion_id'],
                'cantidad' => (string) $l['cantidad'], 'costo_unitario' => (string) $l['costo'],
            ], $servicio->propuesta($empresa, $item));
            $this->proveedor = ['ruc' => $item->ruc_emisor, 'razon_social' => (string) $item->razon_social_emisor];
            $this->documento = $item->numero();
            $this->fecha = $item->fecha_emision?->toDateString() ?? $this->fecha;
            $this->formulario = true;
        } catch (ValidationException $e) {
            $this->compra = null;
            [$this->mensaje, $this->error] = [collect($e->errors())->flatten()->first(), true];
        }
    }

    public function nuevo(): void
    {
        $this->reset(['compra', 'proveedor', 'documento', 'observacion', 'mensaje']);
        $this->fecha = today()->toDateString();
        $this->lineas = [$this->lineaVacia()];
        $this->formulario = true;
    }

    public function cancelar(): void
    {
        $this->reset(['compra', 'proveedor', 'documento', 'observacion', 'lineas', 'formulario']);
    }

    private function lineaVacia(): array
    {
        return ['codigo_proveedor' => '', 'descripcion_proveedor' => '', 'unidad_proveedor' => null, 'producto_id' => '', 'presentacion_id' => '', 'cantidad' => '1', 'costo_unitario' => ''];
    }

    public function agregarLinea(): void
    {
        if (! $this->compra && count($this->lineas) < IngresoService::MAX_LINEAS) {
            $this->lineas[] = $this->lineaVacia();
        }
    }

    public function quitarLinea(int $i): void
    {
        unset($this->lineas[$i]);
        $this->lineas = array_values($this->lineas);
    }

    public function updated($campo): void
    {
        // Al cambiar el producto, la presentación anterior ya no aplica.
        if (preg_match('/^lineas\.(\d+)\.producto_id$/', $campo, $m)) {
            $this->lineas[(int) $m[1]]['presentacion_id'] = '';
        }
    }

    /** Crea un producto con la descripción del proveedor; el precio de venta se ajusta luego en Productos. */
    public function crearProducto(int $i): void
    {
        $empresa = $this->exigirEmpresa();
        abort_unless(auth()->user()->puede('productos', $empresa), 403);
        $l = $this->lineas[$i] ?? abort(404);
        $descripcion = mb_substr(trim((string) $l['descripcion_proveedor']), 0, 500);
        if ($descripcion === '') {
            [$this->mensaje, $this->error] = ['Escribe la descripción del producto en la línea.', true];

            return;
        }

        $costo = max(0, (float) $l['costo_unitario']);
        $p = DB::transaction(fn () => Producto::create([
            'empresa_id' => $empresa->id, 'descripcion' => $descripcion, 'unidad' => array_key_exists((string) $l['unidad_proveedor'], \App\Models\ComprobanteItem::UNIDADES) ? $l['unidad_proveedor'] : 'NIU',
            'moneda' => 'PEN', 'afectacion' => $empresa->afectacion_defecto ?: '10',
            'precio' => round($costo * (1 + $empresa->tasaIgv()), 2) ?: 0.01, 'costo' => $costo, 'controla_stock' => true,
        ]));
        $this->lineas[$i]['producto_id'] = (string) $p->id;
        $this->lineas[$i]['presentacion_id'] = '';
        [$this->mensaje, $this->error] = ['Producto «'.$p->descripcion.'» creado con precio de venta igual al costo con IGV. Ajusta su precio en Productos.', false];
    }

    public function guardar(IngresoService $servicio): void
    {
        $empresa = $this->exigirEmpresa();
        try {
            $ingreso = $servicio->registrar($empresa, auth()->user(), [
                'lote_item_id' => $this->compra, 'proveedor' => $this->proveedor, 'documento' => $this->documento,
                'fecha' => $this->fecha, 'observacion' => $this->observacion, 'lineas' => $this->lineas,
            ]);
        } catch (ValidationException $e) {
            [$this->mensaje, $this->error] = [collect($e->errors())->flatten()->first(), true];

            return;
        }

        $this->cancelar();
        [$this->mensaje, $this->error] = ['Ingreso registrado: '.$ingreso->items()->count().' producto(s), S/ '.number_format($ingreso->total, 2).' sin IGV. El stock ya está actualizado.', false];
    }

    public function render()
    {
        $empresa = $this->empresaElegida();
        $productos = $this->formulario
            ? Producto::where('empresa_id', $empresa?->id ?? 0)->where('activo', true)->where('tipo', '!=', 'servicio')
                ->with('presentaciones')->orderBy('descripcion')->get(['id', 'descripcion', 'codigo', 'marca', 'medida', 'unidad', 'stock', 'tipo'])
            : collect();

        return view('livewire.pos.almacen', [
            'empresas' => $this->empresas(),
            'empresaActual' => $empresa,
            'ingresos' => Ingreso::where('empresa_id', $empresa?->id ?? 0)->with(['proveedor', 'user', 'items.producto'])->latest('id')->paginate(20),
            'productos' => $productos->keyBy('id'),
            'avisoSsco' => IngresoService::avisoSsco(strlen((string) $this->proveedor['ruc']) === 11 ? $this->proveedor['ruc'] : null),
            'formato' => fn ($n) => StockService::formato($n),
        ]);
    }
}
