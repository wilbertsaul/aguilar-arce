<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'rol', 'ruc', 'telefono', 'activo', 'debe_cambiar_password', 'sin_limites'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->hasRole('admin') || $this->rol === 'admin';
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'activo' => 'boolean',
            'debe_cambiar_password' => 'boolean',
            'sin_limites' => 'boolean',
        ];
    }

    public function esAdmin(): bool
    {
        return $this->hasRole('admin') || $this->rol === 'admin';
    }

    public function esCliente(): bool
    {
        return $this->hasRole('cliente') || $this->rol === 'cliente';
    }

    public function sinLimites(): bool
    {
        // Usuarios de prueba y administradores usan el portal sin suscripción
        // ni descuento de créditos.
        return (bool) $this->sin_limites || $this->esAdmin();
    }

    public function puedeUsarPortal(): bool
    {
        return $this->esCliente() || $this->esAdmin();
    }

    public function suscripciones(): HasMany
    {
        return $this->hasMany(Suscripcion::class);
    }

    /** Suscripción vigente del plan de DESCARGAS (los de facturación son de la cuenta). */
    public function suscripcionActiva(): ?Suscripcion
    {
        return $this->suscripciones()
            ->whereNull('cuenta_id')
            ->where('estado', 'activa')
            ->where(function ($q) {
                $q->whereNull('expira_at')->orWhere('expira_at', '>', now());
            })
            ->latest()
            ->first();
    }

    public function cuentas(): BelongsToMany
    {
        return $this->belongsToMany(Cuenta::class, 'cuenta_user')->withPivot('rol')->withTimestamps();
    }

    /** Cuenta de facturación del usuario (un usuario pertenece a una sola). */
    public function cuenta(): ?Cuenta
    {
        return $this->cuentas()->first();
    }

    public function rolEnCuenta(): ?string
    {
        return $this->cuenta()?->pivot?->rol;
    }

    /** Empresas asignadas a un usuario con rol "empresa" en la cuenta. */
    public function empresasAsignadas(): BelongsToMany
    {
        return $this->belongsToMany(Empresa::class, 'empresa_user')->withPivot('rol')->withTimestamps();
    }

    /** Solo ve las empresas que le asignaron (administrador de empresa u operador). */
    public function limitadoPorEmpresa(): bool
    {
        return ! in_array($this->rolEnCuenta(), ['dueno', 'emisor', 'lectura'], true);
    }

    /**
     * ÚNICO punto para obtener las empresas que este usuario puede ver. Toda
     * pantalla, archivo o servicio de /app debe partir de aquí.
     */
    public function empresasAccesibles(): Builder
    {
        return Empresa::query()
            ->where('empresas.cuenta_id', $this->cuenta()?->id ?? 0)
            ->when($this->limitadoPorEmpresa(), fn ($q) => $q->whereIn('empresas.id',
                DB::table('empresa_user')->where('user_id', $this->id)->select('empresa_id')));
    }

    /** Rol efectivo en la empresa: dueno, emisor, lectura, admin, operador o null si no tiene acceso. */
    public function rolEnEmpresa(Empresa $empresa): ?string
    {
        $cuenta = $this->cuenta();

        if (! $cuenta || $cuenta->id !== $empresa->cuenta_id) {
            return null;
        }

        return $this->limitadoPorEmpresa()
            ? DB::table('empresa_user')->where('user_id', $this->id)->where('empresa_id', $empresa->id)->value('rol')
            : $cuenta->pivot->rol;
    }

    /** Permisos por rol en Empresa::PERMISOS. */
    public function puede(string $permiso, ?Empresa $empresa): bool
    {
        return $empresa !== null && in_array($this->rolEnEmpresa($empresa), Empresa::PERMISOS[$permiso] ?? [], true);
    }

    /**
     * Ids de las empresas (también las eliminadas, por su historial) donde tiene el permiso.
     *
     * @return list<int>
     */
    public function idsConPermiso(string $permiso): array
    {
        $roles = Empresa::PERMISOS[$permiso] ?? [];
        $q = $this->empresasAccesibles()->withTrashed();

        if ($this->limitadoPorEmpresa()) {
            $q->whereIn('empresas.id', DB::table('empresa_user')->where('user_id', $this->id)->whereIn('rol', $roles)->select('empresa_id'));
        } elseif (! in_array($this->rolEnCuenta(), $roles, true)) {
            return [];
        }

        return $q->pluck('empresas.id')->all();
    }

    public function consumos(): HasMany
    {
        return $this->hasMany(Consumo::class);
    }
}
