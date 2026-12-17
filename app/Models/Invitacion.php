<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Invitación a una cuenta de facturación. El token solo existe en el enlace enviado. */
class Invitacion extends Model
{
    protected $table = 'invitaciones';

    public const DIAS_VIGENCIA = 7;

    protected $fillable = ['cuenta_id', 'empresa_id', 'email', 'rol', 'rol_empresa', 'token_hash', 'invitado_por', 'expira_at', 'aceptada_at'];

    protected $casts = [
        'expira_at' => 'datetime',
        'aceptada_at' => 'datetime',
    ];

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(Cuenta::class);
    }

    /** Empresa a la que se invita (null: acceso a toda la cuenta). */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    /** A qué se une el invitado; con acceso por empresa no se revela el nombre de la cuenta. */
    public function destino(): string
    {
        return $this->rol === 'empresa'
            ? 'la empresa «'.($this->empresa?->nombreVisible() ?? '').'»'
            : 'la cuenta «'.$this->cuenta->nombre.'»';
    }

    public function rolNombre(): string
    {
        return $this->rol === 'empresa'
            ? (Empresa::ROLES[$this->rol_empresa] ?? (string) $this->rol_empresa)
            : (Cuenta::ROLES[$this->rol] ?? $this->rol);
    }

    public function invitador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invitado_por');
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function porToken(string $token): ?self
    {
        return self::where('token_hash', self::hash($token))->first();
    }

    /** Sin aceptar y sin vencer: ocupa un lugar del equipo. */
    public function scopePendientes(Builder $q): Builder
    {
        return $q->whereNull('aceptada_at')->where('expira_at', '>', now());
    }

    public function vigente(): bool
    {
        return $this->aceptada_at === null && $this->expira_at->isFuture();
    }
}
