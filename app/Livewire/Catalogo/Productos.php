<?php

namespace App\Livewire\Catalogo;

use App\Livewire\Catalogo\Concerns\EligeEmpresa;
use App\Models\ComprobanteItem;
use App\Models\Producto;
use App\Models\ProductoPresentacion;
use App\Models\StockMovimiento;
use App\Models\VentaItem;
use App\Services\Pos\StockService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Catálogo de productos y servicios de cada empresa. */
class Productos extends Component
{
    use EligeEmpresa;
    use WithPagination;

    /** Tope por empresa: el formulario de emisión los ofrece en una lista. */
    public const MAX = 2000;

    #[Url]
    public ?int $empresa = null;

    #[Url]
    public string $buscar = '';

    #[Url]
    public bool $inactivos = false;

    /** null = formulario cerrado; 0 = nuevo; >0 = editando ese id. */
    public ?int $editando = null;

    public array $form = [];

    public ?string $mensaje = null;

    /** Producto cuyo stock se está ajustando. */
    public ?int $ajustando = null;

    public array $ajuste = [];

    protected function permisoEditar(): string
    {
        return 'productos';
    }

    public function updating($campo): void
    {
        if (in_array($campo, ['empresa', 'buscar', 'inactivos'], true)) {
            $this->resetPage();
            $this->cerrar();
        }
    }

    public function nuevo(): void
    {
        $this->exigirEditor();
        $this->resetValidation();
        $this->editando = 0;
        $this->form = ['codigo' => '', 'descripcion' => '', 'unidad' => 'NIU', 'moneda' => 'PEN', 'precio' => '',
            'afectacion' => $this->empresaElegida()?->afectacion_defecto ?: '10',
            'codigo_barras' => '', 'costo' => '', 'controla_stock' => false, 'stock_inicial' => '', 'stock_minimo' => '', 'boton_rapido' => false,
            'marca' => '', 'modelo' => '', 'medida' => '', 'ubicacion' => '', 'presentaciones' => [], 'mayor' => []];
    }

    public function editar(int $id): void
    {
        $this->exigirEditor();
        $p = $this->consulta()->findOrFail($id);
        $this->resetValidation();
        $this->editando = $p->id;
        $this->form = ['codigo' => (string) $p->codigo, 'descripcion' => $p->descripcion, 'unidad' => $p->unidad,
            'moneda' => $p->moneda, 'precio' => (string) round($p->precio, 4), 'afectacion' => $p->afectacion,
            'codigo_barras' => (string) $p->codigo_barras, 'costo' => $p->costo > 0 ? (string) round($p->costo, 4) : '',
            'controla_stock' => $p->controla_stock, 'stock_minimo' => $p->stock_minimo > 0 ? StockService::formato($p->stock_minimo) : '',
            'boton_rapido' => $p->boton_rapido,
            'marca' => (string) $p->marca, 'modelo' => (string) $p->modelo, 'medida' => (string) $p->medida, 'ubicacion' => (string) $p->ubicacion,
            'presentaciones' => $p->presentaciones()->get()->map(fn ($r) => ['id' => $r->id, 'nombre' => $r->nombre, 'unidad' => $r->unidad,
                'factor' => StockService::formato($r->factor), 'codigo_barras' => (string) $r->codigo_barras, 'precio' => (string) round($r->precio, 4), 'activa' => $r->activa])->all(),
            'mayor' => $p->preciosMayor()->get()->map(fn ($r) => ['desde' => StockService::formato($r->desde), 'precio' => (string) round($r->precio, 4)])->all()];
    }

    public function agregarPresentacion(): void
    {
        if (count($this->form['presentaciones'] ?? []) < 10) {
            $this->form['presentaciones'][] = ['id' => null, 'nombre' => '', 'unidad' => 'BX', 'factor' => '', 'codigo_barras' => '', 'precio' => '', 'activa' => true];
        }
    }

    public function agregarMayor(): void
    {
        if (count($this->form['mayor'] ?? []) < 5) {
            $this->form['mayor'][] = ['desde' => '', 'precio' => ''];
        }
    }

    public function quitarFila(string $lista, int $i): void
    {
        abort_unless(in_array($lista, ['presentaciones', 'mayor'], true), 404);
        unset($this->form[$lista][$i]);
        $this->form[$lista] = array_values($this->form[$lista]);
    }

    public function cerrar(): void
    {
        $this->editando = null;
        $this->form = [];
        $this->resetValidation();
    }

    public function guardar(): void
    {
        $this->exigirEditor();
        $empresa = $this->empresaElegida();
        abort_unless($empresa && $this->editando !== null, 404);

        $this->form = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $this->form);
        $this->form['presentaciones'] = array_values($this->form['presentaciones'] ?? []);
        $this->form['mayor'] = array_values($this->form['mayor'] ?? []);
        $this->form['codigo'] = mb_strtoupper((string) ($this->form['codigo'] ?? ''));

        $datos = $this->validate([
            'form.codigo' => ['nullable', 'string', 'max:30', 'regex:/^[A-Z0-9._\-]+$/',
                Rule::unique('productos', 'codigo')->where('empresa_id', $empresa->id)->ignore($this->editando ?: null)],
            'form.descripcion' => ['required', 'string', 'max:500'],
            'form.unidad' => ['required', Rule::in(array_keys(ComprobanteItem::UNIDADES))],
            'form.moneda' => ['required', Rule::in(['PEN', 'USD'])],
            'form.precio' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'form.afectacion' => ['required', Rule::in(array_keys(ComprobanteItem::AFECTACIONES))],
            'form.codigo_barras' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-]+$/',
                Rule::unique('productos', 'codigo_barras')->where('empresa_id', $empresa->id)->ignore($this->editando ?: null)],
            'form.costo' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'form.controla_stock' => ['boolean'],
            'form.stock_inicial' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'form.stock_minimo' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'form.boton_rapido' => ['boolean'],
            'form.marca' => ['nullable', 'string', 'max:60'],
            'form.modelo' => ['nullable', 'string', 'max:60'],
            'form.medida' => ['nullable', 'string', 'max:40'],
            'form.ubicacion' => ['nullable', 'string', 'max:40'],
            'form.presentaciones' => ['array', 'max:10'],
            'form.presentaciones.*.id' => ['nullable', 'integer'],
            'form.presentaciones.*.nombre' => ['required', 'string', 'max:40', 'distinct:ignore_case'],
            'form.presentaciones.*.unidad' => ['required', Rule::in(array_keys(ComprobanteItem::UNIDADES))],
            'form.presentaciones.*.factor' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'form.presentaciones.*.codigo_barras' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-]+$/', 'distinct'],
            'form.presentaciones.*.precio' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'form.presentaciones.*.activa' => ['boolean'],
            'form.mayor' => ['array', 'max:5'],
            'form.mayor.*.desde' => ['required', 'numeric', 'gt:1', 'max:99999999', 'distinct'],
            'form.mayor.*.precio' => ['required', 'numeric', 'gt:0', 'max:99999999'],
        ], [
            'form.presentaciones.*.nombre.distinct' => 'Dos presentaciones tienen el mismo nombre.',
            'form.presentaciones.*.codigo_barras.distinct' => 'Dos presentaciones tienen el mismo código de barras.',
            'form.mayor.*.desde.distinct' => 'Dos precios por mayor empiezan en la misma cantidad.',
            'form.mayor.*.desde.gt' => 'El precio por mayor aplica desde más de 1 unidad.',
            'form.codigo_barras.unique' => 'Ya tienes un producto con ese código de barras.',
            'form.codigo_barras.regex' => 'El código de barras admite letras, números y guion.',
            'form.codigo.unique' => 'Ya tienes un producto con ese código.',
            'form.codigo.regex' => 'El código admite letras, números, punto, guion y guion bajo.',
        ], ['form.descripcion' => 'descripción', 'form.precio' => 'precio'])['form'];

        $datos['codigo'] = $datos['codigo'] === '' ? null : $datos['codigo'];
        $datos['codigo_barras'] = filled($datos['codigo_barras'] ?? null) ? $datos['codigo_barras'] : null;
        $datos['controla_stock'] = (bool) ($datos['controla_stock'] ?? false);
        $datos['boton_rapido'] = (bool) ($datos['boton_rapido'] ?? false);
        $datos['stock_minimo'] = (float) ($datos['stock_minimo'] ?: 0);
        $costo = filled($datos['costo'] ?? null) ? (float) $datos['costo'] : null;
        $inicial = (float) ($datos['stock_inicial'] ?? 0);
        $presentaciones = $datos['presentaciones'] ?? [];
        $mayor = $datos['mayor'] ?? [];
        foreach (['marca', 'modelo', 'medida', 'ubicacion'] as $c) {
            $datos[$c] = filled($datos[$c] ?? null) ? $datos[$c] : null;
        }
        unset($datos['stock_inicial'], $datos['costo'], $datos['presentaciones'], $datos['mayor']);

        if (! $this->codigosLibres($empresa, $datos['codigo_barras'], $presentaciones)) {
            return;
        }

        if ($this->editando) {
            $p = $this->consulta()->findOrFail($this->editando);
            // El costo de un producto con stock lo mueve el promedio de las compras; aquí solo se fija si no hay stock.
            $p->update($datos + ($costo !== null && $p->stock <= 0 ? ['costo' => $costo] : []));
        } else {
            if ($empresa->productos()->count() >= self::MAX) {
                $this->addError('form.descripcion', 'Llegaste al máximo de '.self::MAX.' productos. Desactiva o reutiliza alguno.');

                return;
            }
            $p = $empresa->productos()->create($datos + ['costo' => $costo ?? 0]);
            if ($p->controla_stock && $inicial > 0) {
                app(StockService::class)->mover($p, 'inicial', $inicial, 'producto:'.$p->id, auth()->user(), 'Stock inicial', $costo);
            }
        }

        $this->guardarVariantes($p, $presentaciones, $mayor);

        $this->mensaje = 'Producto guardado.';
        $this->cerrar();
    }

    /** Un código de barras identifica una sola cosa en la empresa: producto o presentación. */
    private function codigosLibres($empresa, ?string $propio, array $presentaciones): bool
    {
        $ids = array_filter(array_map(fn ($r) => (int) ($r['id'] ?? 0), $presentaciones));
        if ($propio && ProductoPresentacion::where('empresa_id', $empresa->id)->where('codigo_barras', $propio)->exists()) {
            $this->addError('form.codigo_barras', 'Ese código de barras ya es de una presentación.');

            return false;
        }
        foreach ($presentaciones as $i => $r) {
            $cb = filled($r['codigo_barras'] ?? null) ? $r['codigo_barras'] : null;
            if (! $cb) {
                continue;
            }
            $usado = $cb === $propio
                || Producto::where('empresa_id', $empresa->id)->where('codigo_barras', $cb)->exists()
                || ProductoPresentacion::where('empresa_id', $empresa->id)->where('codigo_barras', $cb)->whereNotIn('id', $ids)->exists();
            if ($usado) {
                $this->addError("form.presentaciones.{$i}.codigo_barras", 'Ese código de barras ya está en uso.');

                return false;
            }
        }

        return true;
    }

    private function guardarVariantes(Producto $p, array $presentaciones, array $mayor): void
    {
        DB::transaction(function () use ($p, $presentaciones, $mayor) {
            $quedan = [];
            foreach ($presentaciones as $r) {
                $datos = ['empresa_id' => $p->empresa_id, 'nombre' => $r['nombre'], 'unidad' => $r['unidad'], 'factor' => (float) $r['factor'],
                    'codigo_barras' => filled($r['codigo_barras'] ?? null) ? $r['codigo_barras'] : null, 'precio' => (float) $r['precio'],
                    'activa' => (bool) ($r['activa'] ?? true)];
                $existente = filled($r['id'] ?? null) ? $p->presentaciones()->find((int) $r['id']) : null;
                $existente ? $existente->update($datos) : $existente = $p->presentaciones()->create($datos);
                $quedan[] = $existente->id;
            }
            // Las que se quitaron: si ya se vendieron, solo se desactivan.
            foreach ($p->presentaciones()->whereNotIn('id', $quedan)->get() as $r) {
                VentaItem::where('presentacion_id', $r->id)->exists() ? $r->update(['activa' => false]) : $r->delete();
            }

            $p->preciosMayor()->delete();
            foreach ($mayor as $m) {
                $p->preciosMayor()->create(['desde' => (float) $m['desde'], 'precio' => (float) $m['precio']]);
            }
        });
    }

    /** Desactivar en vez de borrar: deja de ofrecerse al emitir pero se puede recuperar. */
    public function alternar(int $id): void
    {
        $this->exigirEditor();
        $p = $this->consulta()->findOrFail($id);
        $p->update(['activo' => ! $p->activo]);
        $this->mensaje = $p->activo ? 'Producto activado.' : 'Producto desactivado: ya no aparece al emitir.';
    }

    /** Ajuste de inventario: lleva el stock a lo contado y deja el movimiento en el kardex. */
    public function ajustar(int $id): void
    {
        $this->exigirEditor();
        $p = $this->consulta()->where('controla_stock', true)->findOrFail($id);
        $this->resetValidation();
        $datos = $this->validate([
            'ajuste.contado' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'ajuste.motivo' => ['required', 'string', 'max:150'],
        ], [], ['ajuste.contado' => 'stock contado', 'ajuste.motivo' => 'motivo'])['ajuste'];

        app(StockService::class)->ajustarA($p, (float) $datos['contado'], auth()->user(), $datos['motivo']);
        $this->ajuste = [];
        $this->ajustando = null;
        $this->mensaje = 'Stock de '.$p->descripcion.' ajustado.';
    }

    public function eliminar(int $id): void
    {
        $this->exigirEditor();
        $p = $this->consulta()->findOrFail($id);
        // Lo que ya se vendió o tiene kardex no se borra: se desactiva.
        if (VentaItem::where('producto_id', $p->id)->exists() || StockMovimiento::where('producto_id', $p->id)->exists()) {
            $p->update(['activo' => false]);
            $this->mensaje = 'El producto tiene ventas o movimientos de stock: se desactivó en lugar de borrarlo.';
            $this->cerrar();

            return;
        }
        $p->delete();
        $this->mensaje = 'Producto eliminado. Los comprobantes emitidos no cambian.';
        $this->cerrar();
    }

    private function consulta()
    {
        return Producto::query()->where('empresa_id', $this->empresaElegida()?->id ?? 0);
    }

    public function render()
    {
        $b = trim($this->buscar);

        return view('livewire.catalogo.productos', [
            'empresas' => $this->empresas(),
            'productos' => $this->consulta()
                ->where('activo', ! $this->inactivos)
                ->when($b !== '', fn ($q) => $q->where(fn ($q) => $q->where('codigo', 'like', $b.'%')->orWhere('descripcion', 'like', '%'.$b.'%')
                    ->orWhere('codigo_barras', $b)->orWhere('marca', 'like', '%'.$b.'%')->orWhere('modelo', 'like', '%'.$b.'%')
                    ->orWhere('medida', 'like', '%'.$b.'%')->orWhere('ubicacion', 'like', $b.'%')))
                ->orderBy('descripcion')->paginate(25),
            'puedeEditar' => $this->puedeEditar(),
            'conPos' => (bool) $this->empresaElegida()?->tienePos(),
        ]);
    }
}
