<?php

namespace App\Services;

use App\Models\Cuenta;
use App\Models\Empresa;
use App\Models\Invitacion;
use App\Models\User;
use App\Notifications\InvitacionEquipo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Usuarios de una cuenta: invitar, aceptar, cambiar acceso, quitar y traspasar.
 * Un usuario pertenece a una sola cuenta; el dueño es único y no se quita.
 *
 * Hay dos alcances: toda la cuenta (emisor, lectura) o solo las empresas
 * asignadas en empresa_user (admin, operador). El administrador de una empresa
 * solo maneja a los operadores de esa empresa.
 */
class EquipoService
{
    /** Roles con acceso a todas las empresas de la cuenta. */
    public const ROLES_ASIGNABLES = ['emisor', 'lectura'];

    /**
     * Lugares del plan por tipo de persona, con las invitaciones pendientes. El
     * dueño no ocupa lugar. Quien está en varias empresas cuenta una sola vez, y
     * como administrador si lo es en alguna.
     *
     * @return array{admin: array{max: int, usados: int, libres: int}, operador: array{max: int, usados: int, libres: int}}
     */
    public function cupos(Cuenta $cuenta, ?int $exceptoInvitacion = null): array
    {
        $plan = $cuenta->suscripcionVigente()?->plan;
        $usados = ['admin' => 0, 'operador' => 0];

        foreach ($cuenta->usuarios()->get() as $miembro) {
            if ($tipo = $this->tipoDe($cuenta, $miembro)) {
                $usados[$tipo]++;
            }
        }

        $pendientes = Invitacion::where('cuenta_id', $cuenta->id)->pendientes()
            ->when($exceptoInvitacion, fn ($q) => $q->whereKeyNot($exceptoInvitacion))->get();

        foreach ($pendientes as $inv) {
            $usados[$this->tipoInvitacion($inv)]++;
        }

        $cupo = fn (int $max, int $n) => ['max' => $max, 'usados' => $n, 'libres' => max(0, $max - $n)];

        return [
            'admin' => $cupo((int) $plan?->max_usuarios, $usados['admin']),
            'operador' => $cupo((int) $plan?->maxOperadores(), $usados['operador']),
        ];
    }

    /** Lugar que ocupa un miembro: admin, operador o null (dueño). */
    private function tipoDe(Cuenta $cuenta, User $miembro): ?string
    {
        return match (true) {
            $miembro->pivot->rol === 'dueno' => null,
            $miembro->pivot->rol === 'empresa' && $this->asignaciones($cuenta, $miembro->id)->contains('admin') => 'admin',
            default => 'operador',
        };
    }

    private function tipoInvitacion(Invitacion $inv): string
    {
        return $inv->rol_empresa === 'admin' ? 'admin' : 'operador';
    }

    /** @return Collection<int, string> empresa_id => rol */
    private function asignaciones(Cuenta $cuenta, int $userId): Collection
    {
        return DB::table('empresa_user')->where('user_id', $userId)
            ->whereIn('empresa_id', $cuenta->empresas()->select('id'))
            ->pluck('rol', 'empresa_id');
    }

    /** Motivo por el que el plan no admite otra persona de ese tipo, o null si hay lugar. */
    public function motivoSinLugar(Cuenta $cuenta, string $tipo): ?string
    {
        $cupo = $this->cupos($cuenta)[$tipo];

        if ($cupo['libres'] > 0) {
            return null;
        }

        $que = $tipo === 'admin'
            ? ($cupo['max'] === 1 ? 'administrador de empresa' : 'administradores de empresa')
            : ($cupo['max'] === 1 ? 'operador' : 'operadores');

        return $cupo['max'] === 0
            ? 'Necesitas un plan vigente para sumar usuarios.'
            : "Tu plan permite {$cupo['max']} {$que}. Cambia de plan para sumar más.";
    }

    private function exigirLugar(Cuenta $cuenta, string $tipo): void
    {
        if ($motivo = $this->motivoSinLugar($cuenta, $tipo)) {
            throw new RuntimeException($motivo);
        }
    }

    /** $rol: emisor o lectura (toda la cuenta); admin u operador (solo $empresa). */
    public function invitar(Cuenta $cuenta, User $actor, string $email, string $rol, ?Empresa $empresa = null): Invitacion
    {
        $porEmpresa = array_key_exists($rol, Empresa::ROLES);
        $esDueno = $this->esDueno($cuenta, $actor);

        if (! $esDueno && ! ($rol === 'operador' && $actor->puede('equipo', $empresa))) {
            throw new RuntimeException('Solo el dueño de la cuenta puede administrar el equipo.');
        }
        if (! $porEmpresa && ! in_array($rol, self::ROLES_ASIGNABLES, true)) {
            throw new RuntimeException('Elige un rol válido.');
        }
        if ($porEmpresa && $empresa?->cuenta_id !== $cuenta->id) {
            throw new RuntimeException('Elige la empresa a la que tendrá acceso.');
        }

        $email = mb_strtolower(trim($email));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
            throw new RuntimeException('Escribe un correo válido.');
        }

        return DB::transaction(function () use ($cuenta, $actor, $email, $rol, $empresa, $porEmpresa, $esDueno) {
            Cuenta::whereKey($cuenta->id)->lockForUpdate()->first();
            $ajeno = 'No se puede invitar a ese correo. Pide al dueño de la cuenta que le dé acceso a la empresa.';

            $existente = User::where('email', $email)->first();
            if ($existente && $cuenta->usuarios()->whereKey($existente->id)->exists()) {
                throw new RuntimeException($esDueno ? 'Esa persona ya es parte de tu equipo: cambia su acceso en la lista.' : $ajeno);
            }
            if ($existente && ($existente->cuenta() || ! $existente->puedeUsarPortal())) {
                throw new RuntimeException('Ese correo ya usa otra cuenta de BYT SOLUTION. Pídele que use otro correo.');
            }

            $anteriores = Invitacion::where('cuenta_id', $cuenta->id)->where('email', $email)->whereNull('aceptada_at')->get();

            // El administrador de una empresa no reemplaza invitaciones que no son de sus operadores.
            if (! $esDueno && $anteriores->contains(fn ($i) => $i->empresa_id !== $empresa->id || $i->rol_empresa !== 'operador')) {
                throw new RuntimeException($ajeno);
            }

            // Reinvitar reemplaza la invitación anterior (y su enlace).
            $anteriores->each->delete();
            $this->exigirLugar($cuenta, $rol === 'admin' ? 'admin' : 'operador');

            $token = Str::random(48);
            $invitacion = Invitacion::create([
                'cuenta_id' => $cuenta->id, 'email' => $email,
                'rol' => $porEmpresa ? 'empresa' : $rol,
                'empresa_id' => $porEmpresa ? $empresa->id : null,
                'rol_empresa' => $porEmpresa ? $rol : null,
                'token_hash' => Invitacion::hash($token),
                'invitado_por' => $actor->id, 'expira_at' => now()->addDays(Invitacion::DIAS_VIGENCIA),
            ]);

            Notification::route('mail', $email)->notify(new InvitacionEquipo($invitacion, $cuenta, $actor->name, $token));

            return $invitacion;
        });
    }

    public function cancelar(Cuenta $cuenta, User $actor, int $invitacionId): void
    {
        $inv = Invitacion::where('cuenta_id', $cuenta->id)->whereNull('aceptada_at')->whereKey($invitacionId)->first();

        if (! $this->esDueno($cuenta, $actor) && ! ($inv?->rol_empresa === 'operador' && $actor->puede('equipo', $inv->empresa))) {
            throw new RuntimeException('Solo el dueño de la cuenta puede administrar el equipo.');
        }

        $inv?->delete();
    }

    /** Motivo por el que este usuario no puede aceptar, o null si puede. */
    public function motivoNoAcepta(Invitacion $inv, ?User $user): ?string
    {
        return match (true) {
            ! $inv->vigente() => $inv->aceptada_at ? 'Esta invitación ya fue aceptada.' : 'La invitación venció. Pide que te inviten de nuevo.',
            $inv->rol === 'empresa' && $inv->empresa === null => 'La empresa de esta invitación ya no existe. Pide que te inviten de nuevo.',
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
            if ($this->cupos($cuenta, $inv->id)[$this->tipoInvitacion($inv)]['libres'] < 1) {
                throw new RuntimeException('La cuenta llegó al máximo de usuarios de su plan. Avisa a quien te invitó.');
            }

            $this->soltarEmpresas($user->id);
            $cuenta->usuarios()->attach($user->id, ['rol' => $inv->rol]);
            if ($inv->rol === 'empresa') {
                $inv->empresa->usuarios()->attach($user->id, ['rol' => $inv->rol_empresa]);
            }
            $inv->forceFill(['aceptada_at' => now()])->save();

            if ($user->email_verified_at === null) {
                // El enlace llegó a ese correo: queda verificado.
                $user->forceFill(['email_verified_at' => now()])->save();
            }
        });
    }

    /** Pasa a un rol con acceso a toda la cuenta. */
    public function cambiarRol(Cuenta $cuenta, User $dueno, int $userId, string $rol): void
    {
        $this->definirAcceso($cuenta, $dueno, $userId, $rol);
    }

    /**
     * Define por completo el acceso de un miembro: un rol de toda la cuenta, o
     * "empresa" con las empresas asignadas. Solo el dueño.
     *
     * @param  array<int, string>  $empresas  empresa_id => admin|operador
     */
    public function definirAcceso(Cuenta $cuenta, User $dueno, int $userId, string $rol, array $empresas = []): void
    {
        $this->exigirDueno($cuenta, $dueno);

        DB::transaction(function () use ($cuenta, $userId, $rol, $empresas) {
            Cuenta::whereKey($cuenta->id)->lockForUpdate()->first();
            $this->exigirMiembroNoDueno($cuenta, $userId);

            $empresas = $rol === 'empresa'
                ? array_filter($empresas, fn ($r) => is_string($r) && array_key_exists($r, Empresa::ROLES))
                : [];

            if ($rol !== 'empresa' && ! in_array($rol, self::ROLES_ASIGNABLES, true)) {
                throw new RuntimeException('Elige un rol válido.');
            }
            if ($rol === 'empresa' && $empresas === []) {
                throw new RuntimeException('Elige al menos una empresa para esa persona.');
            }
            if ($cuenta->empresas()->whereKey(array_keys($empresas))->count() !== count($empresas)) {
                throw new RuntimeException('Esa empresa no es de tu cuenta.');
            }

            // Solo hace falta un lugar libre si pasa a ocupar uno del otro tipo.
            $antes = $this->tipoDe($cuenta, $cuenta->usuarios()->whereKey($userId)->first());
            $despues = in_array('admin', $empresas, true) ? 'admin' : 'operador';
            if ($antes !== $despues) {
                $this->exigirLugar($cuenta, $despues);
            }

            $cuenta->usuarios()->updateExistingPivot($userId, ['rol' => $rol]);
            User::findOrFail($userId)->empresasAsignadas()->sync(array_map(fn ($r) => ['rol' => $r], $empresas));
        });
    }

    /** Quita a un miembro de toda la cuenta. Solo el dueño. */
    public function quitar(Cuenta $cuenta, User $dueno, int $userId): void
    {
        $this->exigirDueno($cuenta, $dueno);
        $this->sacar($cuenta, $userId);
    }

    /** El administrador de una empresa quita a un operador de ESA empresa. */
    public function quitarOperador(Empresa $empresa, User $actor, int $userId): void
    {
        $rol = DB::table('empresa_user')->where('empresa_id', $empresa->id)->where('user_id', $userId)->value('rol');

        if (! $actor->puede('equipo', $empresa) || $rol !== 'operador') {
            throw new RuntimeException('Solo puedes quitar a los operadores de tu empresa.');
        }

        DB::transaction(function () use ($empresa, $userId) {
            $empresa->usuarios()->detach($userId);

            // Sin ninguna empresa asignada ya no tiene nada que ver en la cuenta.
            if (DB::table('empresa_user')->where('user_id', $userId)->doesntExist()) {
                $this->sacar($empresa->cuenta, $userId);
            }
        });
    }

    /** Un miembro que no es dueño deja la cuenta por su cuenta. */
    public function salir(Cuenta $cuenta, User $user): void
    {
        $this->sacar($cuenta, $user->id);
    }

    private function sacar(Cuenta $cuenta, int $userId): void
    {
        $this->exigirMiembroNoDueno($cuenta, $userId);

        DB::transaction(function () use ($cuenta, $userId) {
            $this->soltarEmpresas($userId);
            $cuenta->usuarios()->detach($userId);
        });
    }

    /** Un usuario está en una sola cuenta: al salir no conserva ninguna asignación. */
    private function soltarEmpresas(int $userId): void
    {
        DB::table('empresa_user')->where('user_id', $userId)->delete();
    }

    /** El nuevo dueño debe ser del equipo; el anterior queda como emisor. */
    public function traspasar(Cuenta $cuenta, User $dueno, int $nuevoId): void
    {
        $this->exigirDueno($cuenta, $dueno);
        $this->exigirMiembroNoDueno($cuenta, $nuevoId);

        DB::transaction(function () use ($cuenta, $dueno, $nuevoId) {
            $this->soltarEmpresas($nuevoId);
            $cuenta->forceFill(['owner_user_id' => $nuevoId])->save();
            $cuenta->usuarios()->updateExistingPivot($nuevoId, ['rol' => 'dueno']);
            $cuenta->usuarios()->updateExistingPivot($dueno->id, ['rol' => 'emisor']);
        });
    }

    private function esDueno(Cuenta $cuenta, User $user): bool
    {
        return $cuenta->usuarios()->whereKey($user->id)->wherePivot('rol', 'dueno')->exists();
    }

    private function exigirDueno(Cuenta $cuenta, User $user): void
    {
        if (! $this->esDueno($cuenta, $user)) {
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
