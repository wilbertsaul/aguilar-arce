<?php

namespace App\Livewire\Cuenta;

use App\Livewire\Empresas\Concerns\ResuelveCuenta;
use App\Models\Invitacion;
use App\Services\EquipoService;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;
use RuntimeException;

/** Usuarios de la cuenta: invitar, cambiar rol, quitar, traspasar y salir. */
class Equipo extends Component
{
    use ResuelveCuenta;

    public string $email = '';

    public string $rol = 'emisor';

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
        $this->exigirDueno();
        $this->reset(['ok', 'error']);

        // Las invitaciones envían correos: tope por cuenta.
        $clave = 'equipo-invitar:'.$this->cuenta()->id;
        if (RateLimiter::tooManyAttempts($clave, 10)) {
            $this->error = 'Enviaste muchas invitaciones seguidas. Espera unos minutos.';

            return;
        }
        RateLimiter::hit($clave, 600);

        $email = $this->email;
        $this->hacer(fn () => $equipo->invitar($this->cuenta(), auth()->user(), $email, $this->rol),
            'Invitación enviada a '.mb_strtolower(trim($email)).'. Vence en '.Invitacion::DIAS_VIGENCIA.' días.');

        if ($this->error === null) {
            $this->reset(['email']);
        }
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

        return view('livewire.cuenta.equipo', [
            'cuenta' => $cuenta,
            'miembros' => $cuenta->usuarios()->orderByRaw("case when cuenta_user.rol = 'dueno' then 0 else 1 end")->orderBy('name')->get(),
            'invitaciones' => Invitacion::where('cuenta_id', $cuenta->id)->pendientes()->latest()->get(),
            'cupo' => $equipo->cupo($cuenta),
            'esDueno' => $this->esDueno(),
        ]);
    }
}
