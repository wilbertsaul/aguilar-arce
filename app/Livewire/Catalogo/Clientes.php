<?php

namespace App\Livewire\Catalogo;

use App\Livewire\Catalogo\Concerns\EligeEmpresa;
use App\Models\Cliente;
use App\Services\Facturacion\ConsultaDocumento;
use App\Services\Facturacion\EmpresaService;
use App\Services\WhatsApp\Telefono;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Clientes de cada empresa: los que se guardan al emitir y los que se agregan aquí. */
class Clientes extends Component
{
    use EligeEmpresa;
    use WithPagination;

    #[Url]
    public ?int $empresa = null;

    #[Url]
    public string $buscar = '';

    /** null = formulario cerrado; 0 = nuevo; >0 = editando ese id. */
    public ?int $editando = null;

    public array $form = [];

    public ?string $mensaje = null;

    protected function permisoEditar(): string
    {
        return 'clientes';
    }

    public function updating($campo): void
    {
        if (in_array($campo, ['empresa', 'buscar'], true)) {
            $this->resetPage();
            $this->cerrar();
        }
    }

    public function nuevo(): void
    {
        $this->exigirEditor();
        $this->resetValidation();
        $this->editando = 0;
        $this->form = ['tipo_doc' => '6', 'num_doc' => '', 'nombre' => '', 'direccion' => '', 'email' => '', 'telefono' => ''];
    }

    public function editar(int $id): void
    {
        $this->exigirEditor();
        $c = $this->consulta()->findOrFail($id);
        $this->resetValidation();
        $this->editando = $c->id;
        $this->form = ['tipo_doc' => $c->tipo_doc, 'num_doc' => $c->num_doc, 'nombre' => $c->nombre,
            'direccion' => (string) $c->direccion, 'email' => (string) $c->email, 'telefono' => (string) $c->telefono];
    }

    public function cerrar(): void
    {
        $this->editando = null;
        $this->form = [];
        $this->resetValidation();
    }

    /** Autocompleta nombre y dirección con la consulta DNI/RUC (usa el cupo de consultas, con caché). */
    public function buscarDocumento(ConsultaDocumento $consulta): void
    {
        $this->exigirEditor();
        $this->resetErrorBag('form.num_doc');
        $num = preg_replace('/\D/', '', (string) ($this->form['num_doc'] ?? '')) ?? '';
        $r = $consulta->consultar($this->cuenta(), $num);

        if (! $r['ok']) {
            $this->addError('form.num_doc', $r['mensaje']);

            return;
        }

        $this->form['tipo_doc'] = strlen($num) === 11 ? '6' : '1';
        $this->form['num_doc'] = $num;
        $this->form['nombre'] = (string) $r['nombre'];
        $this->form['direccion'] = (string) ($r['datos']['direccion'] ?? $this->form['direccion']);
    }

    public function guardar(): void
    {
        $this->exigirEditor();
        $empresa = $this->empresaElegida();
        abort_unless($empresa && $this->editando !== null, 404);

        $this->form = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $this->form);
        $this->form['num_doc'] = mb_strtoupper((string) ($this->form['num_doc'] ?? ''));

        $datos = $this->validate([
            'form.tipo_doc' => ['required', Rule::in(['1', '4', '6', '7'])],
            'form.num_doc' => ['required', 'string', 'max:15', function ($a, $v, $fallar) {
                $ok = match ($this->form['tipo_doc'] ?? '') {
                    '1' => preg_match('/^\d{8}$/', $v) === 1,
                    '6' => EmpresaService::rucValido($v),
                    default => preg_match('/^[A-Z0-9]{4,15}$/', $v) === 1,
                };
                $ok || $fallar('El número de documento no es válido.');
            }, Rule::unique('clientes', 'num_doc')->where('empresa_id', $empresa->id)
                ->where('tipo_doc', $this->form['tipo_doc'] ?? '')->ignore($this->editando ?: null)],
            'form.nombre' => ['required', 'string', 'max:250'],
            'form.direccion' => ['nullable', 'string', 'max:250'],
            'form.email' => ['nullable', 'email', 'max:150'],
            'form.telefono' => ['nullable', 'string', 'max:20'],
        ], [
            'form.num_doc.unique' => 'Ya tienes un cliente con ese documento.',
        ], ['form.nombre' => 'nombre o razón social', 'form.num_doc' => 'número de documento'])['form'];

        if (filled($datos['telefono'])) {
            $datos['telefono'] = Telefono::normalizar($datos['telefono']);
            if ($datos['telefono'] === null) {
                $this->addError('form.telefono', 'El celular no es válido.');

                return;
            }
        }

        $datos['nombre'] = mb_strtoupper($datos['nombre']);
        $datos = array_map(fn ($v) => $v === '' ? null : $v, $datos);

        $this->editando
            ? $this->consulta()->findOrFail($this->editando)->update($datos)
            : $empresa->clientes()->create($datos);

        $this->mensaje = 'Cliente '.$datos['nombre'].' guardado.';
        $this->cerrar();
    }

    /** Los comprobantes conservan los datos del cliente tal como se emitieron. */
    public function eliminar(int $id): void
    {
        $this->exigirEditor();
        $c = $this->consulta()->findOrFail($id);
        $c->delete();
        $this->mensaje = 'Se eliminó el cliente '.$c->nombre.'. Sus comprobantes no cambian.';
        $this->cerrar();
    }

    private function consulta()
    {
        return Cliente::query()->where('empresa_id', $this->empresaElegida()?->id ?? 0);
    }

    public function render()
    {
        $b = trim($this->buscar);

        return view('livewire.catalogo.clientes', [
            'empresas' => $this->empresas(),
            'clientes' => $this->consulta()
                ->when($b !== '', fn ($q) => $q->where(fn ($q) => $q->where('num_doc', 'like', $b.'%')->orWhere('nombre', 'like', '%'.$b.'%')))
                ->withCount('comprobantes')
                ->orderBy('nombre')->paginate(25),
            'puedeEditar' => $this->puedeEditar(),
        ]);
    }
}
