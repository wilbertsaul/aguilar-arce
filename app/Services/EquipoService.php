<?php

namespace App\Services;

use App\Models\Cuenta;
use App\Models\Invitacion;
use App\Models\User;
use App\Notifications\InvitacionEquipo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Usuarios de una cuenta: invitar, aceptar, cambiar rol, quitar y traspasar.
 * Un usuario pertenece a una sola cuenta; el dueño es único y no se quita.
 */
class EquipoService
{
    /** Roles que se pueden asignar a quien no es dueño. */
    public const ROLES_ASIGNABLES = ['emisor', 'lectura'];

    /** @return array{max: int, usados: int, libres: int} usuarios + invitaciones pendientes */
    public function cupo(Cuenta $cuenta, ?int $excepto = null): array
    {
        $max = (int) ($cuenta->suscripcionVigente()?->plan?->max_usuarios ?? 0);
        $usados = $cuenta->usuarios()->count()
            + Invitacion::where('cuenta_id', $cuenta->id)->pendientes()->when($excepto, fn ($q) => $q->whereKeyNot($excepto))->count();

        return ['max' => $max, 'usados' => $usados, 'libres' => max(0, $max - $usados)];
    }

    public function invitar(Cuenta $cuenta, User $dueno, string $email, string $rol): Invitacion
    {
        $this->exigirDueno($cuenta, $dueno);
        $email = mb_strtolower(trim($email));

        if (! in_array($rol, self::ROLES_ASIGNABLES, true)) {
            throw new RuntimeException('Elige un rol válido.');
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
            throw new RuntimeException('Escribe un correo válido.');
        }

        return DB::transaction(function () use ($cuenta, $dueno, $email, $rol) {
            Cuenta::whereKey($cuenta->id)->lockForUpdate()->first();

            $existente = User::where('email', $email)->first();
            if ($existente && $cuenta->usuarios()->whereKey($existente->id)->exists()) {
                throw new RuntimeException('Esa persona ya es parte de tu equipo.');
            }
            if ($existente && ($existente->cuenta() || ! $existente->puedeUsarPortal())) {
                throw new RuntimeException('Ese correo ya usa otra cuenta de BYT SOLUTION. Pídele que use otro correo.');
            }

            // Reinvitar reemplaza la invitación anterior (y su enlace).
            Invitacion::where('cuenta_id', $cuenta->id)->where('email', $email)->whereNull('aceptada_at')->delete();

            $cupo = $this->cupo($cuenta);
            if ($cupo['libres'] < 1) {
                throw new RuntimeException($cupo['max'] === 0
                    ? 'Necesitas un plan vigente para sumar usuarios.'
                    : "Tu plan permite {$cupo['max']} ".($cupo['max'] === 1 ? 'usuario' : 'usuarios').'. Cambia de plan para sumar más.');
            }

            $token = Str::random(48);
            $invitacion = Invitacion::create([
                'cuenta_id' => $cuenta->id, 'email' => $email, 'rol' => $rol, 'token_hash' => Invitacion::hash($token),
                'invitado_por' => $dueno->id, 'expira_at' => now()->addDays(Invitacion::DIAS_VIGENCIA),
            ]);

            Notification::route('mail', $email)->notify(new InvitacionEquipo($invitacion, $cuenta, $dueno->name, $token));

            return $invitacion;
        });
    }

    public function cancelar(Cuenta $cuenta, User $dueno, int $invitacionId): void
    {
        $this->exigirDueno($cuenta, $dueno);
        Invitacion::where('cuenta_id', $cuenta->id)->whereNull('aceptada_at')->whereKey($invitacionId)->delete();
    }

    /** Motivo por el que este usuario no puede aceptar, o null si puede. */
    public function motivoNoAcepta(Invitacion $inv, ?User $user): ?string
    {
        return match (true) {
            ! $inv->vigente() => $inv->aceptada_at ? 'Esta invitación ya fue aceptada.' : 'La invitación venció. Pide que te inviten de nuevo.',
            $user === null => null,
            mb_strtolower($user->email) !== $inv->email => 'Esta invitación es para '.$inv->email.'. Cierra sesión e ingresa con ese correo.',
            $user->cuenta() !== null => 'Tu usuario ya pertenece a una cuenta de BYT SOLUTION.',
            ! $user->puedeUsarPortal() => 'Este usuario no puede usar el portal de clientes.',
            default => null,
        };
    }

    public function aceptar(Invitacion $inv, User $user): void
    {
        DB::transaction(function () use ($inv, $user) {
            $cuenta = Cuenta::whereKey($inv->cuenta_id)->lockForUpdate()->firstOrFail();
            $inv = Invitacion::whereKey($inv->id)->lockForUpdate()->firstOrFail();

            if ($motivo = $this->motivoNoAcepta($inv, $user)) {
                throw new RuntimeException($motivo);
            }

            // El plan pudo bajar desde que se invitó.
            $cupo = $this->cupo($cuenta, excepto: $inv->id);
            if ($cupo['usados'] >= $cupo['max']) {
                throw new RuntimeException('La cuenta llegó al máximo de usuarios de su plan. Avisa a quien te invitó.');
            }

            $cuenta->usuarios()->attach($user->id, ['rol' => $inv->rol]);
            $inv->forceFill(['aceptada_at' => now()])->save();

            if ($user->email_verified_at === null) {
                // El enlace llegó a ese correo: queda verificado.
                $user->forceFill(['email_verified_at' => now()])->save();
            }
        });
    }

    public function cambiarRol(Cuenta $cuenta, User $dueno, int $userId, string $rol): void
    {
        $this->exigirDueno($cuenta, $dueno);
        $this->exigirMiembroNoDueno($cuenta, $userId);

        if (! in_array($rol, self::ROLES_ASIGNABLES, true)) {
            throw new RuntimeException('Elige un rol válido.');
        }

        $cuenta->usuarios()->updateExistingPivot($userId, ['rol' => $rol]);
    }

    public function quitar(Cuenta $cuenta, User $dueno, int $userId): void
    {
        $this->exigirDueno($cuenta, $dueno);
        $this->exigirMiembroNoDueno($cuenta, $userId);
        $cuenta->usuarios()->detach($userId);
    }

    /** Un miembro que no es dueño deja la cuenta por su cuenta. */
    public function salir(Cuenta $cuenta, User $user): void
    {
        $this->exigirMiembroNoDueno($cuenta, $user->id);
        $cuenta->usuarios()->detach($user->id);
    }

    /** El nuevo dueño debe ser del equipo; el anterior queda como emisor. */
    public function traspasar(Cuenta $cuenta, User $dueno, int $nuevoId): void
    {
        $this->exigirDueno($cuenta, $dueno);
        $this->exigirMiembroNoDueno($cuenta, $nuevoId);

        DB::transaction(function () use ($cuenta, $dueno, $nuevoId) {
            $cuenta->forceFill(['owner_user_id' => $nuevoId])->save();
            $cuenta->usuarios()->updateExistingPivot($nuevoId, ['rol' => 'dueno']);
            $cuenta->usuarios()->updateExistingPivot($dueno->id, ['rol' => 'emisor']);
        });
    }

    private function exigirDueno(Cuenta $cuenta, User $user): void
    {
        if ($cuenta->usuarios()->whereKey($user->id)->wherePivot('rol', 'dueno')->doesntExist()) {
            throw new RuntimeException('Solo el dueño de la cuenta puede administrar el equipo.');
        }
    }

    private function exigirMiembroNoDueno(Cuenta $cuenta, int $userId): void
    {
        $rol = $cuenta->usuarios()->whereKey($userId)->first()?->pivot?->rol;

        if ($rol === null) {
            throw new RuntimeException('Ese usuario no es parte del equipo.');
        }
        if ($rol === 'dueno' || $cuenta->owner_user_id === $userId) {
            throw new RuntimeException('El dueño no se puede quitar ni cambiar de rol. Traspasa la cuenta primero.');
        }
    }
}
