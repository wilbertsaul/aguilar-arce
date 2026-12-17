<?php

namespace App\Livewire\Cuenta;

use App\Livewire\Empresas\Concerns\ResuelveCuenta;
use App\Models\Empresa;
use App\Models\Invitacion;
use App\Services\EquipoService;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;
use RuntimeException;

/**
 * Personas de la cuenta. El dueño administra a todas; el administrador de una
 * empresa solo ve y maneja a las de sus empresas, sin saber de las demás.
 */
class Equipo extends Component
{
    use ResuelveCuenta;

    public string $email = '';

    /** operador | admin (de una empresa) | emisor | lectura (toda la cuenta) */
    public string $rol = 'operador';

    public string $empresaId = '';

    /** Miembro cuyo acceso se está editando, y lo elegido en el formulario. */
    public ?int $accesoDe = null;

    public string $accesoRol = '';

    /** @var array<int, string> empresa_id => admin | operador | '' */
    public array $accesoEmpresas = [];

    /** Usuario elegido para recibir la cuenta (traspaso), con confirmación aparte. */
    public ?int $traspasoA = null;

    public ?string $ok = null;

    public ?string $error = null;

    private function hacer(callable $accion, string $mensaje): void
    {
        $this->reset(['ok', 'error']);

        try {
            $accion();
            $this->ok = $mensaje;
        } catch (RuntimeException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function invitar(EquipoService $equipo): void
    {
        $porEmpresa = array_key_exists($this->rol, Empresa::ROLES);
        $empresa = $porEmpresa ? $this->accesibles()->find((int) $this->empresaId ?: $this->soloEmpresa()) : null;
        abort_unless($this->esDueno() || ($this->rol === 'operador' && $this->puede('equipo', $empresa)), 403);
        $this->reset(['ok', 'error']);

        // Las invitaciones envían correos: tope por cuenta.
        $clave = 'equipo-invitar:'.$this->cuenta()->id;
        if (RateLimiter::tooManyAttempts($clave, 10)) {
            $this->error = 'Enviaste muchas invitaciones seguidas. Espera unos minutos.';

            return;
        }
        RateLimiter::hit($clave, 600);

        $email = $this->email;
        $this->hacer(fn () => $equipo->invitar($this->cuenta(), auth()->user(), $email, $this->rol, $empresa),
            'Invitación enviada a '.mb_strtolower(trim($email)).'. Vence en '.Invitacion::DIAS_VIGENCIA.' días.');

        if ($this->error === null) {
            $this->reset(['email']);
        }
    }

    /** Con una sola empresa administrable no hace falta elegirla. */
    private function soloEmpresa(): ?int
    {
        $ids = $this->administrables()->pluck('id');

        return $ids->count() === 1 ? $ids->first() : null;
    }

    private function administrables()
    {
        return $this->accesibles()->whereIn('empresas.id', auth()->user()->idsConPermiso('equipo'))
            ->orderBy('razon_social')->get(['id', 'cuenta_id', 'razon_social', 'nombre_comercial']);
    }

    public function editarAcceso(int $userId): void
    {
        $this->exigirDueno();
        $m = $this->cuenta()->usuarios()->findOrFail($userId);
        $this->reset(['ok', 'error', 'traspasoA']);
        $this->accesoDe = $m->id;
        $this->accesoRol = $m->pivot->rol;
        $this->accesoEmpresas = $m->empresasAsignadas()->get()->mapWithKeys(fn ($e) => [$e->id => $e->pivot->rol])->all();
    }

    public function cerrarAcceso(): void
    {
        $this->reset(['accesoDe', 'accesoRol', 'accesoEmpresas']);
    }

    public function guardarAcceso(EquipoService $equipo): void
    {
        $this->exigirDueno();
        if (! $this->accesoDe) {
            return;
        }

        $this->hacer(fn () => $equipo->definirAcceso($this->cuenta(), auth()->user(), $this->accesoDe, $this->accesoRol, $this->accesoEmpresas), 'Acceso actualizado.');

        if ($this->error === null) {
            $this->cerrarAcceso();
        }
    }

    /** El administrador de una empresa quita a un operador de ella. */
    public function quitarOperador(int $empresaId, int $userId, EquipoService $equipo): void
    {
        $empresa = $this->empresaDeLaCuenta($empresaId);
        $this->hacer(fn () => $equipo->quitarOperador($empresa, auth()->user(), $userId), 'Se quitó al operador de la empresa.');
    }

    public function cancelar(int $id, EquipoService $equipo): void
    {
        $this->hacer(fn () => $equipo->cancelar($this->cuenta(), auth()->user(), $id), 'Invitación cancelada.');
    }

    public function cambiarRol(int $userId, string $rol, EquipoService $equipo): void
    {
        $this->hacer(fn () => $equipo->cambiarRol($this->cuenta(), auth()->user(), $userId, $rol), 'Rol actualizado.');
    }

    public function quitar(int $userId, EquipoService $equipo): void
    {
        $this->hacer(fn () => $equipo->quitar($this->cuenta(), auth()->user(), $userId), 'Se quitó al usuario de la cuenta.');
    }

    public function traspasar(EquipoService $equipo): void
    {
        if (! $this->traspasoA) {
            return;
        }

        $nuevo = $this->cuenta()->usuarios()->whereKey($this->traspasoA)->first();
        $this->hacer(fn () => $equipo->traspasar($this->cuenta(), auth()->user(), (int) $this->traspasoA),
            'La cuenta ahora es de '.($nuevo?->name ?? 'otro usuario').'. Tú quedas como emisor.');
        $this->traspasoA = null;
    }

    public function salir(EquipoService $equipo)
    {
        $this->reset(['ok', 'error']);

        try {
            $equipo->salir($this->cuenta(), auth()->user());
        } catch (RuntimeException $e) {
            $this->error = $e->getMessage();

            return null;
        }

        return $this->redirectRoute('cliente.panel');
    }

    public function render(EquipoService $equipo)
    {
        $cuenta = $this->cuenta();
        $administrables = $this->administrables();

        if (auth()->user()->limitadoPorEmpresa()) {
            abort_if($administrables->isEmpty(), 403);

            return view('livewire.cuenta.equipo-empresa', [
                'empresas' => $administrables->load(['usuarios' => fn ($q) => $q->orderBy('name')]),
                'invitaciones' => Invitacion::where('cuenta_id', $cuenta->id)->where('rol_empresa', 'operador')
                    ->whereIn('empresa_id', $administrables->pluck('id'))->pendientes()->latest()->get()->groupBy('empresa_id'),
                'libres' => $equipo->cupos($cuenta)['operador']['libres'],
            ]);
        }

        return view('livewire.cuenta.equipo', [
            'cuenta' => $cuenta,
            'miembros' => $cuenta->usuarios()->orderByRaw("case when cuenta_user.rol = 'dueno' then 0 else 1 end")->orderBy('name')->with('empresasAsignadas:id,razon_social,nombre_comercial')->get(),
            'empresas' => $cuenta->empresas()->orderBy('razon_social')->get(['id', 'razon_social', 'nombre_comercial']),
            'invitaciones' => Invitacion::where('cuenta_id', $cuenta->id)->with('empresa')->pendientes()->latest()->get(),
            'cupos' => $equipo->cupos($cuenta),
            'esDueno' => $this->esDueno(),
        ]);
    }
}
