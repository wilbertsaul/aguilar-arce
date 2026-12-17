<?php

namespace App\Livewire\Catalogo;

use App\Livewire\Catalogo\Concerns\EligeEmpresa;
use App\Models\ComprobanteItem;
use App\Models\Producto;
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
            'afectacion' => $this->empresaElegida()?->afectacion_defecto ?: '10'];
    }

    public function editar(int $id): void
    {
        $this->exigirEditor();
        $p = $this->consulta()->findOrFail($id);
        $this->resetValidation();
        $this->editando = $p->id;
        $this->form = ['codigo' => (string) $p->codigo, 'descripcion' => $p->descripcion, 'unidad' => $p->unidad,
            'moneda' => $p->moneda, 'precio' => (string) round($p->precio, 4), 'afectacion' => $p->afectacion];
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
        $this->form['codigo'] = mb_strtoupper((string) ($this->form['codigo'] ?? ''));

        $datos = $this->validate([
            'form.codigo' => ['nullable', 'string', 'max:30', 'regex:/^[A-Z0-9._\-]+$/',
                Rule::unique('productos', 'codigo')->where('empresa_id', $empresa->id)->ignore($this->editando ?: null)],
            'form.descripcion' => ['required', 'string', 'max:500'],
            'form.unidad' => ['required', Rule::in(array_keys(ComprobanteItem::UNIDADES))],
            'form.moneda' => ['required', Rule::in(['PEN', 'USD'])],
            'form.precio' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'form.afectacion' => ['required', Rule::in(array_keys(ComprobanteItem::AFECTACIONES))],
        ], [
            'form.codigo.unique' => 'Ya tienes un producto con ese código.',
            'form.codigo.regex' => 'El código admite letras, números, punto, guion y guion bajo.',
        ], ['form.descripcion' => 'descripción', 'form.precio' => 'precio'])['form'];

        $datos['codigo'] = $datos['codigo'] === '' ? null : $datos['codigo'];

        if ($this->editando) {
            $this->consulta()->findOrFail($this->editando)->update($datos);
        } else {
            if ($empresa->productos()->count() >= self::MAX) {
                $this->addError('form.descripcion', 'Llegaste al máximo de '.self::MAX.' productos. Desactiva o reutiliza alguno.');

                return;
            }
            $empresa->productos()->create($datos);
        }

        $this->mensaje = 'Producto guardado.';
        $this->cerrar();
    }

    /** Desactivar en vez de borrar: deja de ofrecerse al emitir pero se puede recuperar. */
    public function alternar(int $id): void
    {
        $this->exigirEditor();
        $p = $this->consulta()->findOrFail($id);
        $p->update(['activo' => ! $p->activo]);
        $this->mensaje = $p->activo ? 'Producto activado.' : 'Producto desactivado: ya no aparece al emitir.';
    }

    public function eliminar(int $id): void
    {
        $this->exigirEditor();
        $this->consulta()->findOrFail($id)->delete();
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
                ->when($b !== '', fn ($q) => $q->where(fn ($q) => $q->where('codigo', 'like', $b.'%')->orWhere('descripcion', 'like', '%'.$b.'%')))
                ->orderBy('descripcion')->paginate(25),
            'puedeEditar' => $this->puedeEditar(),
        ]);
    }
}
