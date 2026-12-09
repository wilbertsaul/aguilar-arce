<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'rol', 'ruc', 'telefono', 'activo', 'debe_cambiar_password', 'sin_limites'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasRoles;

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

    public function cuentas(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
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

    public function consumos(): HasMany
    {
        return $this->hasMany(Consumo::class);
    }
}
