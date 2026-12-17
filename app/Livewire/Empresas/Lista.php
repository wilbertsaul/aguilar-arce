<?php

namespace App\Livewire\Empresas;

use App\Livewire\Empresas\Concerns\ResuelveCuenta;
use App\Models\ComprobanteItem;
use App\Models\Cuenta;
use App\Models\Empresa;
use App\Services\EquipoService;
use App\Services\Facturacion\EmpresaService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use RuntimeException;
use Throwable;

/** Empresas de la cuenta y alta de una nueva (RUC → consulta → crear). */
class Lista extends Component
{
    use ResuelveCuenta;

    public string $ruc = '';

    public string $razon_social = '';

    public string $nombre_comercial = '';

    /** Sin valor inicial a propósito: son decisiones que el dueño debe tomar. */
    public string $pos_tipo = '';

    public string $afectacion = '';

    /** Quién administrará la empresa: yo | equipo | invitar. */
    public string $administrador = 'yo';

    public string $admin_usuario = '';

    public string $admin_email = '';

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
        $this->reset(['ruc', 'razon_social', 'nombre_comercial', 'padron', 'mensaje', 'pos_tipo', 'afectacion',
            'administrador', 'admin_usuario', 'admin_email']);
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

    /** Personas con acceso por empresa, a las que se puede dar también la nueva. */
    private function candidatos()
    {
        return $this->cuenta()->usuarios()->wherePivot('rol', 'empresa')->orderBy('name')->get();
    }

    public function crear(EmpresaService $servicio, EquipoService $equipo)
    {
        $this->exigirDueno();
        $cuenta = $this->cuenta();
        $this->validate([
            'ruc' => ['required', 'digits:11'],
            'razon_social' => ['required', 'string', 'max:200'],
            'nombre_comercial' => ['nullable', 'string', 'max:150'],
            'pos_tipo' => ['required', Rule::in(array_keys(Empresa::POS)), function ($a, $v, $fallar) use ($servicio, $cuenta) {
                if ($motivo = $servicio->motivoNoPos($cuenta, (string) $v)) {
                    $fallar($motivo);
                }
            }],
            'afectacion' => ['required', Rule::in(array_keys(ComprobanteItem::AFECTACIONES))],
            'administrador' => ['required', Rule::in(['yo', 'equipo', 'invitar'])],
            'admin_usuario' => ['exclude_unless:administrador,equipo', 'required', Rule::in($this->candidatos()->pluck('id')->map(fn ($id) => (string) $id))],
            'admin_email' => ['exclude_unless:administrador,invitar', 'required', 'email', 'max:150'],
        ], [
            'pos_tipo.required' => 'Elige qué punto de venta usará la empresa, o «Ninguno».',
            'afectacion.required' => 'Elige si la empresa vende con IGV, exonerado o inafecto.',
            'admin_usuario.required' => 'Elige a la persona.',
            'admin_email.required' => 'Escribe el correo de quien la administrará.',
        ]);

        if (! EmpresaService::rucValido($this->ruc)) {
            $this->addError('ruc', 'El RUC no es válido.');

            return null;
        }

        try {
            // Se comprueba antes de crear, para no dejar la empresa a medias.
            if ($this->administrador === 'invitar' && ($motivo = $equipo->motivoSinLugar($cuenta, 'admin'))) {
                $this->addError('admin_email', $motivo);

                return null;
            }

            $empresa = $servicio->crear($cuenta, [
                'pos_tipo' => $this->pos_tipo,
                'afectacion_defecto' => $this->afectacion,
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

        try {
            if ($this->administrador === 'invitar') {
                $equipo->invitar($cuenta, auth()->user(), $this->admin_email, 'admin', $empresa);
                session()->flash('ok', 'Empresa creada. Se envió la invitación a '.mb_strtolower(trim($this->admin_email)).'.');
            } elseif ($this->administrador === 'equipo') {
                $persona = $cuenta->usuarios()->findOrFail((int) $this->admin_usuario);
                $accesos = $persona->empresasAsignadas()->get()->mapWithKeys(fn ($e) => [$e->id => $e->pivot->rol])->all();
                $equipo->definirAcceso($cuenta, auth()->user(), $persona->id, 'empresa', [$empresa->id => 'admin'] + $accesos);
                session()->flash('ok', 'Empresa creada. '.$persona->name.' ya puede administrarla.');
            }
        } catch (Throwable $e) {
            // La empresa ya existe: el acceso se puede dar después desde Equipo.
            $e instanceof RuntimeException || report($e);
            session()->flash('error', 'La empresa se creó, pero no se pudo dar el acceso: '
                .($e instanceof RuntimeException ? $e->getMessage() : 'no se envió el correo.').' Hazlo desde Equipo.');
        }

        return $this->redirectRoute('app.empresas.configurar', ['empresa' => $empresa->id]);
    }

    public function render(EmpresaService $servicio)
    {
        $cuenta = $this->cuenta();
        $esDueno = $this->esDueno();

        return view('livewire.empresas.lista', [
            'empresas' => $this->accesibles()->whereIn('empresas.id', auth()->user()->idsConPermiso('ver_config'))->orderBy('razon_social')->get(),
            'bloqueo' => $esDueno ? $servicio->motivoNoPuedeCrear($cuenta) : null,
            'esDueno' => $esDueno,
            'candidatos' => $this->mostrarFormulario && $esDueno ? $this->candidatos() : collect(),
            'motivoPos' => $this->mostrarFormulario ? $servicio->motivoNoPos($cuenta, 'market') : null,
        ]);
    }
}
