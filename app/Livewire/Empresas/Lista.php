<?php

namespace App\Livewire\Empresas;

use App\Livewire\Empresas\Concerns\ResuelveCuenta;
use App\Models\Cuenta;
use App\Services\Facturacion\EmpresaService;
use Livewire\Attributes\Locked;
use Livewire\Component;
use RuntimeException;

/** Empresas de la cuenta y alta de una nueva (RUC → consulta → crear). */
class Lista extends Component
{
    use ResuelveCuenta;

    public string $ruc = '';

    public string $razon_social = '';

    public string $nombre_comercial = '';

    /** Datos del padrón devueltos por la consulta (domicilio, estado). El navegador no puede cambiarlos. */
    #[Locked]
    public array $padron = [];

    public bool $mostrarFormulario = false;

    public ?string $mensaje = null;

    public function mount(Cuenta $cuenta): void
    {
        abort_unless($cuenta->id === $this->cuenta()->id, 403);
    }

    public function abrir(): void
    {
        $this->exigirDueno();
        $this->reset(['ruc', 'razon_social', 'nombre_comercial', 'padron', 'mensaje']);
        $this->mostrarFormulario = true;
    }

    public function updatedRuc(): void
    {
        // Un RUC distinto invalida los datos consultados.
        $this->padron = [];
        $this->ruc = preg_replace('/\D/', '', $this->ruc) ?? '';
    }

    public function consultar(EmpresaService $servicio): void
    {
        $this->exigirDueno();
        $this->validate(['ruc' => ['required', 'digits:11']], ['ruc.digits' => 'El RUC tiene 11 dígitos.']);

        $r = $servicio->consultarRuc($this->cuenta(), $this->ruc);
        $this->mensaje = $r['mensaje'] ?? null;

        if ($r['ok']) {
            $this->razon_social = (string) $r['nombre'];
            $this->padron = array_intersect_key((array) ($r['datos'] ?? []), array_flip([
                'direccion', 'ubigeo', 'departamento', 'provincia', 'distrito', 'estado', 'condicion',
            ]));
        }
    }

    public function crear(EmpresaService $servicio)
    {
        $this->exigirDueno();
        $this->validate([
            'ruc' => ['required', 'digits:11'],
            'razon_social' => ['required', 'string', 'max:200'],
            'nombre_comercial' => ['nullable', 'string', 'max:150'],
        ]);

        if (! EmpresaService::rucValido($this->ruc)) {
            $this->addError('ruc', 'El RUC no es válido.');

            return null;
        }

        try {
            $empresa = $servicio->crear($this->cuenta(), [
                'ruc' => $this->ruc,
                'razon_social' => $this->razon_social,
                'nombre_comercial' => $this->nombre_comercial ?: null,
                'direccion' => $this->padron['direccion'] ?? null,
                'ubigeo' => preg_match('/^\d{6}$/', (string) ($this->padron['ubigeo'] ?? '')) ? $this->padron['ubigeo'] : null,
                'departamento' => $this->padron['departamento'] ?? null,
                'provincia' => $this->padron['provincia'] ?? null,
                'distrito' => $this->padron['distrito'] ?? null,
                'sunat_estado' => $this->padron['estado'] ?? null,
                'sunat_condicion' => $this->padron['condicion'] ?? null,
            ]);
        } catch (RuntimeException $e) {
            $this->mensaje = $e->getMessage();

            return null;
        }

        return $this->redirectRoute('app.empresas.configurar', ['empresa' => $empresa->id]);
    }

    public function render(EmpresaService $servicio)
    {
        $cuenta = $this->cuenta();

        return view('livewire.empresas.lista', [
            'empresas' => $cuenta->empresas()->orderBy('razon_social')->get(),
            'bloqueo' => $servicio->motivoNoPuedeCrear($cuenta),
            'esDueno' => $this->esDueno(),
        ]);
    }
}
